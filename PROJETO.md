# Diário do projeto — site do clube "Cansei! Vou ler um livro."

Última atualização: 09/12/2026 · versão guardada: **v0.1-teste** (commit `3078bb1`) · visual atual: **v0.2** (aprovado pela Amanda)

## Onde estamos

Primeira versão completa, em fase de **refinamento antes de ir para o ambiente online**.

- Página de teste v0.1 (visual clássico): https://claude.ai/artifact/GQg3tF2GsnAKSpkyCHp5aX
- Página de teste v0.2 (visual novo, aprovado): https://claude.ai/artifact/6oxo64TQvL5BTN6BstDFVJ
- Código: branch `claude/book-club-website-273xna`; a v0.1-teste é o commit `3078bb1` (para voltar a ela: `git checkout 3078bb1`)

### O que já existe
- **Estante** com os 37 livros de jan/2024 a dez/2026 (importados da planilha do clube), em prateleiras por ano (2026 numa prateleira só desde a v9). Jul–nov/2026 (+ dez em "Lendo agora") vieram da planilha devolvida pela Amanda em 09/12/2026 (dados v5).
- **Encontros** com confirmação de presença ("Vou!") e check-in no dia.
- **Check-in**: diário de leituras com nota (1 a 5), resenha e presenças.
- **Membros**: ficha de inscrição e fichário com número de sócio.
- **Benefícios**: carteirinha digital e cupons de parceiros, liberados por número de presenças.
- **Próxima leitura** (indicação e votação), **Citações** e **Painel** (ranking, selos, aniversariantes, backup).
- **Modo curadoria** com senha (inicial `1234`).
- Logo oficial no topo e na carteirinha; ícones do app feitos a partir do livro do logo.

### Visual v0.2 (aprovado)
Referências: Prioli & Karnal (foto em destaque, CTA em pílula, cards com canto assimétrico), TAG Livros (título em duas cores),
Companhia das Letras (fundo creme, serifa forte, busca em pílula, filtros em pílula). Mapa em `docs/referencias/`.
- Paleta: creme `#fbf6ee`, azul-marinho `#172241`, vermelho do logo `#d92d2f`, amarelo do logo `#f6c04f`; estante continua em madeira
- Fontes: Newsreader (títulos), Hanken Grotesk (texto), Barlow Condensed (menus e rótulos)
- Nova aba **Início** (abertura com foto da criadora, números, como funciona, livro do momento, prévia da estante, benefícios, perguntas frequentes)
- Nova aba **A criadora** com link para @canseideserblogger
- Busca no topo (destaca os livros na estante) e filtros por ano; barra de navegação fixa no celular
- Foto da criadora: `img/criadora.jpg` (recortada 4:5 para a moldura em arco) ✓
- Texto de apresentação da criadora preenchido (09/12/2026) ✓
- Decisão (09/12/2026): sem nome no título — fica o @; o nome "Amanda" entra no início do texto de apresentação

### Gamificação e ranking (v0.3)
- Pontos: presença em encontro +50 · livro lido +30 · resenha +15 · citação +10 · indicação +10
- Níveis: Página 1 (0) · Capítulo aberto (100) · Leitura em dia (250) · Traça de livro (500) · Bibliófilo(a) (900) · Lenda da estante (1500)
- 13 conquistas (presença, sequência de encontros, leituras, resenhas, citações, indicação, assinatura)
- "Entrar" pelo e-mail ou nome da ficha (sem senha nesta versão) → boas-vindas com pontos, posição e próximo encontro
- Aba **Ranking** com pódio, critérios (pontos, encontros, leituras) e período (este ano / desde sempre); pódio também na Início
- "Minha jornada" (aba Check-in): nível, barra de pontos, posição, sequência e conquistas; comemoração ao subir de nível
- Curadoria → Painel: botão para carregar/remover **dados de demonstração** (membros e encontros fictícios)

### Clube Online (v0.3)
- Aba **Clube Online**: benefícios, planos (mensal e anual — **valores de exemplo**), área do assinante (próximo encontro online com link da sala, materiais e gravações), gerenciar/cancelar assinatura
- Encontros podem ser **presenciais** ou **online**; os online só liberam check-in e sala para assinantes
- Checkout em 3 etapas (plano → Pix ou cartão → confirmação) em **modo de demonstração**: nada é cobrado e nenhum dado de cartão é pedido
- `js/pagamento.js` concentra a integração; para cobrar de verdade é preciso: conta no provedor (Mercado Pago ou Stripe), servidor com as chaves e webhook confirmando o pagamento (ver "Para subir ao ambiente online")
- A definir pela Amanda: valores dos planos, provedor de pagamento, plataforma da sala (Zoom, Meet…)

### Decisões tomadas
- Nome oficial: **"Cansei! Vou ler um livro."** (com ponto final, igual ao logo).
- *Pequena coreografia do adeus* e *Peso do pássaro morto* (Aline Bei, mai/2025) ficam como **dois livros separados**.
- Estética de biblioteca clássica (madeira, pergaminho, lombadas), com vermelho e dourado puxados do logo.

## Pendências e próximos passos

**Funcionalidades novas planejadas**
- [x] **Aba "Clube Online"** — feita em modo demonstração (v0.3); falta ligar o pagamento real
  - Precisa do banco de dados e do login (ver "Para subir ao ambiente online")
  - Pagamento recorrente no Brasil: Mercado Pago, Asaas, Pagar.me ou Stripe (comparar taxas, Pix/cartão/boleto)
  - Caminho sugerido: 1º link de assinatura do próprio provedor (sem servidor); 2º confirmação automática do pagamento (webhook) liberando o acesso do membro
  - **Decisões da Amanda (11/12/2026):** plano **mensal** + plano **anual com desconto**; assinante recebe o **link do encontro online ao vivo** por e-mail automático (sem gravações, sem material de leitura, sem livro físico) e **descontos exclusivos de parceiros**; encontros **presenciais seguem gratuitos** e separados — quem quer o online paga, inclusive quem vai ao presencial; **sem período de teste**; conta Mercado Pago **PJ** (empresa no Simples Nacional)
  - Proposta técnica: mensal = assinatura recorrente no cartão (Mercado Pago Assinaturas); anual = pagamento único (Pix, cartão parcelado ou boleto) com acesso por 12 meses; e-mail do link do encontro sai do site só para assinantes em dia (ao cadastrar o encontro no painel + lembrete na véspera)
  - Lembrar: direito de arrependimento de 7 dias (CDC art. 49) vale mesmo sem período de teste; nota fiscal (NFS-e) e CNAE: confirmar com o contador
  - Valores aprovados: **R$ 29,90/mês** e **R$ 299/ano**. Encontro online **1 vez por mês**, provavelmente **Zoom** (a Amanda manda o link de cada encontro)
  - Planilha de parceiros enviada (11/12/2026) para a Amanda preencher (colunas: nome, categoria, benefício, como usar, cupom, para quem, link, WhatsApp, endereço, cidade, validade, logo)
- [x] **Painel da administradora** (11/12/2026): `admin.html` + `api/admin.php`. Entrada por link no e-mail (só os e-mails de `admins` no `config.local.php`; hoje `contato@`), link vale 20 min, sessão 30 dias (cookie HttpOnly/SameSite=Strict). Abas: **Inscritos** (ficha completa, foto, planilha CSV, excluir ficha para pedidos LGPD), **Parceiros** (logo, categoria, benefício, como usar, cupom, todos/só assinantes, link, WhatsApp, endereço, cidade, validade, ordem, pausar) e **Encontros** (presencial/online, link da sala guardado só no servidor). Logos em `dados-clube/logos/` (fora do `public_html`)
  - Falta no painel: livro do mês/estante (hoje continuam em `js/dados-iniciais.js`, pelo Claude), assinantes (Fase 2), configurações
- **Modo lançamento (11/12/2026)**: check-in, ranking, votação, citações e painel de números mostram "Chega em janeiro de 2027" (`EM_BREVE` em `js/app.js`); Clube Online "em breve" com os valores; aba Membros virou "Faça parte" (só a ficha); botão de curadoria por PIN escondido. Parceiros e encontros do site vêm de `api/conteudo.php` (cupom de benefício exclusivo de assinante e link de sala online não saem). Cupons aparecem para quem fez a ficha no aparelho ou toca em "Já tenho ficha" (até o login do membro, em janeiro)
  - [x] **Área do membro (21/12/2026)**: login sem senha por **código de 6 números no e-mail** (vale 15 min, 5 tentativas, até 3 pedidos a cada 15 min; código digitado no próprio site para funcionar também no app do iPhone, que não divide cookies com o Safari). Sessão de 1 ano (cookie `clube_membro`, HttpOnly/Secure/SameSite=Lax). Quem faz a ficha já sai logado. Rota `#minha-estante`: livros do clube e livros próprios com status (Li / Estou lendo / Quero ler), nota de 1 a 5 e resenha, guardados no banco (tabelas `membro_acessos` e `leituras`, criadas sozinhas por `api/sessao-membro.php`). O membro vê a própria foto (`arquivo.php`). Na barra de baixo, "Faça parte" vira "Minha estante" para quem está logado; "Já tenho ficha" em Benefícios abre o login. Na página de teste (sem servidor) a estante fica no navegador
  - **Janeiro/2027**: check-ins, leituras, votos e citações no banco; ranking 2027 começando do zero; aí tirar as rotas de `EM_BREVE`
- [ ] **Link de afiliado da Amazon em cada livro** — botão "Comprar na Amazon" no detalhe do livro
  - Pode ser feito já (sem servidor). Precisa do **ID de associado** (ex.: `nome-20`)
  - Link por busca (título + autor) funciona para todos; link direto por ASIN é mais certeiro (pode ser preenchido aos poucos)
  - Exigência do Programa de Associados: aviso visível "Como associada da Amazon, recebo por compras qualificadas"
- [ ] **Aba da criadora** — apresentação de quem criou o clube + link para o Instagram **@canseideserblogger**
  - Pode ser feito já. Precisa de: foto, texto de apresentação e outros links (se houver)
- [ ] **WhatsApp**
  - [x] Botão "Entrar no grupo do WhatsApp" (09/12/2026): chamada final da Início, rodapé e boas-vindas logo após o cadastro. Link em `whatsapp.grupo` (`js/dados-iniciais.js`). Decisão: o convite fica **público** (visível para qualquer visitante)
  - [ ] "Falar no WhatsApp" (número para contato): falta o número
  - Automático (envio de mensagens pelo site): WhatsApp Business API (Meta, ou provedores como Twilio/Z-API) — pago, precisa de servidor e de modelos de mensagem aprovados
- [ ] **Newsletter e avisos por e-mail automáticos** (novo livro do mês, lembrete de encontro, aniversário)
  - Serviços: Brevo, MailerLite, Mailchimp ou Resend
  - Novo membro entra na lista automaticamente ao se cadastrar; lembretes agendados precisam do ambiente online
- [ ] **Incluir automaticamente no grupo quem se cadastra**
  - O WhatsApp não permite adicionar pessoas a grupos automaticamente por vias oficiais (e as não oficiais podem banir o número)
  - Alternativa: ao concluir o cadastro, mostrar o convite do grupo e enviá-lo também por e-mail/WhatsApp — a pessoa entra com um toque
  - Confirmado: o grupo é do WhatsApp; o convite aparece na boas-vindas após o cadastro

**Informações que faltam**
- [x] Livros de jul a dez/2026 (dados v5)
- [x] *Mesmo rio* é de Elisama Santos (dados v7)
- [x] *Única filha* é de Anna Snoekstra (corrigido na v8)
- [ ] Confirmar os autores preenchidos pelo Claude (Harpman, Sunyi Dean, Florence Knapp, Saint-Exupéry)
- [x] *O pequeno príncipe* (dez/2026) é o "lendo agora" — prateleira `atual` (dados v6)
- [ ] Quando virar o mês, mover o livro de dezembro para a prateleira de 2026 e pôr o de janeiro em `atual`
- [ ] Parceiros reais do clube de benefícios (nome, benefício, cupom, presenças mínimas) — hoje há 2 de exemplo
- [ ] Datas dos encontros (passados e próximos)

**Refinamentos** (anotar aqui o que surgir nos testes)
- [ ] Aprimorar estética, fontes e navegação com base nas referências:
  - https://literaturaclassica.com.br/catalogo — **fontes, cores e navegabilidade**
  - https://clubedolivropriolikarnal.com.br/lista-de-espera/ — **clareza dos dados e estética mais moderna** → mapa em `docs/referencias/prioli-karnal.md`
  - (Os sites não abrem no ambiente do Claude: rede bloqueada. Falta o mapa do Literatura Clássica.)

**Cadastro online (09/12/2026)** — site de teste: https://teste.canseivoulerumlivro.com
- Ficha envia para `api/cadastro.php` (PHP + MySQL da Hostinger, banco `u982995533_clube`), guarda a foto em `dados-clube/fotos/`, **fora** do `public_html` (cada publicação por arquivo substitui o `public_html` inteiro) e manda e-mail de boas-vindas (`api/email-boas-vindas.php`)
- Senhas do banco e remetente ficam em `api/config.local.php`, só no servidor (fora do Git); modelo em `api/config.exemplo.php`
- Foto opcional na ficha (reduzida a 320 px no navegador) aparece na carteirinha e nos avatares; e-mail passou a ser obrigatório
- Nova aba **Privacidade** (Política de Privacidade, LGPD), com link na ficha e no rodapé
- **Como publicar no site de teste** (o GitHub ainda não aparece conectado na Hostinger, então não há deploy automático): `git archive HEAD` → tirar `CLAUDE.md`, `PROJETO.md`, `README.md`, `docs/`, `ferramentas/` → acrescentar `api/config.local.php` → zip → `hosting_files_generate-upload-url` + upload TUS com curl → `hosting_websites_deploy-static-site-archive`. O deploy por arquivo **substitui tudo**, por isso o config vai dentro do zip. A rede do ambiente "Claudinho" libera `srv1079-files.hstgr.io` e o site de teste
- Ficha nº 001 no banco de teste é um teste automático do Claude (teste-claude@example.com) — pode apagar pelo phpMyAdmin
- E-mail **não chegou** no Gmail (09/12/2026): o DNS do domínio está com SPF `-all`, DMARC `reject` e MX nulo (padrão de domínio sem e-mail), então qualquer envio é recusado. Solução: a Amanda ativa o e-mail grátis do plano no hPanel para `canseivoulerumlivro.com` (cria MX, SPF e DKIM), eu crio a caixa remetente e preencho `smtp_usuario`/`smtp_senha` no `config.local.php`. O envio autenticado por SMTP já está pronto em `api/enviar-email.php`
- A página de teste do Claude (artifact) não fala com o servidor (`window.SEM_API`): lá o cadastro continua só no navegador
- **E-mail marketing: Hostinger Reach** (plano Reach 100, em teste até 09/12/2027: 100 contatos, 200 e-mails/mês). Perfil `621987b5-…`, domínio `canseivoulerumlivro.com` conectado como remetente (`contato@`), etiquetas `membro` e `assinante`, formulário "Cadastro no site"
  - DNS ajustado em 09/12/2026: SPF `include:_spf.reach.hostinger.com include:_spf.mail.hostinger.com ~all`, DKIM `reach-a/b._domainkey`, DMARC `p=none`
  - Ficha ganhou a caixa separada "Quero receber novidades" (LGPD); só quem marca vai para o Reach (`api/reach.php`, etiqueta `membro`)
  - Falta: **token de API do Reach** num arquivo `config-clube.php` uma pasta acima do `public_html` (a Amanda cria no Gerenciador de Arquivos; nunca no Git nem no zip); automações (boas-vindas, Clube Online) são montadas na tela do Reach
  - Caixa `contato@canseivoulerumlivro.com` criada em 09/12/2026 (Starter Business Email, teste grátis até 09/12/2027, 2 vagas). Criar a caixa refez o DNS de e-mail e apagou o include do Reach no SPF e os DKIM `reach-a/b` — recolocados no mesmo dia. **Se o DNS de e-mail for refeito de novo, conferir isso.**
  - Automação "Boas-vindas ao Clube de Leitura" (`3a935481-…`): gatilho "novo contato", envia o modelo "Boas-vindas ao clube" de `contato@`. Estava em **rascunho** em 09/12/2026 — a Amanda precisa publicar
  - Senha da contato@ e chave do Reach: a Amanda preenche em `api/configurar.php` (página no site). Ela só salva se a senha fizer login SMTP de verdade e a chave do Reach responder; grava `config-clube.php` fora do `public_html` (mesma pasta de `dados-clube`)
- Falta: área da curadoria para ver as inscrições do servidor (hoje: phpMyAdmin no hPanel); login dos membros; levar check-ins, votos etc. para o banco
- **Próximo passo pedido pela Amanda: área de assinantes com cobrança** (Clube Online)

**Site oficial no ar (20/12/2026)** — https://canseivoulerumlivro.com
- Site criado na hospedagem (mesma conta `u982995533`), banco próprio **`u982995533_oficial`** (separado do de teste). Config do servidor: `config.oficial.php` no scratchpad do Claude (senha do banco; se perder, redefinir a senha do banco no hPanel e refazer o arquivo a partir de `api/config.exemplo.php`)
- Publicar: mesmo procedimento do teste, trocando o domínio e usando `config.oficial.php` (script `empacotar-enviar.sh` no scratchpad). O site de teste continua em teste.canseivoulerumlivro.com com o banco `u982995533_clube`
- Prévia para compartilhar: `img/compartilhar.jpg` (1200×630) + tags og: no `index.html`; `robots.txt` esconde `api/` e `admin.html`
- `config-clube.php` (senha da contato@ + chave do Reach) copiado do site de teste para a pasta do site oficial, ao lado do `public_html` (20/12/2026), sem passar pela conversa. Falta (Amanda): entrar no painel https://canseivoulerumlivro.com/admin.html e cadastrar parceiros e o próximo encontro

**App no celular (20/12/2026)** — o site é instalável (PWA: `manifest.webmanifest` + `sw.js`)
- Convite "Tenha o clube no celular" no rodapé da tela (só no celular; some por 14 dias ao fechar) + "Instalar o app" no menu Mais e no rodapé. Android/Chrome: instala com um toque (`beforeinstallprompt`). iPhone: mostra o passo a passo do Safari (Compartilhar → Adicionar à Tela de Início). Já instalado: não aparece
- Próximos níveis: B) notificações no celular (lembrete de encontro) em janeiro, junto com o login; C) lojas (Play Store ~US$ 25 uma vez; App Store ~US$ 99/ano, pode recusar app que é só site, e assinatura vendida dentro do app do iPhone pode exigir o pagamento da Apple → manter a venda no site)
- Pagamento do Clube Online: comparar **Asaas** (recomendado: emite NFS-e sozinho, cobra Pix/boleto/cartão recorrente) e **Mercado Pago**; a Amanda decide e abre a conta PJ

**Clube Online com Mercado Pago (21/12/2026)** — pronto no código e publicado nos dois sites; abre sozinho quando o Access Token for salvo
- Decisão da Amanda: **Mercado Pago com conta de pessoa física (CPF)**, sem CNPJ por enquanto. Assinaturas do Instagram descartadas (sem integração com o site, ~30% de taxa Apple/Google, sem plano anual)
- Planos: mensal R$ 29,90 (cobra todo mês) e anual R$ 299 (cobra a cada 12 meses), os dois como assinatura recorrente no **cartão de crédito** do Mercado Pago (`POST /preapproval` sem plano, `external_reference` = `clube-<ficha>-<aleatório>`, `back_url` = `site/?assinatura=retorno`)
- Fluxo: membro entra (código no e-mail) → escolhe o plano → informa o e-mail do pagamento → página do Mercado Pago → volta para `#online`, o site confere e mostra "Você é assinante"
- `api/assinatura.php` (biblioteca), `api/pagamento.php` (webhook; nunca confia no aviso, sempre pergunta ao Mercado Pago), `api/rotina.php` (só linha de comando)
- Tabela `assinaturas` (status pending/authorized/paused/cancelled, `proximo_pagamento`, `ativo_ate`). Tem acesso quem está `authorized` ou cancelou mas ainda está no período pago (`ativo_ate`)
- E-mails: boas-vindas ao Clube Online (com o próximo encontro), lembrete na véspera com o link (rotina), e botão no painel "Enviar link aos assinantes"
- Cupons de parceiros "só assinantes" aparecem em Benefícios para assinantes ativos (vêm de `membro.php` → `online.cupons`)
- Painel: aba **Clube Online** (assinantes, valor mensal bruto, "Conferir no Mercado Pago")
- Tarefa agendada na Hostinger (só no site oficial): `7 * * * *` → `/usr/bin/php .../canseivoulerumlivro.com/public_html/api/rotina.php` (uid `MMTAOjFG1f`)
- Sem token (`mp_token` no `config-clube.php`), tudo continua "em breve". A chave entra pela página `api/configurar.php` (só aceita `APP_USR-`, testa em `/users/me`)
- Testado localmente com MariaDB + Mercado Pago simulado (`scratchpad/testes/mp-falso.js`, `online.js`, `admin-online.js`): assinar, confirmar, cupom, link da sala, cancelar, lembrete, webhook
- Falta (Amanda): criar a conta Mercado Pago (CPF), criar a aplicação em Mercado Pago Developers, configurar o Webhook (`https://canseivoulerumlivro.com/api/pagamento.php`, evento "Planos e assinaturas") e colar o Access Token de produção em https://canseivoulerumlivro.com/api/configurar.php. Depois: teste real com uma pessoa da equipe (não dá para pagar a si mesma), cancelando em seguida
- Lembrar: arrependimento em 7 dias (CDC) — reembolso manual no app do Mercado Pago; impostos da renda como pessoa física com a contadora

**Hostinger (09/12/2026)**
- Domínio **canseivoulerumlivro.com** registrado (até 09/12/2029) + plano **Premium Web Hosting** (até 09/12/2027); renovação automática desligada nos dois
- GitHub já conectado no hPanel; o site ainda **não foi criado** na hospedagem — a Amanda quer terminar os refinamentos antes
- Próximo passo: criar o site na hospedagem e publicar via Git (estático), escolhendo a branch

**Para subir ao ambiente online** — guia completo em `docs/guia-ambiente-online.md`
- Decisão (09/10/2026): pagamento pelo **Mercado Pago** (Assinaturas)
- Stack sugerida: Vercel (hospedagem) + Registro.br (domínio) + Supabase (banco de dados e login por link no e-mail) + Brevo (e-mails automáticos e newsletter)
- [ ] Banco de dados compartilhado (Firebase ou Supabase) — hoje os dados ficam só no navegador de cada pessoa; trocar apenas `js/armazenamento.js`
- [ ] Login dos membros (hoje cada pessoa escolhe o próprio nome numa lista)
- [ ] Hospedagem (GitHub Pages, Netlify ou Vercel) e, se quiser, domínio próprio
- [ ] Trocar a senha de curadoria padrão

**Ideias sugeridas, ainda não feitas**
- Controle de mensalidade · mapa dos locais dos encontros · lembrete de encontro por WhatsApp/e-mail

## Como atualizar a página de teste

```bash
python3 ferramentas/gerar-versao-teste.py
```

Isso gera `versao-teste.html` (um arquivo só, com tudo embutido), que é republicado no mesmo link de teste.
