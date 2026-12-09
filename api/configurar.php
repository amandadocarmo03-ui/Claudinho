<?php
/*
 * Página de configuração do e-mail e do Reach, para não precisar do
 * Gerenciador de Arquivos. Grava config-clube.php uma pasta acima do
 * public_html (fora do site público).
 *
 * Proteção: só salva se a senha digitada fizer login de verdade na caixa
 * contato@ (SMTP da Hostinger). Quem não sabe essa senha não muda nada.
 * A chave do Reach também é testada antes de salvar.
 */
declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$base = is_file(__DIR__ . '/config.local.php') ? require __DIR__ . '/config.local.php' : [];
$arquivo = dirname(__DIR__, 2) . '/config-clube.php';
$caixa = 'contato@canseivoulerumlivro.com';
$mensagem = '';
$ok = false;

function loginSmtp(string $usuario, string $senha): bool
{
    $s = @stream_socket_client('ssl://smtp.hostinger.com:465', $errno, $errstr, 15);
    if (!$s) {
        return false;
    }
    stream_set_timeout($s, 15);
    $ler = function () use ($s): string {
        $r = '';
        while (($l = fgets($s, 1024)) !== false) {
            $r .= $l;
            if (strlen($l) < 4 || $l[3] === ' ') {
                break;
            }
        }
        return $r;
    };
    $ler();
    fwrite($s, "EHLO configurar\r\n");
    $ler();
    fwrite($s, "AUTH LOGIN\r\n");
    $ler();
    fwrite($s, base64_encode($usuario) . "\r\n");
    $ler();
    fwrite($s, base64_encode($senha) . "\r\n");
    $resp = $ler();
    fwrite($s, "QUIT\r\n");
    fclose($s);
    return substr($resp, 0, 3) === '235';
}

function testarReach(string $perfil, string $token): int
{
    $ch = curl_init('https://developers.hostinger.com/api/reach/v1/profiles/' . rawurlencode($perfil) . '/contacts?per_page=1');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json'],
    ]);
    curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return $status;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $senha = (string) ($_POST['senha'] ?? '');
    $token = trim((string) ($_POST['token'] ?? ''));
    if ($senha === '' || $token === '') {
        $mensagem = 'Preencha os dois campos.';
    } elseif (!loginSmtp($caixa, $senha)) {
        sleep(3);
        $mensagem = 'A senha da caixa contato@ não confere. Confira no hPanel (E-mails → contato@ → Alterar senha) e tente de novo.';
    } else {
        $status = testarReach((string) ($base['reach_perfil'] ?? ''), $token);
        if ($status < 200 || $status >= 300) {
            $mensagem = "A chave do Reach não foi aceita (código {$status}). Gere uma nova no Reach e cole de novo, inteira.";
        } else {
            $dados = [
                'reach_token' => $token,
                'smtp_usuario' => $caixa,
                'smtp_senha' => $senha,
                'email_remetente' => $caixa,
            ];
            $conteudo = "<?php\n// Gerado por api/configurar.php em " . date('d/m/Y H:i') . "\nreturn " . var_export($dados, true) . ";\n";
            if (@file_put_contents($arquivo, $conteudo, LOCK_EX) === false) {
                $mensagem = 'Não consegui salvar o arquivo no servidor.';
            } else {
                @chmod($arquivo, 0600);
                $ok = true;
            }
        }
    }
}
$jaExiste = is_file($arquivo);
?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Configurar e-mail do clube</title>
<style>
  body { font-family: system-ui, sans-serif; background: #f6f1ea; color: #2b2320; margin: 0; padding: 24px 16px; }
  main { max-width: 480px; margin: 0 auto; background: #fff; border-radius: 14px; padding: 24px; box-shadow: 0 2px 12px rgba(0,0,0,.06); }
  h1 { font-size: 1.3rem; margin-top: 0; }
  label { display: block; font-weight: 600; margin: 18px 0 6px; }
  small { display: block; color: #6b5f58; font-weight: 400; margin-top: 4px; }
  input { width: 100%; box-sizing: border-box; padding: 12px; font-size: 1rem; border: 1px solid #cbbfb5; border-radius: 8px; }
  button { margin-top: 22px; width: 100%; padding: 14px; font-size: 1rem; font-weight: 700; border: 0; border-radius: 8px; background: #8a3b2e; color: #fff; cursor: pointer; }
  .aviso { padding: 12px; border-radius: 8px; margin: 12px 0; }
  .erro { background: #fde8e4; color: #8a1f12; }
  .certo { background: #e5f4e8; color: #1d5b2b; }
</style>
</head>
<body>
<main>
  <h1>Configurar e-mail do clube</h1>
  <?php if ($ok): ?>
    <div class="aviso certo"><strong>Pronto, tudo salvo!</strong> A senha e a chave conferiram e já estão guardadas no servidor, fora do site público. Pode fechar esta página e avisar o Claude.</div>
  <?php else: ?>
    <?php if ($mensagem): ?><div class="aviso erro"><?= htmlspecialchars($mensagem) ?></div><?php endif; ?>
    <?php if ($jaExiste): ?><div class="aviso certo">Já existe uma configuração salva. Se enviar de novo, ela é substituída.</div><?php endif; ?>
    <form method="post" autocomplete="off">
      <label for="senha">Senha da caixa contato@canseivoulerumlivro.com
        <small>A mesma que você criou no hPanel para essa caixa.</small></label>
      <input id="senha" name="senha" type="password" required>
      <label for="token">Chave de API do Reach
        <small>No hPanel: Reach → Configurações → API → criar chave. Copie e cole aqui inteira.</small></label>
      <input id="token" name="token" type="password" required>
      <button type="submit">Conferir e salvar</button>
    </form>
  <?php endif; ?>
</main>
</body>
</html>
