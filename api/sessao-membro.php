<?php
/*
 * Login do membro, sem senha: a pessoa digita o e-mail da ficha e recebe um código
 * de 6 números (vale 15 minutos, 5 tentativas). O código é digitado no próprio site,
 * o que funciona também no app instalado no iPhone (que não divide cookies com o Safari).
 * A sessão dura 1 ano. No banco ficam só os resumos (sha256) dos códigos.
 *
 * Usado por membro.php, cadastro.php e arquivo.php (todas já têm um PDO aberto).
 */
declare(strict_types=1);

const COOKIE_MEMBRO = 'clube_membro';

function tabelasMembro(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS membro_acessos (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        resumo CHAR(64) NOT NULL,
        numero INT UNSIGNED NOT NULL,
        tipo VARCHAR(8) NOT NULL,
        tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
        expira_em DATETIME NOT NULL,
        ip VARCHAR(45) NULL,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        KEY por_resumo (resumo),
        KEY por_numero (numero, tipo)
    ) DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS leituras (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        numero INT UNSIGNED NOT NULL,
        livro_id VARCHAR(40) NULL,
        titulo VARCHAR(200) NOT NULL,
        autor VARCHAR(160) NULL,
        status VARCHAR(8) NOT NULL DEFAULT 'lido',
        nota TINYINT UNSIGNED NULL,
        resenha TEXT NULL,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        atualizado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        KEY por_membro (numero),
        UNIQUE KEY livro_do_membro (numero, livro_id)
    ) DEFAULT CHARSET=utf8mb4");
}

function criarSessaoMembro(PDO $pdo, int $numero): void
{
    $sessao = bin2hex(random_bytes(32));
    $pdo->prepare("INSERT INTO membro_acessos (resumo, numero, tipo, expira_em, ip) VALUES (?, ?, 'sessao', NOW() + INTERVAL 365 DAY, ?)")
        ->execute([hash('sha256', $sessao), $numero, $_SERVER['REMOTE_ADDR'] ?? '']);
    cookieMembro($sessao, time() + 365 * 86400);
}

/** Número da ficha de quem está logado, ou null. */
function membroLogado(PDO $pdo): ?int
{
    $codigo = $_COOKIE[COOKIE_MEMBRO] ?? '';
    if (!is_string($codigo) || !preg_match('/^[a-f0-9]{64}$/', $codigo)) {
        return null;
    }
    $q = $pdo->prepare("SELECT a.numero FROM membro_acessos a JOIN membros m ON m.numero = a.numero
        WHERE a.resumo = ? AND a.tipo = 'sessao' AND a.expira_em > NOW()");
    $q->execute([hash('sha256', $codigo)]);
    $n = $q->fetchColumn();
    return $n ? (int) $n : null;
}

function encerrarSessaoMembro(PDO $pdo): void
{
    $codigo = $_COOKIE[COOKIE_MEMBRO] ?? '';
    if (is_string($codigo) && preg_match('/^[a-f0-9]{64}$/', $codigo)) {
        $pdo->prepare("DELETE FROM membro_acessos WHERE resumo = ? AND tipo = 'sessao'")->execute([hash('sha256', $codigo)]);
    }
    cookieMembro('', time() - 3600);
}

function cookieMembro(string $valor, int $expira): void
{
    setcookie(COOKIE_MEMBRO, $valor, [
        'expires' => $expira,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}
