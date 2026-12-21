<?php
/*
 * Clube Online: assinaturas pelo Mercado Pago (conta de pessoa física, CPF).
 *
 * Como funciona:
 *  - O membro escolhe o plano no site; criamos uma assinatura "pendente" no Mercado Pago
 *    (POST /preapproval) e mandamos a pessoa para a página de pagamento dele.
 *  - Quando o pagamento é aprovado, o Mercado Pago avisa api/pagamento.php (webhook),
 *    e a rotina de hora em hora (api/rotina.php) confere de novo, por garantia.
 *  - Nunca confiamos no que chega no aviso: sempre perguntamos o estado ao Mercado Pago
 *    com a nossa chave, que fica só no config-clube.php (fora do public_html).
 *
 * Quem cancela continua com acesso até o fim do período que já pagou (ativo_ate).
 */
declare(strict_types=1);

date_default_timezone_set('America/Sao_Paulo');

const PLANOS_ONLINE = [
    'mensal' => ['nome' => 'Mensal', 'valor' => 29.90, 'meses' => 1],
    'anual' => ['nome' => 'Anual', 'valor' => 299.00, 'meses' => 12],
];

function agora(): string
{
    return date('Y-m-d H:i:s');
}

function onlineDisponivel(array $cfg): bool
{
    return !empty($cfg['mp_token']);
}

function tabelasAssinatura(PDO $pdo): void
{
    $pdo->exec("CREATE TABLE IF NOT EXISTS assinaturas (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        numero INT UNSIGNED NOT NULL,
        plano VARCHAR(10) NOT NULL,
        valor DECIMAL(8,2) NOT NULL,
        mp_id VARCHAR(64) NULL,
        referencia VARCHAR(64) NOT NULL,
        email_pagamento VARCHAR(160) NOT NULL,
        status VARCHAR(16) NOT NULL DEFAULT 'pending',
        link_pagamento VARCHAR(300) NULL,
        proximo_pagamento DATETIME NULL,
        ativo_ate DATETIME NULL,
        boas_vindas_em DATETIME NULL,
        verificado_em DATETIME NULL,
        criado_em DATETIME NOT NULL,
        atualizado_em DATETIME NOT NULL,
        UNIQUE KEY por_mp (mp_id),
        KEY por_membro (numero)
    ) DEFAULT CHARSET=utf8mb4");
    foreach (['link_enviado_em', 'lembrete_enviado_em'] as $col) {
        if (!$pdo->query("SHOW COLUMNS FROM encontros LIKE '{$col}'")->fetchAll()) {
            $pdo->exec("ALTER TABLE encontros ADD {$col} DATETIME NULL");
        }
    }
}

/** Chamada à API do Mercado Pago. Devolve [status HTTP, resposta decodificada]. */
function mp(array $cfg, string $metodo, string $caminho, ?array $corpo = null): array
{
    $ch = curl_init(($cfg['mp_api'] ?? 'https://api.mercadopago.com') . $caminho); // mp_api: só para testes locais
    $cab = ['Authorization: Bearer ' . $cfg['mp_token'], 'Accept: application/json'];
    $op = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_CUSTOMREQUEST => $metodo];
    if ($corpo !== null) {
        $cab[] = 'Content-Type: application/json';
        $op[CURLOPT_POSTFIELDS] = json_encode($corpo, JSON_UNESCAPED_UNICODE);
    }
    if ($metodo === 'POST') {
        $cab[] = 'X-Idempotency-Key: ' . bin2hex(random_bytes(16));
    }
    $op[CURLOPT_HTTPHEADER] = $cab;
    curl_setopt_array($ch, $op);
    $txt = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $r = is_string($txt) ? json_decode($txt, true) : null;
    if ($status < 200 || $status >= 300) {
        error_log("mercado pago {$metodo} {$caminho}: {$status} " . substr((string) $txt, 0, 300));
    }
    return [$status, is_array($r) ? $r : []];
}

function dataMp(?string $v): ?string
{
    if (!$v) {
        return null;
    }
    try {
        return (new DateTime($v))->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('Y-m-d H:i:s');
    } catch (Throwable $e) {
        return null;
    }
}

/** Cria a assinatura pendente e devolve o link da página de pagamento. */
function criarAssinatura(PDO $pdo, array $cfg, int $numero, string $plano, string $emailPagamento): array
{
    $p = PLANOS_ONLINE[$plano];
    $ref = 'clube-' . $numero . '-' . bin2hex(random_bytes(6));
    $site = rtrim($cfg['site_url'] ?? '', '/');
    [$status, $r] = mp($cfg, 'POST', '/preapproval', [
        'reason' => 'Clube Online · Cansei! Vou ler um livro. · plano ' . mb_strtolower($p['nome']),
        'external_reference' => $ref,
        'payer_email' => $emailPagamento,
        'auto_recurring' => [
            'frequency' => $p['meses'],
            'frequency_type' => 'months',
            'transaction_amount' => $p['valor'],
            'currency_id' => 'BRL',
        ],
        'back_url' => $site . '/?assinatura=retorno',
        'status' => 'pending',
    ]);
    if ($status < 200 || $status >= 300 || empty($r['id']) || empty($r['init_point'])) {
        $msg = (string) ($r['message'] ?? '');
        if (stripos($msg, 'same user') !== false || stripos($msg, 'yourself') !== false) {
            return ['erro' => 'Este e-mail é o da própria conta do clube no Mercado Pago. Use o e-mail de quem vai pagar.'];
        }
        return ['erro' => 'O Mercado Pago não respondeu agora. Tente de novo em alguns minutos.'];
    }
    $agora = agora();
    $pdo->prepare('INSERT INTO assinaturas (numero, plano, valor, mp_id, referencia, email_pagamento, status, link_pagamento,
            verificado_em, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$numero, $plano, $p['valor'], $r['id'], $ref, $emailPagamento, $r['status'] ?? 'pending',
            $r['init_point'], $agora, $agora, $agora]);
    return ['link' => $r['init_point']];
}

/**
 * Pergunta ao Mercado Pago o estado de uma assinatura e atualiza o banco.
 * Só mexe em assinaturas criadas por este site (mp_id já está na tabela).
 */
function atualizarAssinatura(PDO $pdo, array $cfg, string $mpId): void
{
    $q = $pdo->prepare('SELECT * FROM assinaturas WHERE mp_id = ?');
    $q->execute([$mpId]);
    $a = $q->fetch();
    if (!$a) {
        return;
    }
    [$status, $r] = mp($cfg, 'GET', '/preapproval/' . rawurlencode($mpId));
    if ($status !== 200 || empty($r['status'])) {
        return;
    }
    $novo = (string) $r['status']; // pending, authorized, paused, cancelled
    $proximo = dataMp($r['next_payment_date'] ?? null);
    $ativoAte = $a['ativo_ate'];
    if ($novo === 'authorized') {
        // Pagou o período atual: o acesso vale até a próxima cobrança (+2 dias de folga).
        $ate = $proximo ? date('Y-m-d H:i:s', strtotime($proximo) + 2 * 86400)
            : date('Y-m-d H:i:s', strtotime('+' . PLANOS_ONLINE[$a['plano']]['meses'] . ' month'));
        if (!$ativoAte || $ate > $ativoAte) {
            $ativoAte = $ate;
        }
    } elseif ($a['status'] === 'authorized' && $a['proximo_pagamento']) {
        // Cancelou (ou pausou): fica com acesso até o dia em que seria a próxima cobrança.
        $ativoAte = $a['proximo_pagamento'];
    }
    $pdo->prepare('UPDATE assinaturas SET status = ?, proximo_pagamento = ?, ativo_ate = ?, verificado_em = ?, atualizado_em = ? WHERE id = ?')
        ->execute([$novo, $novo === 'authorized' ? $proximo : null, $ativoAte, agora(), agora(), $a['id']]);

    if ($novo === 'authorized' && !$a['boas_vindas_em']) {
        $pdo->prepare('UPDATE assinaturas SET boas_vindas_em = ? WHERE id = ?')->execute([agora(), $a['id']]);
        emailBoasVindasOnline($pdo, $cfg, (int) $a['numero'], $a['plano']);
    }
}

function assinaturaAtivaSql(): string
{
    return "(a.status = 'authorized' OR a.ativo_ate > ?)";
}

function membroAssinante(PDO $pdo, int $numero): bool
{
    $q = $pdo->prepare('SELECT COUNT(*) FROM assinaturas a WHERE a.numero = ? AND ' . assinaturaAtivaSql());
    $q->execute([$numero, agora()]);
    return (int) $q->fetchColumn() > 0;
}

/** Próximo encontro online (a partir de hoje), com o link da sala. */
function proximoEncontroOnline(PDO $pdo): ?array
{
    $q = $pdo->prepare("SELECT id, data, hora, titulo, livro, link, observacoes FROM encontros
        WHERE tipo = 'online' AND data >= ? ORDER BY data, hora LIMIT 1");
    $q->execute([date('Y-m-d')]);
    $e = $q->fetch();
    return $e ?: null;
}

/** O que o site mostra para o membro logado na página do Clube Online. */
function estadoOnline(PDO $pdo, array $cfg, int $numero): array
{
    $estado = ['disponivel' => onlineDisponivel($cfg), 'ativo' => false, 'assinatura' => null, 'encontro' => null, 'cupons' => []];
    try {
        $q = $pdo->prepare('SELECT * FROM assinaturas WHERE numero = ? ORDER BY (status = \'authorized\') DESC, atualizado_em DESC LIMIT 1');
        $q->execute([$numero]);
        $a = $q->fetch();
    } catch (Throwable $e) {
        return $estado;
    }
    if ($a) {
        $estado['assinatura'] = [
            'plano' => $a['plano'],
            'status' => $a['status'],
            'proximo_pagamento' => $a['proximo_pagamento'],
            'ativo_ate' => $a['ativo_ate'],
            'link_pagamento' => $a['status'] === 'pending' ? $a['link_pagamento'] : null,
        ];
    }
    $estado['ativo'] = membroAssinante($pdo, $numero);
    if ($estado['ativo']) {
        $estado['encontro'] = proximoEncontroOnline($pdo);
        $estado['cupons'] = $pdo->query("SELECT id, codigo, como_usar FROM parceiros
            WHERE para_quem = 'assinantes' AND ativo = 1 AND (validade IS NULL OR validade >= CURDATE())")->fetchAll();
        foreach ($estado['cupons'] as &$c) {
            $c['id'] = (int) $c['id'];
        }
        unset($c);
    }
    return $estado;
}

/* ---------- E-mails ---------- */

function emailTexto(array $cfg, string $para, string $assunto, string $corpo): bool
{
    require_once __DIR__ . '/enviar-email.php';
    $nome = $cfg['email_nome'] ?? 'Cansei! Vou ler um livro.';
    return enviarEmail($cfg, $para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $corpo, [
        'From: =?UTF-8?B?' . base64_encode($nome) . '?= <' . $cfg['email_remetente'] . '>',
        'MIME-Version: 1.0',
        'Content-Type: text/plain; charset=UTF-8',
    ]);
}

function dataBr(string $data): string
{
    $dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
    $t = strtotime($data);
    return $dias[(int) date('w', $t)] . ', ' . date('d/m', $t);
}

function textoEncontro(array $e): string
{
    $sobre = $e['livro'] ?: ($e['titulo'] ?: 'Encontro do clube');
    $t = "📚 {$sobre}\n🗓 " . dataBr($e['data']) . ($e['hora'] ? " às {$e['hora']}" : '') . "\n";
    $t .= $e['link'] ? "🔗 Link da sala: {$e['link']}\n" : "🔗 O link da sala chega por e-mail na véspera.\n";
    if (!empty($e['observacoes'])) {
        $t .= "\n{$e['observacoes']}\n";
    }
    return $t;
}

function emailBoasVindasOnline(PDO $pdo, array $cfg, int $numero, string $plano): void
{
    $q = $pdo->prepare('SELECT nome, apelido, email FROM membros WHERE numero = ?');
    $q->execute([$numero]);
    $m = $q->fetch();
    if (!$m) {
        return;
    }
    $nome = $m['apelido'] ?: explode(' ', trim($m['nome']))[0];
    $site = rtrim($cfg['site_url'] ?? '', '/');
    $e = proximoEncontroOnline($pdo);
    $corpo = "Oi, {$nome}!\n\nSua assinatura do Clube Online (plano " . mb_strtolower(PLANOS_ONLINE[$plano]['nome']) . ") está ativa. Que alegria ter você com a gente também de longe!\n\n"
        . "Como funciona:\n"
        . "• Um encontro ao vivo por mês, pelo Zoom, para conversar sobre o livro.\n"
        . "• O link da sala chega neste e-mail, com um lembrete na véspera.\n"
        . "• Os descontos exclusivos dos parceiros aparecem no site, em Benefícios, quando você entra com o seu e-mail.\n\n"
        . ($e ? "Próximo encontro online:\n" . textoEncontro($e) . "\n" : "A data do próximo encontro online sai em breve. Você recebe tudo por aqui.\n\n")
        . "Para ver ou cancelar a assinatura: {$site}/#online\n\nBoas leituras!\n" . ($cfg['email_nome'] ?? 'Cansei! Vou ler um livro.') . "\n";
    emailTexto($cfg, $m['email'], 'Bem-vinda(o) ao Clube Online ✦', $corpo);
}

/** Manda o link do encontro para todas as pessoas com assinatura ativa. Devolve quantas receberam. */
function enviarLinkAosAssinantes(PDO $pdo, array $cfg, array $e, bool $lembrete): array
{
    $q = $pdo->prepare('SELECT DISTINCT m.email, m.nome, m.apelido FROM assinaturas a JOIN membros m ON m.numero = a.numero WHERE ' . assinaturaAtivaSql());
    $q->execute([agora()]);
    $site = rtrim($cfg['site_url'] ?? '', '/');
    $assunto = ($lembrete ? 'Amanhã tem Clube Online' : 'Link do próximo encontro online') . ' · ' . date('d/m', strtotime($e['data']));
    $enviados = 0;
    $falhas = 0;
    foreach ($q->fetchAll() as $m) {
        $nome = $m['apelido'] ?: explode(' ', trim($m['nome']))[0];
        $corpo = "Oi, {$nome}!\n\n" . ($lembrete ? "Passando para lembrar do nosso encontro online:\n\n" : "Aqui estão os detalhes do próximo encontro online:\n\n")
            . textoEncontro($e) . "\nO link também fica no site, na página do Clube Online: {$site}/#online\n\nAté lá!\n"
            . ($cfg['email_nome'] ?? 'Cansei! Vou ler um livro.') . "\n";
        if (emailTexto($cfg, $m['email'], $assunto, $corpo)) {
            $enviados++;
        } else {
            $falhas++;
        }
    }
    return ['enviados' => $enviados, 'falhas' => $falhas];
}
