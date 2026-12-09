<?php
/*
 * Envio de e-mail do clube.
 * Com 'smtp_usuario' e 'smtp_senha' no config.local.php, envia autenticado pela
 * caixa de e-mail do domínio (smtp.hostinger.com) — é o que faz o Gmail aceitar.
 * Sem eles, cai no mail() do PHP, que os provedores costumam recusar.
 */
declare(strict_types=1);

function enviarEmail(array $cfg, string $para, string $assunto, string $corpo, array $cabecalhos): bool
{
    $remetente = $cfg['email_remetente'];
    if (empty($cfg['smtp_usuario']) || empty($cfg['smtp_senha'])) {
        return @mail($para, $assunto, $corpo, implode("\r\n", $cabecalhos), '-f' . $remetente);
    }

    $host = $cfg['smtp_host'] ?? 'smtp.hostinger.com';
    $porta = (int) ($cfg['smtp_porta'] ?? 465);
    $s = @stream_socket_client("ssl://{$host}:{$porta}", $errno, $errstr, 15);
    if (!$s) {
        error_log("smtp: sem conexão com {$host}: {$errstr}");
        return false;
    }
    stream_set_timeout($s, 15);
    $ler = function () use ($s): string {
        $resp = '';
        while (($linha = fgets($s, 1024)) !== false) {
            $resp .= $linha;
            if (strlen($linha) < 4 || $linha[3] === ' ') {
                break;
            }
        }
        return $resp;
    };
    $falar = function (string $cmd, array $esperado) use ($s, $ler): bool {
        if ($cmd !== '') {
            fwrite($s, $cmd . "\r\n");
        }
        $resp = $ler();
        if (!in_array(substr($resp, 0, 3), $esperado, true)) {
            error_log('smtp: resposta inesperada: ' . trim($resp));
            return false;
        }
        return true;
    };

    $mensagem = implode("\r\n", array_merge(
        $cabecalhos,
        ["To: <{$para}>", "Subject: {$assunto}", 'Date: ' . date('r'),
         'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . substr(strrchr($remetente, '@'), 1) . '>']
    )) . "\r\n\r\n" . $corpo;
    // Linhas que começam com ponto precisam ser duplicadas no protocolo SMTP.
    $mensagem = preg_replace('/^\./m', '..', str_replace(["\r\n", "\n"], ["\n", "\r\n"], $mensagem));

    $ok = $falar('', ['220'])
        && $falar('EHLO ' . ($_SERVER['SERVER_NAME'] ?? 'localhost'), ['250'])
        && $falar('AUTH LOGIN', ['334'])
        && $falar(base64_encode($cfg['smtp_usuario']), ['334'])
        && $falar(base64_encode($cfg['smtp_senha']), ['235'])
        && $falar("MAIL FROM:<{$remetente}>", ['250'])
        && $falar("RCPT TO:<{$para}>", ['250', '251'])
        && $falar('DATA', ['354'])
        && $falar($mensagem . "\r\n.", ['250']);
    fwrite($s, "QUIT\r\n");
    fclose($s);
    return $ok;
}
