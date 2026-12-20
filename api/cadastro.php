<?php
/*
 * Recebe a ficha de inscrição do site, guarda no banco MySQL da hospedagem
 * e manda o e-mail de boas-vindas.
 *
 * Configuração (senhas do banco, remetente) em config.local.php, que fica só
 * no servidor e não vai para o Git. Modelo: config.exemplo.php.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responder(int $status, array $dados): void
{
    http_response_code($status);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function texto(array $d, string $campo, int $max = 200): string
{
    $v = isset($d[$campo]) && is_string($d[$campo]) ? trim($d[$campo]) : '';
    $v = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $v) ?? '';
    return mb_substr($v, 0, $max);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(405, ['ok' => false, 'erro' => 'Use o formulário do site.']);
}

$arquivoConfig = __DIR__ . '/config.local.php';
if (!is_file($arquivoConfig)) {
    responder(503, ['ok' => false, 'erro' => 'O cadastro ainda não foi configurado no servidor.']);
}
$cfg = require $arquivoConfig;
// Segredos que não podem se perder a cada publicação (ex.: chave do Reach) ficam
// num arquivo fora do public_html, criado pela organização no Gerenciador de Arquivos.
$arquivoExtra = dirname(__DIR__, 2) . '/config-clube.php';
if (is_file($arquivoExtra)) {
    $extra = require $arquivoExtra;
    if (is_array($extra)) {
        $cfg = array_merge($cfg, $extra);
    }
}

$bruto = file_get_contents('php://input', false, null, 0, 2_000_000);
$d = json_decode($bruto ?: '', true);
if (!is_array($d)) {
    responder(400, ['ok' => false, 'erro' => 'Ficha em formato inválido.']);
}

// Armadilha para robôs: campo escondido que pessoas não preenchem.
if (texto($d, 'site') !== '') {
    responder(200, ['ok' => true, 'numero' => 0]);
}

$nome = texto($d, 'nome', 120);
$email = mb_strtolower(texto($d, 'email', 160));
if (mb_strlen($nome) < 2) {
    responder(422, ['ok' => false, 'erro' => 'Preencha o seu nome.']);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    responder(422, ['ok' => false, 'erro' => 'O e-mail parece incompleto.']);
}
if (empty($d['consentimento'])) {
    responder(422, ['ok' => false, 'erro' => 'É preciso concordar com a Política de Privacidade.']);
}

$nascimento = texto($d, 'nascimento', 10);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $nascimento)) {
    $nascimento = null;
}
$desde = texto($d, 'desde', 7);
if (!preg_match('/^\d{4}-\d{2}$/', $desde)) {
    $desde = null;
}
$novidades = !empty($d['novidades']);
$generos = [];
if (isset($d['generos']) && is_array($d['generos'])) {
    foreach (array_slice($d['generos'], 0, 20) as $g) {
        if (is_string($g) && $g !== '') {
            $generos[] = mb_substr(trim($g), 0, 40);
        }
    }
}

try {
    $pdo = new PDO(
        'mysql:host=' . $cfg['db_host'] . ';dbname=' . $cfg['db_nome'] . ';charset=utf8mb4',
        $cfg['db_usuario'],
        $cfg['db_senha'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false]
    );
    $pdo->exec("CREATE TABLE IF NOT EXISTS membros (
        numero INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nome VARCHAR(120) NOT NULL,
        apelido VARCHAR(80) NULL,
        email VARCHAR(160) NOT NULL,
        telefone VARCHAR(40) NULL,
        nascimento DATE NULL,
        cidade VARCHAR(80) NULL,
        rede VARCHAR(120) NULL,
        desde CHAR(7) NULL,
        generos VARCHAR(600) NULL,
        livro_favorito VARCHAR(200) NULL,
        aceita_novidades TINYINT(1) NOT NULL DEFAULT 0,
        foto VARCHAR(80) NULL,
        consentimento_em DATETIME NOT NULL,
        ip VARCHAR(45) NULL,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY email_unico (email)
    ) DEFAULT CHARSET=utf8mb4");
    // Tabela criada antes desta coluna existir.
    $colunas = $pdo->query("SHOW COLUMNS FROM membros LIKE 'aceita_novidades'")->fetchAll();
    if (!$colunas) {
        $pdo->exec('ALTER TABLE membros ADD aceita_novidades TINYINT(1) NOT NULL DEFAULT 0 AFTER livro_favorito');
    }
} catch (Throwable $e) {
    error_log('cadastro: banco indisponível: ' . $e->getMessage());
    responder(503, ['ok' => false, 'erro' => 'O banco de dados do clube não respondeu.']);
}

$ip = $_SERVER['REMOTE_ADDR'] ?? '';
// Limite simples contra abuso: no máximo 5 fichas por hora do mesmo endereço.
$q = $pdo->prepare('SELECT COUNT(*) FROM membros WHERE ip = ? AND criado_em > NOW() - INTERVAL 1 HOUR');
$q->execute([$ip]);
if ((int) $q->fetchColumn() >= 5) {
    responder(429, ['ok' => false, 'erro' => 'Muitas fichas enviadas daqui. Tente mais tarde.']);
}

$q = $pdo->prepare('SELECT numero FROM membros WHERE email = ?');
$q->execute([$email]);
if ($q->fetchColumn()) {
    responder(409, ['ok' => false, 'erro' => 'Já existe uma ficha com este e-mail. Se precisar corrigir algo, fale com a organização.']);
}

// Foto opcional: JPEG em data URL, já reduzida no navegador.
$foto = null;
$fotoBruta = isset($d['foto']) && is_string($d['foto']) ? $d['foto'] : '';
if ($fotoBruta !== '') {
    if (!preg_match('#^data:image/jpeg;base64,([A-Za-z0-9+/=]+)$#', $fotoBruta, $m)) {
        responder(422, ['ok' => false, 'erro' => 'A foto não veio no formato esperado.']);
    }
    $bytes = base64_decode($m[1], true);
    $info = $bytes !== false && strlen($bytes) <= 600_000 ? @getimagesizefromstring($bytes) : false;
    if (!$info || $info[2] !== IMAGETYPE_JPEG) {
        responder(422, ['ok' => false, 'erro' => 'A foto não pôde ser lida.']);
    }
    // Fora do public_html: assim cada nova publicação do site não apaga as fotos
    // e elas nunca ficam acessíveis por endereço da web.
    $pasta = dirname(__DIR__, 2) . '/dados-clube/fotos';
    if (!is_dir($pasta) && !mkdir($pasta, 0750, true)) {
        responder(500, ['ok' => false, 'erro' => 'Não foi possível guardar a foto.']);
    }
    $foto = bin2hex(random_bytes(16)) . '.jpg';
    if (file_put_contents($pasta . '/' . $foto, $bytes) === false) {
        responder(500, ['ok' => false, 'erro' => 'Não foi possível guardar a foto.']);
    }
}

$q = $pdo->prepare('INSERT INTO membros
    (nome, apelido, email, telefone, nascimento, cidade, rede, desde, generos, livro_favorito, aceita_novidades, foto, consentimento_em, ip)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)');
$q->execute([
    $nome,
    texto($d, 'apelido', 80) ?: null,
    $email,
    texto($d, 'telefone', 40) ?: null,
    $nascimento,
    texto($d, 'cidade', 80) ?: null,
    texto($d, 'rede', 120) ?: null,
    $desde,
    $generos ? implode(', ', $generos) : null,
    texto($d, 'livroFavorito', 200) ?: null,
    $novidades ? 1 : 0,
    $foto,
    $ip,
]);
$numero = (int) $pdo->lastInsertId();

// Quem acabou de fazer a ficha já fica logado na área do membro neste aparelho.
try {
    require __DIR__ . '/sessao-membro.php';
    tabelasMembro($pdo);
    criarSessaoMembro($pdo, $numero);
} catch (Throwable $e) {
    error_log('cadastro: sessão do membro: ' . $e->getMessage());
}

$noReach = false;
if ($novidades) {
    require __DIR__ . '/reach.php';
    $noReach = adicionarAoReach($cfg, $email, $nome, $cfg['reach_etiquetas'] ?? []);
}

require __DIR__ . '/email-boas-vindas.php';
$enviado = enviarBoasVindas($cfg, $email, texto($d, 'apelido', 80) ?: explode(' ', $nome)[0], $numero);

if (!empty($cfg['email_aviso'])) {
    $assunto = '=?UTF-8?B?' . base64_encode('Nova inscrição no clube: ' . $nome) . '?=';
    $corpo = "Nº {$numero}\nNome: {$nome}\nE-mail: {$email}\nCidade: " . texto($d, 'cidade', 80) . "\n";
    require_once __DIR__ . '/enviar-email.php';
    enviarEmail($cfg, $cfg['email_aviso'], $assunto, $corpo, [
        'From: ' . $cfg['email_remetente'],
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ]);
}

responder(201, ['ok' => true, 'numero' => $numero, 'email_enviado' => $enviado, 'novidades' => $noReach]);
