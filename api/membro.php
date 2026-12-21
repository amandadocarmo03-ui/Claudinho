<?php
/*
 * Área do membro: login por código no e-mail e a estante pessoal (notas e resenhas).
 * POST com JSON {acao, ...}.
 */
declare(strict_types=1);
require __DIR__ . '/base.php';
require __DIR__ . '/sessao-membro.php';
require __DIR__ . '/assinatura.php';

header('X-Robots-Tag: noindex');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, ['ok' => false, 'erro' => 'Método não aceito.']);
}
// Só JSON: um formulário de outro site não consegue mandar este tipo de pedido.
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    responder(415, ['ok' => false, 'erro' => 'Formato não aceito.']);
}
$d = json_decode(file_get_contents('php://input', false, null, 0, 100_000) ?: '', true);
if (!is_array($d)) {
    responder(400, ['ok' => false, 'erro' => 'Pedido inválido.']);
}

$acao = (string) ($d['acao'] ?? '');
$pdo = banco();
try {
    tabelasMembro($pdo);
    tabelasAssinatura($pdo);
} catch (Throwable $e) {
    error_log('membro: ' . $e->getMessage());
    responder(503, ['ok' => false, 'erro' => 'O banco de dados do clube não respondeu.']);
}
$cfg = configuracao();
$ip = $_SERVER['REMOTE_ADDR'] ?? '';

function numeroPorEmail(PDO $pdo, string $email): ?int
{
    try {
        $q = $pdo->prepare('SELECT numero FROM membros WHERE email = ?');
        $q->execute([$email]);
        $n = $q->fetchColumn();
        return $n ? (int) $n : null;
    } catch (Throwable $e) {
        return null; // tabela de membros ainda não existe
    }
}

/* ---------- Pedir o código ---------- */
if ($acao === 'pedir_codigo') {
    $email = mb_strtolower(texto($d, 'email', 160));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        responder(422, ['ok' => false, 'erro' => 'O e-mail parece incompleto.']);
    }
    $q = $pdo->prepare("SELECT COUNT(*) FROM membro_acessos WHERE tipo = 'codigo' AND ip = ? AND criado_em > NOW() - INTERVAL 1 HOUR");
    $q->execute([$ip]);
    if ((int) $q->fetchColumn() >= 10) {
        responder(429, ['ok' => false, 'erro' => 'Muitos pedidos. Espere um pouco e tente de novo.']);
    }
    $numero = numeroPorEmail($pdo, $email);
    if ($numero === null) {
        responder(404, ['ok' => false, 'sem_ficha' => true, 'erro' => 'Não encontramos uma ficha com este e-mail.']);
    }
    $q = $pdo->prepare("SELECT COUNT(*) FROM membro_acessos WHERE tipo = 'codigo' AND numero = ? AND criado_em > NOW() - INTERVAL 15 MINUTE");
    $q->execute([$numero]);
    if ((int) $q->fetchColumn() >= 3) {
        responder(429, ['ok' => false, 'erro' => 'Já enviamos 3 códigos agora há pouco. Confira o e-mail (e a caixa de spam) ou tente em 15 minutos.']);
    }
    $codigo = (string) random_int(100000, 999999);
    $pdo->prepare("INSERT INTO membro_acessos (resumo, numero, tipo, expira_em, ip) VALUES (?, ?, 'codigo', NOW() + INTERVAL 15 MINUTE, ?)")
        ->execute([hash('sha256', $numero . ':' . $codigo), $numero, $ip]);

    require __DIR__ . '/enviar-email.php';
    $nome = $cfg['email_nome'] ?? 'Cansei! Vou ler um livro.';
    $site = rtrim($cfg['site_url'] ?? '', '/');
    $corpo = "Olá!\n\nSeu código para entrar na área do membro é:\n\n    {$codigo}\n\n"
        . "Digite este código no site ou no app do clube. Ele vale por 15 minutos.\n\n"
        . "Se não foi você que pediu, é só ignorar este e-mail.\n\n{$site}\n";
    $enviado = enviarEmail($cfg, $email, '=?UTF-8?B?' . base64_encode("Seu código de acesso: {$codigo}") . '?=', $corpo, [
        'From: =?UTF-8?B?' . base64_encode($nome) . '?= <' . $cfg['email_remetente'] . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ]);
    if (!$enviado) {
        responder(502, ['ok' => false, 'erro' => 'Não conseguimos enviar o e-mail agora. Tente de novo em instantes.']);
    }
    responder(200, ['ok' => true]);
}

/* ---------- Entrar com o código ---------- */
if ($acao === 'entrar') {
    $email = mb_strtolower(texto($d, 'email', 160));
    $codigo = preg_replace('/\D/', '', texto($d, 'codigo', 20));
    $numero = numeroPorEmail($pdo, $email);
    if ($numero === null || strlen($codigo) !== 6) {
        responder(401, ['ok' => false, 'erro' => 'Código incorreto.']);
    }
    $q = $pdo->prepare("SELECT id, resumo FROM membro_acessos WHERE numero = ? AND tipo = 'codigo' AND expira_em > NOW() AND tentativas < 5");
    $q->execute([$numero]);
    $linhas = $q->fetchAll(PDO::FETCH_ASSOC);
    if (!$linhas) {
        responder(401, ['ok' => false, 'erro' => 'O código expirou. Peça um novo.']);
    }
    $resumo = hash('sha256', $numero . ':' . $codigo);
    $certo = false;
    foreach ($linhas as $l) {
        if (hash_equals($l['resumo'], $resumo)) {
            $certo = true;
        }
    }
    if (!$certo) {
        $pdo->prepare("UPDATE membro_acessos SET tentativas = tentativas + 1 WHERE numero = ? AND tipo = 'codigo'")->execute([$numero]);
        responder(401, ['ok' => false, 'erro' => 'Código incorreto. Confira os 6 números do e-mail.']);
    }
    $pdo->prepare("DELETE FROM membro_acessos WHERE numero = ? AND tipo = 'codigo'")->execute([$numero]);
    $pdo->exec('DELETE FROM membro_acessos WHERE expira_em < NOW()');
    criarSessaoMembro($pdo, $numero);
    responder(200, ['ok' => true] + dadosDoMembro($pdo, $numero));
}

if ($acao === 'sair') {
    encerrarSessaoMembro($pdo);
    responder(200, ['ok' => true]);
}

/* ---------- Daqui para baixo, só com sessão ---------- */
$numero = membroLogado($pdo);
if ($numero === null) {
    responder(401, ['ok' => false, 'erro' => 'Entre para continuar.']);
}

function dadosDoMembro(PDO $pdo, int $numero): array
{
    $q = $pdo->prepare('SELECT numero, nome, apelido, email, cidade, desde, foto, criado_em FROM membros WHERE numero = ?');
    $q->execute([$numero]);
    $m = $q->fetch(PDO::FETCH_ASSOC);
    $m['numero'] = (int) $m['numero'];
    $m['foto'] = $m['foto'] ? 'api/arquivo.php?foto=' . $m['foto'] : '';
    $q = $pdo->prepare('SELECT id, livro_id, titulo, autor, status, nota, resenha, atualizado_em FROM leituras WHERE numero = ? ORDER BY atualizado_em DESC');
    $q->execute([$numero]);
    $leituras = array_map(function ($l) {
        $l['id'] = (int) $l['id'];
        $l['nota'] = $l['nota'] === null ? 0 : (int) $l['nota'];
        return $l;
    }, $q->fetchAll(PDO::FETCH_ASSOC));
    return ['membro' => $m, 'leituras' => $leituras, 'online' => estadoOnline($pdo, configuracao(), $numero)];
}

if ($acao === 'eu') {
    responder(200, ['ok' => true] + dadosDoMembro($pdo, $numero));
}

if ($acao === 'leitura_salvar') {
    $status = (string) ($d['status'] ?? 'lido');
    if (!in_array($status, ['lido', 'lendo', 'quero'], true)) {
        $status = 'lido';
    }
    $nota = (int) ($d['nota'] ?? 0);
    $nota = $nota >= 1 && $nota <= 5 ? $nota : null;
    $resenha = mb_substr(trim((string) ($d['resenha'] ?? '')), 0, 3000) ?: null;
    $livroId = texto($d, 'livro_id', 40) ?: null;
    $titulo = texto($d, 'titulo', 200);
    $autor = texto($d, 'autor', 160) ?: null;
    $id = (int) ($d['id'] ?? 0);
    if ($titulo === '') {
        responder(422, ['ok' => false, 'erro' => 'Diga o título do livro.']);
    }
    if ($id > 0) {
        $q = $pdo->prepare('UPDATE leituras SET titulo = ?, autor = ?, status = ?, nota = ?, resenha = ? WHERE id = ? AND numero = ?');
        $q->execute([$titulo, $autor, $status, $nota, $resenha, $id, $numero]);
    } else {
        $q = $pdo->prepare('SELECT COUNT(*) FROM leituras WHERE numero = ?');
        $q->execute([$numero]);
        if ((int) $q->fetchColumn() >= 2000) {
            responder(422, ['ok' => false, 'erro' => 'Sua estante chegou ao limite de livros.']);
        }
        // Livro do clube já na estante: atualiza em vez de repetir.
        $q = $pdo->prepare('INSERT INTO leituras (numero, livro_id, titulo, autor, status, nota, resenha) VALUES (?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id), status = VALUES(status), nota = VALUES(nota), resenha = VALUES(resenha)');
        $q->execute([$numero, $livroId, $titulo, $autor, $status, $nota, $resenha]);
        $id = (int) $pdo->lastInsertId();
    }
    responder(200, ['ok' => true, 'id' => $id]);
}

if ($acao === 'leitura_excluir') {
    $pdo->prepare('DELETE FROM leituras WHERE id = ? AND numero = ?')->execute([(int) ($d['id'] ?? 0), $numero]);
    responder(200, ['ok' => true]);
}

/* ---------- Clube Online (assinatura pelo Mercado Pago) ---------- */
if ($acao === 'assinar') {
    if (!onlineDisponivel($cfg)) {
        responder(503, ['ok' => false, 'erro' => 'As assinaturas ainda não abriram.']);
    }
    $plano = (string) ($d['plano'] ?? '');
    if (!isset(PLANOS_ONLINE[$plano])) {
        responder(422, ['ok' => false, 'erro' => 'Escolha um plano.']);
    }
    $emailPag = mb_strtolower(texto($d, 'email', 160));
    if (!filter_var($emailPag, FILTER_VALIDATE_EMAIL)) {
        responder(422, ['ok' => false, 'erro' => 'O e-mail parece incompleto.']);
    }
    $q = $pdo->prepare("SELECT COUNT(*) FROM assinaturas WHERE numero = ? AND status = 'authorized'");
    $q->execute([$numero]);
    if ((int) $q->fetchColumn() > 0) {
        responder(409, ['ok' => false, 'erro' => 'Você já tem uma assinatura ativa.']);
    }
    $q = $pdo->prepare('SELECT COUNT(*) FROM assinaturas WHERE numero = ? AND criado_em > ?');
    $q->execute([$numero, date('Y-m-d H:i:s', strtotime('-1 day'))]);
    if ((int) $q->fetchColumn() >= 6) {
        responder(429, ['ok' => false, 'erro' => 'Muitas tentativas hoje. Fale com a gente pelo e-mail contato@canseivoulerumlivro.com.']);
    }
    $r = criarAssinatura($pdo, $cfg, $numero, $plano, $emailPag);
    if (isset($r['erro'])) {
        responder(502, ['ok' => false, 'erro' => $r['erro']]);
    }
    responder(200, ['ok' => true, 'link' => $r['link']]);
}

if ($acao === 'assinatura_conferir') {
    if (onlineDisponivel($cfg)) {
        $q = $pdo->prepare("SELECT mp_id FROM assinaturas WHERE numero = ? AND mp_id IS NOT NULL AND status <> 'cancelled' ORDER BY id DESC LIMIT 5");
        $q->execute([$numero]);
        foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $mpId) {
            atualizarAssinatura($pdo, $cfg, (string) $mpId);
        }
    }
    responder(200, ['ok' => true, 'online' => estadoOnline($pdo, $cfg, $numero)]);
}

if ($acao === 'assinatura_cancelar') {
    if (!onlineDisponivel($cfg)) {
        responder(503, ['ok' => false, 'erro' => 'As assinaturas estão fora do ar agora.']);
    }
    $q = $pdo->prepare("SELECT mp_id FROM assinaturas WHERE numero = ? AND mp_id IS NOT NULL AND status IN ('authorized', 'paused', 'pending')");
    $q->execute([$numero]);
    $ids = $q->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $mpId) {
        [$status] = mp($cfg, 'PUT', '/preapproval/' . rawurlencode((string) $mpId), ['status' => 'cancelled']);
        if ($status < 200 || $status >= 300) {
            responder(502, ['ok' => false, 'erro' => 'O Mercado Pago não respondeu agora. Tente de novo em alguns minutos.']);
        }
        atualizarAssinatura($pdo, $cfg, (string) $mpId);
    }
    responder(200, ['ok' => true, 'online' => estadoOnline($pdo, $cfg, $numero)]);
}

responder(400, ['ok' => false, 'erro' => 'Ação desconhecida.']);
