<?php
/*
 * Login da administradora por link no e-mail (sem senha).
 * - Só os e-mails da lista 'admins' do config.local.php podem entrar.
 * - O link vale 20 minutos e uma vez só; a sessão dura 30 dias.
 * - No banco ficam apenas os resumos (sha256) dos códigos, nunca os códigos.
 */
declare(strict_types=1);

const COOKIE_ADMIN = 'clube_admin';

function tabelasSessao(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_acessos (
        resumo CHAR(64) PRIMARY KEY,
        email VARCHAR(160) NOT NULL,
        tipo VARCHAR(8) NOT NULL,
        expira_em DATETIME NOT NULL,
        ip VARCHAR(45) NULL,
        criado_em DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) DEFAULT CHARSET=utf8mb4");
}

function adminsPermitidas(): array
{
    return array_map('mb_strtolower', configuracao()['admins'] ?? []);
}

function adminLogada(): ?string
{
    $codigo = $_COOKIE[COOKIE_ADMIN] ?? '';
    if (!is_string($codigo) || !preg_match('/^[a-f0-9]{64}$/', $codigo)) {
        return null;
    }
    $pdo = banco();
    tabelasSessao($pdo);
    $q = $pdo->prepare("SELECT email FROM admin_acessos WHERE resumo = ? AND tipo = 'sessao' AND expira_em > NOW()");
    $q->execute([hash('sha256', $codigo)]);
    $email = $q->fetchColumn();
    return $email && in_array($email, adminsPermitidas(), true) ? $email : null;
}

function cookieAdmin(string $valor, int $expira): void
{
    setcookie(COOKIE_ADMIN, $valor, [
        'expires' => $expira,
        'path' => '/',
        'secure' => true,
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
}
