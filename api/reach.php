<?php
/*
 * Envia o contato para o Hostinger Reach (e-mail marketing), só para quem
 * marcou "Quero receber novidades do clube por e-mail" na ficha.
 * Precisa de 'reach_token' e 'reach_perfil' na configuração.
 */
declare(strict_types=1);

function adicionarAoReach(array $cfg, string $email, string $nome, array $etiquetas = []): bool
{
    if (empty($cfg['reach_token']) || empty($cfg['reach_perfil'])) {
        return false;
    }
    $partes = preg_split('/\s+/', trim($nome), 2);
    $dados = ['email' => $email, 'name' => $partes[0] ?? '', 'surname' => $partes[1] ?? ''];
    if ($etiquetas) {
        $dados['tag_uuids'] = array_values($etiquetas);
    }
    $url = 'https://developers.hostinger.com/api/reach/v1/profiles/' . rawurlencode($cfg['reach_perfil']) . '/contacts';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $cfg['reach_token'],
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_POSTFIELDS => json_encode($dados, JSON_UNESCAPED_UNICODE),
    ]);
    $resp = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($status < 200 || $status >= 300) {
        error_log("reach: contato não criado (HTTP {$status}): " . substr((string) $resp, 0, 300));
        return false;
    }
    return true;
}
