<?php
/*
 * Peças comuns às páginas do servidor (painel e conteúdo público):
 * configuração, banco, respostas em JSON e as tabelas de parceiros e encontros.
 * A ficha de inscrição (cadastro.php) continua independente.
 */
declare(strict_types=1);

function responder(int $status, array $dados): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

function configuracao(): array
{
    static $cfg = null;
    if ($cfg !== null) {
        return $cfg;
    }
    $arquivo = __DIR__ . '/config.local.php';
    if (!is_file($arquivo)) {
        responder(503, ['ok' => false, 'erro' => 'O servidor do clube ainda não foi configurado.']);
    }
    $cfg = require $arquivo;
    $extra = dirname(__DIR__, 2) . '/config-clube.php';
    if (is_file($extra)) {
        $e = require $extra;
        if (is_array($e)) {
            $cfg = array_merge($cfg, $e);
        }
    }
    return $cfg;
}

/** Pasta de dados fora do public_html (não é apagada a cada publicação). */
function pastaDados(string $sub): string
{
    $p = dirname(__DIR__, 2) . '/dados-clube/' . $sub;
    if (!is_dir($p)) {
        @mkdir($p, 0750, true);
    }
    return $p;
}

function banco(): PDO
{
    static $pdo = null;
    if ($pdo) {
        return $pdo;
    }
    $cfg = configuracao();
    try {
        $pdo = new PDO(
            'mysql:host=' . $cfg['db_host'] . ';dbname=' . $cfg['db_nome'] . ';charset=utf8mb4',
            $cfg['db_usuario'],
            $cfg['db_senha'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => false,
             PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    } catch (Throwable $e) {
        error_log('banco indisponível: ' . $e->getMessage());
        responder(503, ['ok' => false, 'erro' => 'O banco de dados do clube não respondeu.']);
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS parceiros (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        nome VARCHAR(120) NOT NULL,
        categoria VARCHAR(60) NULL,
        beneficio VARCHAR(300) NOT NULL,
        como_usar VARCHAR(60) NULL,
        codigo VARCHAR(80) NULL,
        para_quem VARCHAR(12) NOT NULL DEFAULT 'todos',
        link VARCHAR(200) NULL,
        whatsapp VARCHAR(40) NULL,
        endereco VARCHAR(200) NULL,
        cidade VARCHAR(80) NULL,
        validade DATE NULL,
        logo VARCHAR(80) NULL,
        observacoes VARCHAR(300) NULL,
        ativo TINYINT(1) NOT NULL DEFAULT 1,
        ordem INT NOT NULL DEFAULT 0,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS encontros (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        data DATE NOT NULL,
        hora VARCHAR(5) NULL,
        tipo VARCHAR(12) NOT NULL DEFAULT 'presencial',
        titulo VARCHAR(160) NULL,
        livro VARCHAR(160) NULL,
        local VARCHAR(200) NULL,
        link VARCHAR(300) NULL,
        observacoes VARCHAR(400) NULL,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) DEFAULT CHARSET=utf8mb4");
    return $pdo;
}

function texto(array $d, string $campo, int $max = 200): string
{
    $v = isset($d[$campo]) && is_scalar($d[$campo]) ? trim((string) $d[$campo]) : '';
    $v = preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/u', ' ', $v) ?? '';
    return mb_substr($v, 0, $max);
}

function dataValida(string $v): ?string
{
    return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;
}
