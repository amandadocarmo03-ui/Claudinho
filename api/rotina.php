<?php
/*
 * Rotina de hora em hora (agendada no hPanel / API da Hostinger, roda pelo PHP de linha de comando):
 *  1. confere no Mercado Pago as assinaturas que não foram verificadas nas últimas 6 horas;
 *  2. na véspera de cada encontro online com link, manda o lembrete aos assinantes.
 * Não pode ser aberta pelo navegador (o .htaccess bloqueia e a checagem abaixo também).
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require __DIR__ . '/base.php';
require __DIR__ . '/assinatura.php';

$cfg = configuracao();
$pdo = banco();
tabelasAssinatura($pdo);

if (onlineDisponivel($cfg)) {
    $q = $pdo->prepare("SELECT mp_id FROM assinaturas
        WHERE mp_id IS NOT NULL
          AND (status IN ('authorized', 'paused') OR (status = 'pending' AND criado_em > ?))
          AND (verificado_em IS NULL OR verificado_em < ?)
        LIMIT 100");
    $q->execute([date('Y-m-d H:i:s', strtotime('-7 days')), date('Y-m-d H:i:s', strtotime('-6 hours'))]);
    foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $mpId) {
        atualizarAssinatura($pdo, $cfg, (string) $mpId);
    }
}

// Lembrete: encontros online com link que começam nas próximas 26 horas.
$q = $pdo->prepare("SELECT * FROM encontros WHERE tipo = 'online' AND link IS NOT NULL AND link <> ''
    AND lembrete_enviado_em IS NULL AND data BETWEEN ? AND ?");
$q->execute([date('Y-m-d'), date('Y-m-d', strtotime('+2 days'))]);
foreach ($q->fetchAll() as $e) {
    $inicio = strtotime($e['data'] . ' ' . ($e['hora'] ?: '20:00'));
    if ($inicio < time() || $inicio > time() + 26 * 3600) {
        continue;
    }
    $pdo->prepare('UPDATE encontros SET lembrete_enviado_em = ? WHERE id = ?')->execute([agora(), $e['id']]);
    $r = enviarLinkAosAssinantes($pdo, $cfg, $e, true);
    if ($r['enviados'] === 0 && $r['falhas'] > 0) {
        // O e-mail falhou para todo mundo (servidor de e-mail fora do ar?): tenta de novo na próxima hora.
        $pdo->prepare('UPDATE encontros SET lembrete_enviado_em = NULL WHERE id = ?')->execute([$e['id']]);
    }
    echo date('c') . " lembrete do encontro {$e['id']}: {$r['enviados']} enviados, {$r['falhas']} falhas\n";
}
