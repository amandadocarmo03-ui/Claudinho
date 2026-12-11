<?php
// Copie para config.local.php no servidor (fora do Git) e preencha.
// Nunca coloque senhas reais neste arquivo de exemplo.
return [
    // E-mails que podem entrar no painel da administradora (admin.html), por link no e-mail.
    'admins' => ['contato@canseivoulerumlivro.com'],
    'db_host' => '127.0.0.1',
    'db_nome' => 'u000000000_clube',
    'db_usuario' => 'u000000000_clube',
    'db_senha' => '',
    // Remetente dos e-mails automáticos (precisa ser um endereço do domínio do site).
    'email_remetente' => 'naoresponda@canseivoulerumlivro.com',
    'email_nome' => 'Cansei! Vou ler um livro.',
    // Caixa de e-mail do domínio usada para enviar (smtp.hostinger.com, porta 465).
    // Sem usuário e senha, o envio usa o mail() do PHP, que o Gmail costuma recusar.
    'smtp_host' => 'smtp.hostinger.com',
    'smtp_porta' => 465,
    'smtp_usuario' => '',
    'smtp_senha' => '',
    // Hostinger Reach (e-mail marketing). O token NÃO fica aqui: vai no arquivo
    // config-clube.php, uma pasta acima do public_html:  <?php return ['reach_token' => '...'];
    'reach_perfil' => '',
    'reach_etiquetas' => [],
    // Opcional: recebe um aviso a cada nova inscrição. Vazio desliga o aviso.
    'email_aviso' => '',
    // Endereço público do site, usado nos links do e-mail.
    'site_url' => 'https://canseivoulerumlivro.com/',
    'grupo_whatsapp' => '',
];
