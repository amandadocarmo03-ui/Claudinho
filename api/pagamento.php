<?php
/*
 * Aviso (webhook) do Mercado Pago sobre as assinaturas do Clube Online.
 * Configure em: Mercado Pago Developers → Suas integrações → (aplicação) → Webhooks,
 * URL https://canseivoulerumlivro.com/api/pagamento.php, evento "Planos e assinaturas".
 *
 * O conteúdo do aviso não é levado em conta: ele só diz QUAL assinatura mudou.
 * O estado é sempre perguntado de novo ao Mercado Pago com a nossa chave.
 */
declare(strict_types=1);
require __DIR__ . '/base.php';
require __DIR__ . '/assinatura.php';

header('X-Robots-Tag: noindex');

$corpo = json_decode(file_get_contents('php://input', false, null, 0, 20_000) ?: '', true);
$corpo = is_array($corpo) ? $corpo : [];
$tipo = (string) ($corpo['type'] ?? $corpo['topic'] ?? $_GET['type'] ?? $_GET['topic'] ?? '');
$id = (string) ($corpo['data']['id'] ?? $_GET['data_id'] ?? $_GET['id'] ?? '');

if (!preg_match('/^[A-Za-z0-9_-]{1,64}$/', $id)) {
    responder(200, ['ok' => true]);
}
$cfg = configuracao();
if (!onlineDisponivel($cfg)) {
    responder(200, ['ok' => true]);
}
$pdo = banco();
tabelasAssinatura($pdo);

if ($tipo === 'subscription_preapproval' || $tipo === 'preapproval') {
    atualizarAssinatura($pdo, $cfg, $id);
} elseif ($tipo === 'subscription_authorized_payment' || $tipo === 'authorized_payment') {
    [$status, $r] = mp($cfg, 'GET', '/authorized_payments/' . rawurlencode($id));
    if ($status === 200 && !empty($r['preapproval_id'])) {
        atualizarAssinatura($pdo, $cfg, (string) $r['preapproval_id']);
    }
}
responder(200, ['ok' => true]);
