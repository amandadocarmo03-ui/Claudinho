<?php
/*
 * E-mail de boas-vindas enviado logo depois da inscrição.
 * Para mudar o texto, edite as frases abaixo (o HTML usa estilos embutidos
 * porque os programas de e-mail ignoram folhas de estilo).
 */
declare(strict_types=1);

function enviarBoasVindas(array $cfg, string $para, string $nome, int $numero): bool
{
    $h = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    $site = $cfg['site_url'] ?? '';
    $grupo = $cfg['grupo_whatsapp'] ?? '';
    $num = str_pad((string) $numero, 3, '0', STR_PAD_LEFT);
    $clube = $cfg['email_nome'] ?? 'Cansei! Vou ler um livro.';

    $botaoGrupo = $grupo ? '<p style="margin:0 0 12px"><a href="' . $h($grupo) . '" style="display:inline-block;background:#d92d2f;color:#ffffff;text-decoration:none;font-weight:bold;padding:13px 26px;border-radius:999px">Entrar no grupo do WhatsApp</a></p>' : '';
    $botaoSite = $site ? '<p style="margin:0"><a href="' . $h($site) . '#beneficios" style="color:#172241;font-weight:bold">Ver minha carteirinha no site</a></p>' : '';

    $html = <<<HTML
<!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;background:#fbf6ee;font-family:Arial,Helvetica,sans-serif;color:#1d1b20">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#fbf6ee"><tr><td align="center" style="padding:24px 12px">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:22px 4px 22px 4px;overflow:hidden">
      <tr><td style="background:#172241;padding:28px 32px;color:#f4ecdf">
        <p style="margin:0 0 6px;font-size:13px;letter-spacing:2px;text-transform:uppercase;color:#f6c04f">Boas-vindas ao clube</p>
        <h1 style="margin:0;font-family:Georgia,serif;font-size:30px;line-height:1.15;color:#ffffff">Olá, {$h($nome)}!</h1>
      </td></tr>
      <tr><td style="padding:28px 32px;font-size:16px;line-height:1.6">
        <p style="margin:0 0 16px">Que alegria ter você no <b>{$h($clube)}</b>. Sua ficha foi assinada e agora você faz parte da nossa estante.</p>
        <p style="margin:0 0 20px;padding:14px 18px;background:#fbf6ee;border-left:4px solid #f6c04f;border-radius:4px">Seu número de sócio(a): <b style="font-family:Georgia,serif;font-size:20px;color:#172241">nº {$num}</b></p>
        <p style="margin:0 0 10px"><b>Os próximos passos:</b></p>
        <ol style="margin:0 0 22px;padding-left:20px">
          <li style="margin-bottom:6px">Entre no grupo do WhatsApp: é por lá que combinamos os encontros.</li>
          <li style="margin-bottom:6px">Pegue o livro do mês e boa leitura!</li>
          <li>No dia do encontro, faça o check-in no site para somar pontos e liberar benefícios.</li>
        </ol>
        {$botaoGrupo}
        {$botaoSite}
      </td></tr>
      <tr><td style="padding:18px 32px 26px;font-size:12px;line-height:1.5;color:#5e5862;border-top:1px solid #e6dac8">
        Você recebeu este e-mail porque se inscreveu no clube pelo site. Para corrigir ou apagar seus dados, é só responder a organização no Instagram @canseideserblogger.
      </td></tr>
    </table>
  </td></tr></table>
</body></html>
HTML;

    $texto = "Olá, {$nome}!\n\nQue alegria ter você no {$clube}. Seu número de sócio(a) é {$num}.\n\n"
        . ($grupo ? "Entre no grupo do WhatsApp: {$grupo}\n" : '')
        . ($site ? "Site do clube: {$site}\n" : '');

    $fronteira = 'b' . bin2hex(random_bytes(8));
    $corpo = "--{$fronteira}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($texto))
        . "--{$fronteira}\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($html))
        . "--{$fronteira}--";

    $remetente = $cfg['email_remetente'];
    $cabecalhos = [
        'From: =?UTF-8?B?' . base64_encode($clube) . "?= <{$remetente}>",
        'MIME-Version: 1.0',
        "Content-Type: multipart/alternative; boundary=\"{$fronteira}\"",
    ];
    $assunto = '=?UTF-8?B?' . base64_encode("Boas-vindas ao clube, {$nome}! 📚") . '?=';

    require_once __DIR__ . '/enviar-email.php';
    $ok = enviarEmail($cfg, $para, $assunto, $corpo, $cabecalhos);
    if (!$ok) {
        error_log('cadastro: e-mail de boas-vindas não saiu para o membro nº ' . $numero);
    }
    return $ok;
}
