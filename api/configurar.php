<?php
/*
 * Página de configuração do e-mail, do Reach e do Mercado Pago, para não precisar do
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

function testarMercadoPago(string $token): ?array
{
    $ch = curl_init('https://api.mercadopago.com/users/me');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Accept: application/json'],
    ]);
    $txt = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $r = is_string($txt) ? json_decode($txt, true) : null;
    return $status === 200 && is_array($r) ? $r : null;
}

$atual = [];
if (is_file($arquivo)) {
    $lido = require $arquivo;
    $atual = is_array($lido) ? $lido : [];
}
$contaMp = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $senha = (string) ($_POST['senha'] ?? '');
    $token = trim((string) ($_POST['token'] ?? ''));
    $mp = trim((string) ($_POST['mp'] ?? ''));
    if ($senha === '') {
        $mensagem = 'Digite a senha da caixa contato@.';
    } elseif ($token === '' && empty($atual['reach_token'])) {
        $mensagem = 'Falta a chave do Reach.';
    } elseif (!loginSmtp($caixa, $senha)) {
        sleep(3);
        $mensagem = 'A senha da caixa contato@ não confere. Confira no hPanel (E-mails → contato@ → Alterar senha) e tente de novo.';
    } else {
        $dados = array_merge($atual, [
            'smtp_usuario' => $caixa,
            'smtp_senha' => $senha,
            'email_remetente' => $caixa,
        ]);
        if ($token !== '') {
            $status = testarReach((string) ($base['reach_perfil'] ?? ''), $token);
            if ($status < 200 || $status >= 300) {
                $mensagem = "A chave do Reach não foi aceita (código {$status}). Gere uma nova no Reach e cole de novo, inteira.";
            }
            $dados['reach_token'] = $token;
        }
        if ($mensagem === '' && $mp !== '') {
            if (strpos($mp, 'APP_USR-') !== 0) {
                $mensagem = 'Use o "Access Token" de PRODUÇÃO do Mercado Pago (começa com APP_USR-). O de teste começa com TEST-.';
            } elseif (!($conta = testarMercadoPago($mp))) {
                $mensagem = 'O Mercado Pago não aceitou esse Access Token. Copie de novo, inteiro, em Suas integrações → Credenciais de produção.';
            } else {
                $dados['mp_token'] = $mp;
                $contaMp = (string) ($conta['nickname'] ?? $conta['email'] ?? '');
            }
        }
        if ($mensagem === '') {
            $conteudo = "<?php\n// Gerado por api/configurar.php em " . date('d/m/Y H:i') . "\nreturn " . var_export($dados, true) . ";\n";
            if (@file_put_contents($arquivo, $conteudo, LOCK_EX) === false) {
                $mensagem = 'Não consegui salvar o arquivo no servidor.';
            } else {
                @chmod($arquivo, 0600);
                $ok = true;
                $atual = $dados;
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
<title>Configurar o clube</title>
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
  <h1>Configurar o clube</h1>
  <?php if ($ok): ?>
    <div class="aviso certo"><strong>Pronto, tudo salvo!</strong> Tudo conferiu e já está guardado no servidor, fora do site público.
      <?php if ($contaMp): ?><br><br>Mercado Pago conectado: <b><?= htmlspecialchars($contaMp) ?></b>. As assinaturas do Clube Online já estão abertas no site.<?php endif; ?>
      <br><br>Pode fechar esta página e avisar o Claude.</div>
  <?php else: ?>
    <?php if ($mensagem): ?><div class="aviso erro"><?= htmlspecialchars($mensagem) ?></div><?php endif; ?>
    <?php if ($jaExiste): ?><div class="aviso certo">Já existe uma configuração salva. As chaves que você deixar em branco continuam as mesmas.</div><?php endif; ?>
    <form method="post" autocomplete="off">
      <label for="senha">Senha da caixa contato@canseivoulerumlivro.com
        <small>A mesma que você criou no hPanel para essa caixa.</small></label>
      <input id="senha" name="senha" type="password" required>
      <label for="token">Chave de API do Reach
        <small><?= empty($atual['reach_token']) ? 'No hPanel: Reach → Configurações → API → criar chave. Copie e cole aqui inteira.' : 'Já está salva. Deixe em branco para manter a atual.' ?></small></label>
      <input id="token" name="token" type="password" <?= empty($atual['reach_token']) ? 'required' : '' ?>>
      <label for="mp">Access Token do Mercado Pago (Clube Online)
        <small><?= empty($atual['mp_token']) ? 'Mercado Pago Developers → Suas integrações → sua aplicação → Credenciais de produção → Access Token (começa com APP_USR-).' : 'Já está salvo. Deixe em branco para manter o atual.' ?></small></label>
      <input id="mp" name="mp" type="password" autocomplete="off">
      <button type="submit">Conferir e salvar</button>
    </form>
  <?php endif; ?>
</main>
</body>
</html>
