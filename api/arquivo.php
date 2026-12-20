<?php
/*
 * Entrega imagens guardadas fora do public_html:
 *   ?logo=<arquivo>  logo de parceiro (público)
 *   ?foto=<arquivo>  foto de membro (só para a administradora ou para o próprio membro logado)
 */
declare(strict_types=1);
require __DIR__ . '/base.php';

$logo = (string) ($_GET['logo'] ?? '');
$foto = (string) ($_GET['foto'] ?? '');
$nome = $logo !== '' ? $logo : $foto;
if (!preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $nome)) {
    http_response_code(404);
    exit;
}
if ($foto !== '') {
    require __DIR__ . '/sessao-admin.php';
    require __DIR__ . '/sessao-membro.php';
    $dono = false;
    if (adminLogada() === null) {
        $numero = membroLogado(banco());
        if ($numero !== null) {
            $q = banco()->prepare('SELECT COUNT(*) FROM membros WHERE numero = ? AND foto = ?');
            $q->execute([$numero, $nome]);
            $dono = (int) $q->fetchColumn() > 0;
        }
        if (!$dono) {
            http_response_code(403);
            exit;
        }
    }
    $caminho = dirname(__DIR__, 2) . '/dados-clube/fotos/' . $nome;
    $cache = 'private, max-age=3600';
} else {
    $caminho = dirname(__DIR__, 2) . '/dados-clube/logos/' . $nome;
    $cache = 'public, max-age=86400';
}
if (!is_file($caminho)) {
    http_response_code(404);
    exit;
}
$tipos = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
header('Content-Type: ' . $tipos[pathinfo($nome, PATHINFO_EXTENSION)]);
header('Cache-Control: ' . $cache);
header('X-Content-Type-Options: nosniff');
readfile($caminho);
