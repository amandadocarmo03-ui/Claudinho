<?php
/*
 * Conteúdo público do site, cadastrado no painel da administradora:
 * parceiros (ativos e dentro da validade) e encontros.
 * Cupons de benefícios exclusivos de assinantes e links de salas online
 * não saem por aqui.
 */
declare(strict_types=1);
require __DIR__ . '/base.php';

$pdo = banco();

$parceiros = $pdo->query("SELECT id, nome, categoria, beneficio, como_usar, codigo, para_quem, link, whatsapp,
        endereco, cidade, validade, logo
    FROM parceiros
    WHERE ativo = 1 AND (validade IS NULL OR validade >= CURDATE())
    ORDER BY ordem, nome")->fetchAll();
foreach ($parceiros as &$p) {
    $p['id'] = (int) $p['id'];
    $p['logo'] = $p['logo'] ? 'api/arquivo.php?logo=' . rawurlencode($p['logo']) : null;
    if ($p['para_quem'] === 'assinantes') {
        $p['codigo'] = null;
    }
}
unset($p);

$encontros = $pdo->query("SELECT id, data, hora, tipo, titulo, livro, local, observacoes
    FROM encontros ORDER BY data, hora")->fetchAll();
foreach ($encontros as &$e) {
    $e['id'] = (int) $e['id'];
}
unset($e);

header('Cache-Control: public, max-age=60');
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['ok' => true, 'online_aberto' => !empty(configuracao()['mp_token']), 'parceiros' => $parceiros, 'encontros' => $encontros], JSON_UNESCAPED_UNICODE);
