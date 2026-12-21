<?php
/*
 * Painel da administradora (admin.html conversa com este arquivo).
 * POST com JSON {acao, ...}; a planilha de inscritos sai por GET ?acao=inscritos_csv.
 */
declare(strict_types=1);
require __DIR__ . '/base.php';
require __DIR__ . '/sessao-admin.php';
require __DIR__ . '/assinatura.php';

header('X-Robots-Tag: noindex');

$metodo = $_SERVER['REQUEST_METHOD'];
if ($metodo === 'GET') {
    $d = ['acao' => (string) ($_GET['acao'] ?? '')];
} elseif ($metodo === 'POST') {
    // Só aceita JSON: junto com o cookie SameSite=Strict, impede envio por outros sites.
    if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
        responder(415, ['ok' => false, 'erro' => 'Formato não aceito.']);
    }
    $d = json_decode(file_get_contents('php://input', false, null, 0, 3_000_000) ?: '', true);
    if (!is_array($d)) {
        responder(400, ['ok' => false, 'erro' => 'Pedido inválido.']);
    }
} else {
    responder(405, ['ok' => false, 'erro' => 'Método não aceito.']);
}

$acao = (string) ($d['acao'] ?? '');
$pdo = banco();
tabelasSessao($pdo);
tabelasAssinatura($pdo);
$cfg = configuracao();

/* ---------- Entrar e sair (não exigem sessão) ---------- */
if ($acao === 'pedir_link') {
    $email = mb_strtolower(texto($d, 'email', 160));
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    $q = $pdo->prepare("SELECT COUNT(*) FROM admin_acessos WHERE tipo = 'link' AND ip = ? AND criado_em > NOW() - INTERVAL 1 HOUR");
    $q->execute([$ip]);
    if ((int) $q->fetchColumn() >= 5) {
        responder(429, ['ok' => false, 'erro' => 'Muitos pedidos. Espere um pouco e tente de novo.']);
    }
    if (in_array($email, adminsPermitidas(), true)) {
        $codigo = bin2hex(random_bytes(32));
        $pdo->prepare("INSERT INTO admin_acessos (resumo, email, tipo, expira_em, ip) VALUES (?, ?, 'link', NOW() + INTERVAL 20 MINUTE, ?)")
            ->execute([hash('sha256', $codigo), $email, $ip]);
        $link = rtrim($cfg['site_url'] ?? '', '/') . '/admin.html#entrar=' . $codigo;
        require __DIR__ . '/enviar-email.php';
        $nome = $cfg['email_nome'] ?? 'Cansei! Vou ler um livro.';
        $corpo = "Olá!\n\nPara entrar no painel do clube, abra este link (vale por 20 minutos e funciona uma vez só):\n\n{$link}\n\n"
            . "Se não foi você que pediu, é só ignorar este e-mail.\n";
        enviarEmail($cfg, $email, '=?UTF-8?B?' . base64_encode('Seu link de acesso ao painel do clube') . '?=', $corpo, [
            'From: =?UTF-8?B?' . base64_encode($nome) . '?= <' . $cfg['email_remetente'] . '>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
        ]);
    }
    // Mesma resposta para qualquer e-mail: não revela quem é administradora.
    responder(200, ['ok' => true]);
}

if ($acao === 'entrar') {
    $codigo = texto($d, 'codigo', 64);
    if (!preg_match('/^[a-f0-9]{64}$/', $codigo)) {
        responder(400, ['ok' => false, 'erro' => 'Link incompleto. Copie o link inteiro do e-mail.']);
    }
    $resumo = hash('sha256', $codigo);
    $q = $pdo->prepare("SELECT email FROM admin_acessos WHERE resumo = ? AND tipo = 'link' AND expira_em > NOW()");
    $q->execute([$resumo]);
    $email = $q->fetchColumn();
    $pdo->prepare('DELETE FROM admin_acessos WHERE resumo = ?')->execute([$resumo]);
    $pdo->exec('DELETE FROM admin_acessos WHERE expira_em < NOW()');
    if (!$email || !in_array($email, adminsPermitidas(), true)) {
        responder(401, ['ok' => false, 'erro' => 'Este link expirou ou já foi usado. Peça um novo.']);
    }
    $sessao = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO admin_acessos (resumo, email, tipo, expira_em, ip) VALUES (?, ?, 'sessao', NOW() + INTERVAL 30 DAY, ?)")
        ->execute([hash('sha256', $sessao), $email, $_SERVER['REMOTE_ADDR'] ?? '']);
    cookieAdmin($sessao, time() + 30 * 86400);
    responder(200, ['ok' => true, 'email' => $email]);
}

if ($acao === 'sair') {
    $codigo = $_COOKIE[COOKIE_ADMIN] ?? '';
    if (is_string($codigo) && $codigo !== '') {
        $pdo->prepare('DELETE FROM admin_acessos WHERE resumo = ?')->execute([hash('sha256', $codigo)]);
    }
    cookieAdmin('', time() - 3600);
    responder(200, ['ok' => true]);
}

/* ---------- Daqui para baixo, só com sessão ---------- */
$admin = adminLogada();
if ($admin === null) {
    responder(401, ['ok' => false, 'erro' => 'Entre de novo para continuar.']);
}

function guardarImagem(string $dataUrl, string $sub): string
{
    if (!preg_match('#^data:image/(jpeg|png|webp);base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
        responder(422, ['ok' => false, 'erro' => 'A imagem precisa ser JPG, PNG ou WEBP.']);
    }
    $bytes = base64_decode($m[2], true);
    if ($bytes === false || strlen($bytes) > 1_500_000 || !@getimagesizefromstring($bytes)) {
        responder(422, ['ok' => false, 'erro' => 'Não consegui ler a imagem (máx. 1,5 MB).']);
    }
    $ext = ['jpeg' => 'jpg', 'png' => 'png', 'webp' => 'webp'][$m[1]];
    $nome = bin2hex(random_bytes(16)) . '.' . $ext;
    if (file_put_contents(pastaDados($sub) . '/' . $nome, $bytes) === false) {
        responder(500, ['ok' => false, 'erro' => 'Não consegui guardar a imagem.']);
    }
    return $nome;
}

function apagarImagem(?string $nome, string $sub): void
{
    if ($nome && preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $nome)) {
        @unlink(dirname(__DIR__, 2) . '/dados-clube/' . $sub . '/' . $nome);
    }
}

function inscritos(PDO $pdo): array
{
    return $pdo->query('SELECT numero, nome, apelido, email, telefone, nascimento, cidade, rede, desde, generos,
        livro_favorito, aceita_novidades, foto, criado_em FROM membros ORDER BY numero DESC')->fetchAll();
}

switch ($acao) {
    case 'eu':
        responder(200, ['ok' => true, 'email' => $admin]);

    case 'inscritos':
        try {
            $lista = inscritos($pdo);
        } catch (Throwable $e) {
            $lista = []; // tabela ainda não criada (nenhuma ficha)
        }
        foreach ($lista as &$m) {
            $m['numero'] = (int) $m['numero'];
            $m['aceita_novidades'] = (bool) $m['aceita_novidades'];
            $m['foto'] = $m['foto'] ? 'api/arquivo.php?foto=' . rawurlencode($m['foto']) : null;
        }
        unset($m);
        responder(200, ['ok' => true, 'inscritos' => $lista]);

    case 'inscritos_csv':
        $cols = ['numero' => 'Nº', 'nome' => 'Nome', 'apelido' => 'Apelido', 'email' => 'E-mail', 'telefone' => 'WhatsApp',
            'nascimento' => 'Nascimento', 'cidade' => 'Cidade', 'rede' => 'Rede social', 'desde' => 'No clube desde',
            'generos' => 'Gêneros', 'livro_favorito' => 'Livro favorito', 'aceita_novidades' => 'Aceita novidades', 'criado_em' => 'Inscrição em'];
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="inscritos-clube-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        $saida = fopen('php://output', 'w');
        fwrite($saida, "\xEF\xBB\xBF");
        fputcsv($saida, array_values($cols), ';');
        try {
            foreach (inscritos($pdo) as $m) {
                $m['aceita_novidades'] = $m['aceita_novidades'] ? 'sim' : 'não';
                fputcsv($saida, array_map(fn ($c) => $m[$c] ?? '', array_keys($cols)), ';');
            }
        } catch (Throwable $e) {
        }
        exit;

    case 'inscrito_excluir':
        $numero = (int) ($d['numero'] ?? 0);
        $q = $pdo->prepare('SELECT foto FROM membros WHERE numero = ?');
        $q->execute([$numero]);
        apagarImagem($q->fetchColumn() ?: null, 'fotos');
        $pdo->prepare('DELETE FROM membros WHERE numero = ?')->execute([$numero]);
        responder(200, ['ok' => true]);

    case 'parceiros':
        $lista = $pdo->query('SELECT * FROM parceiros ORDER BY ordem, nome')->fetchAll();
        foreach ($lista as &$p) {
            $p['id'] = (int) $p['id'];
            $p['ativo'] = (bool) $p['ativo'];
            $p['ordem'] = (int) $p['ordem'];
            $p['logo_url'] = $p['logo'] ? 'api/arquivo.php?logo=' . rawurlencode($p['logo']) : null;
        }
        unset($p);
        responder(200, ['ok' => true, 'parceiros' => $lista]);

    case 'parceiro_salvar':
        $id = (int) ($d['id'] ?? 0);
        $nome = texto($d, 'nome', 120);
        $beneficio = texto($d, 'beneficio', 300);
        if ($nome === '' || $beneficio === '') {
            responder(422, ['ok' => false, 'erro' => 'Preencha o nome da empresa e o benefício.']);
        }
        $campos = [
            'nome' => $nome,
            'categoria' => texto($d, 'categoria', 60) ?: null,
            'beneficio' => $beneficio,
            'como_usar' => texto($d, 'como_usar', 60) ?: null,
            'codigo' => texto($d, 'codigo', 80) ?: null,
            'para_quem' => ($d['para_quem'] ?? '') === 'assinantes' ? 'assinantes' : 'todos',
            'link' => texto($d, 'link', 200) ?: null,
            'whatsapp' => texto($d, 'whatsapp', 40) ?: null,
            'endereco' => texto($d, 'endereco', 200) ?: null,
            'cidade' => texto($d, 'cidade', 80) ?: null,
            'validade' => dataValida(texto($d, 'validade', 10)),
            'observacoes' => texto($d, 'observacoes', 300) ?: null,
            'ativo' => empty($d['ativo']) ? 0 : 1,
            'ordem' => (int) ($d['ordem'] ?? 0),
        ];
        $logoAntiga = null;
        if ($id) {
            $q = $pdo->prepare('SELECT logo FROM parceiros WHERE id = ?');
            $q->execute([$id]);
            $logoAntiga = $q->fetchColumn();
            if ($logoAntiga === false) {
                responder(404, ['ok' => false, 'erro' => 'Parceiro não encontrado.']);
            }
        }
        if (!empty($d['logo_dados']) && is_string($d['logo_dados'])) {
            $campos['logo'] = guardarImagem($d['logo_dados'], 'logos');
            apagarImagem($logoAntiga ?: null, 'logos');
        } elseif (!empty($d['remover_logo'])) {
            $campos['logo'] = null;
            apagarImagem($logoAntiga ?: null, 'logos');
        }
        if ($id) {
            $sets = implode(', ', array_map(fn ($c) => "$c = ?", array_keys($campos)));
            $pdo->prepare("UPDATE parceiros SET $sets WHERE id = ?")->execute([...array_values($campos), $id]);
        } else {
            $cols = implode(', ', array_keys($campos));
            $marcas = implode(', ', array_fill(0, count($campos), '?'));
            $pdo->prepare("INSERT INTO parceiros ($cols) VALUES ($marcas)")->execute(array_values($campos));
            $id = (int) $pdo->lastInsertId();
        }
        responder(200, ['ok' => true, 'id' => $id]);

    case 'parceiro_excluir':
        $id = (int) ($d['id'] ?? 0);
        $q = $pdo->prepare('SELECT logo FROM parceiros WHERE id = ?');
        $q->execute([$id]);
        apagarImagem($q->fetchColumn() ?: null, 'logos');
        $pdo->prepare('DELETE FROM parceiros WHERE id = ?')->execute([$id]);
        responder(200, ['ok' => true]);

    case 'encontros':
        $lista = $pdo->query('SELECT * FROM encontros ORDER BY data DESC, hora DESC')->fetchAll();
        foreach ($lista as &$e) {
            $e['id'] = (int) $e['id'];
        }
        unset($e);
        responder(200, ['ok' => true, 'encontros' => $lista]);

    case 'encontro_salvar':
        $id = (int) ($d['id'] ?? 0);
        $data = dataValida(texto($d, 'data', 10));
        if (!$data) {
            responder(422, ['ok' => false, 'erro' => 'Escolha a data do encontro.']);
        }
        $hora = texto($d, 'hora', 5);
        $campos = [
            'data' => $data,
            'hora' => preg_match('/^\d{2}:\d{2}$/', $hora) ? $hora : null,
            'tipo' => ($d['tipo'] ?? '') === 'online' ? 'online' : 'presencial',
            'titulo' => texto($d, 'titulo', 160) ?: null,
            'livro' => texto($d, 'livro', 160) ?: null,
            'local' => texto($d, 'local', 200) ?: null,
            'link' => texto($d, 'link', 300) ?: null,
            'observacoes' => texto($d, 'observacoes', 400) ?: null,
        ];
        if ($id) {
            $sets = implode(', ', array_map(fn ($c) => "$c = ?", array_keys($campos)));
            $pdo->prepare("UPDATE encontros SET $sets WHERE id = ?")->execute([...array_values($campos), $id]);
        } else {
            $cols = implode(', ', array_keys($campos));
            $marcas = implode(', ', array_fill(0, count($campos), '?'));
            $pdo->prepare("INSERT INTO encontros ($cols) VALUES ($marcas)")->execute(array_values($campos));
            $id = (int) $pdo->lastInsertId();
        }
        responder(200, ['ok' => true, 'id' => $id]);

    case 'assinantes':
        try {
            $q = $pdo->prepare("SELECT a.id, a.numero, a.plano, a.valor, a.status, a.email_pagamento, a.proximo_pagamento, a.ativo_ate,
                    a.criado_em, m.nome, m.email, " . assinaturaAtivaSql() . " AS ativo
                FROM assinaturas a LEFT JOIN membros m ON m.numero = a.numero
                ORDER BY ativo DESC, a.atualizado_em DESC");
            $q->execute([agora()]);
            $lista = $q->fetchAll();
        } catch (Throwable $e) {
            $lista = [];
        }
        foreach ($lista as &$a) {
            $a['id'] = (int) $a['id'];
            $a['numero'] = (int) $a['numero'];
            $a['valor'] = (float) $a['valor'];
            $a['ativo'] = (bool) $a['ativo'];
        }
        unset($a);
        responder(200, ['ok' => true, 'disponivel' => onlineDisponivel($cfg), 'assinaturas' => $lista]);

    case 'assinaturas_sincronizar':
        if (!onlineDisponivel($cfg)) {
            responder(503, ['ok' => false, 'erro' => 'O Mercado Pago ainda não foi conectado (página api/configurar.php).']);
        }
        $ids = $pdo->query("SELECT mp_id FROM assinaturas WHERE mp_id IS NOT NULL AND status <> 'cancelled' LIMIT 200")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $mpId) {
            atualizarAssinatura($pdo, $cfg, (string) $mpId);
        }
        responder(200, ['ok' => true, 'conferidas' => count($ids)]);

    case 'encontro_enviar_link':
        $q = $pdo->prepare("SELECT * FROM encontros WHERE id = ? AND tipo = 'online'");
        $q->execute([(int) ($d['id'] ?? 0)]);
        $e = $q->fetch();
        if (!$e) {
            responder(404, ['ok' => false, 'erro' => 'Encontro online não encontrado.']);
        }
        if (!$e['link']) {
            responder(422, ['ok' => false, 'erro' => 'Cadastre o link da sala antes de enviar.']);
        }
        @set_time_limit(300);
        $r = enviarLinkAosAssinantes($pdo, $cfg, $e, false);
        $pdo->prepare('UPDATE encontros SET link_enviado_em = ? WHERE id = ?')->execute([agora(), $e['id']]);
        responder(200, ['ok' => true] + $r);

    case 'encontro_excluir':
        $pdo->prepare('DELETE FROM encontros WHERE id = ?')->execute([(int) ($d['id'] ?? 0)]);
        responder(200, ['ok' => true]);
}

responder(400, ['ok' => false, 'erro' => 'Ação desconhecida.']);
