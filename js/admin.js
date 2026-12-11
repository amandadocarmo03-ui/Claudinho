/* =========================================================
   Painel da administradora — conversa com api/admin.php
   ========================================================= */
(function () {
  const $ = (s, el = document) => el.querySelector(s);
  const $$ = (s, el = document) => Array.from(el.querySelectorAll(s));
  const conteudo = $("#conteudo");
  const modal = $("#modal");
  const MESES = ["jan", "fev", "mar", "abr", "mai", "jun", "jul", "ago", "set", "out", "nov", "dez"];
  const CATEGORIAS = ["Livraria", "Café", "Papelaria", "Restaurante", "Beleza", "Bem-estar", "Moda", "Cursos", "Serviços", "Outro"];
  const COMO_USAR = ["Cupom", "Mostrar a carteirinha", "Link especial", "Outro"];
  let abaAtual = "inscritos";
  let cache = {};

  function esc(t) {
    return String(t ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]));
  }
  function avisar(msg) {
    const el = $("#aviso");
    el.textContent = msg;
    el.classList.add("visivel");
    clearTimeout(avisar._t);
    avisar._t = setTimeout(() => el.classList.remove("visivel"), 3000);
  }
  function abrirModal(html) {
    $("#modal-corpo").innerHTML = `<button class="modal__fechar" type="button" data-fechar aria-label="Fechar">×</button>${html}`;
    if (!modal.open) modal.showModal();
  }
  function fecharModal() { if (modal.open) modal.close(); }
  modal.addEventListener("click", (e) => { if (e.target === modal || e.target.closest("[data-fechar]")) fecharModal(); });
  function confirmar(msg, acao) {
    abrirModal(`<h3>Tem certeza?</h3><p>${esc(msg)}</p>
      <div class="ficha__acoes"><button class="botao botao--perigo" type="button" id="sim">Sim, continuar</button>
      <button class="botao botao--secundario" type="button" data-fechar>Cancelar</button></div>`);
    $("#sim").addEventListener("click", () => { fecharModal(); acao(); });
  }
  function dataBR(iso) {
    if (!iso) return "";
    const [a, m, d] = iso.slice(0, 10).split("-");
    return `${d}/${m}/${a}`;
  }
  function iniciais(nome) {
    return String(nome || "?").split(/\s+/).filter(Boolean).slice(0, 2).map((p) => p[0]).join("").toUpperCase();
  }
  function lerImagem(arquivo) {
    return new Promise((ok, falha) => {
      if (!arquivo) return ok("");
      if (!/^image\/(jpeg|png|webp)$/.test(arquivo.type)) return falha(new Error("Use uma imagem JPG, PNG ou WEBP."));
      if (arquivo.size > 1500000) return falha(new Error("A imagem passa de 1,5 MB. Use uma menor."));
      const r = new FileReader();
      r.onload = () => ok(r.result);
      r.onerror = () => falha(new Error("Não consegui ler a imagem."));
      r.readAsDataURL(arquivo);
    });
  }

  async function api(acao, dados = {}) {
    const resp = await fetch("api/admin.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      credentials: "same-origin",
      body: JSON.stringify({ acao, ...dados })
    });
    const r = await resp.json().catch(() => ({ ok: false, erro: "O servidor não respondeu direito." }));
    if (resp.status === 401 && acao !== "entrar") { telaEntrar(acao === "eu" ? "" : r.erro); throw new Error("sessao"); }
    if (!resp.ok || !r.ok) throw new Error(r.erro || "Algo deu errado.");
    return r;
  }

  /* ---------- Entrar ---------- */
  function telaEntrar(msg) {
    $("#abas").hidden = true;
    $("#quem").innerHTML = "";
    conteudo.innerHTML = `
      <div class="admin-entrar">
        <h2>Entrar no painel</h2>
        <p>Digite o seu e-mail de administradora. Você recebe um link de acesso, sem senha.</p>
        ${msg ? `<p class="aviso-texto">${esc(msg)}</p>` : ""}
        <form class="admin-form" id="form-entrar">
          <label>E-mail <input name="email" type="email" required autocomplete="email"></label>
          <p style="margin-top:16px"><button class="botao" type="submit">Mandar link de acesso</button></p>
        </form>
      </div>`;
    $("#form-entrar").addEventListener("submit", async (e) => {
      e.preventDefault();
      const botao = e.target.querySelector("button");
      botao.disabled = true;
      try {
        await api("pedir_link", { email: e.target.email.value.trim() });
        conteudo.innerHTML = `<div class="admin-entrar"><h2>Confira seu e-mail</h2>
          <p>Se este e-mail tiver acesso ao painel, chega em instantes uma mensagem com o link para entrar. Ele vale por 20 minutos.</p>
          <p><small>Não chegou? Olhe o spam ou <a href="admin.html">tente de novo</a>.</small></p></div>`;
      } catch (erro) { botao.disabled = false; avisar(erro.message); }
    });
  }

  async function iniciar() {
    const m = location.hash.match(/entrar=([a-f0-9]{64})/);
    if (m) {
      history.replaceState(null, "", location.pathname);
      try { await api("entrar", { codigo: m[1] }); } catch (erro) { return telaEntrar(erro.message); }
    }
    try {
      const r = await api("eu");
      $("#quem").innerHTML = `<span>${esc(r.email)}</span><button type="button" id="sair">Sair</button>`;
      $("#sair").addEventListener("click", async () => { await api("sair").catch(() => {}); telaEntrar("Você saiu do painel."); });
      $("#abas").hidden = false;
      mostrar(abaAtual);
    } catch (e) { /* telaEntrar já foi mostrada */ }
  }

  $$("#abas [data-aba]").forEach((b) => b.addEventListener("click", () => mostrar(b.dataset.aba)));
  function mostrar(aba) {
    abaAtual = aba;
    $$("#abas [data-aba]").forEach((b) => b.classList.toggle("ativa", b.dataset.aba === aba));
    ({ inscritos: telaInscritos, parceiros: telaParceiros, encontros: telaEncontros })[aba]();
  }

  /* ---------- Inscritos ---------- */
  async function telaInscritos() {
    conteudo.innerHTML = `<p class="vazio">Carregando inscritos…</p>`;
    let lista;
    try { lista = (await api("inscritos")).inscritos; } catch (e) { if (e.message !== "sessao") conteudo.innerHTML = `<p class="vazio">${esc(e.message)}</p>`; return; }
    cache.inscritos = lista;
    const novidades = lista.filter((m) => m.aceita_novidades).length;
    const mesAtual = new Date().toISOString().slice(0, 7);
    const doMes = lista.filter((m) => (m.criado_em || "").startsWith(mesAtual)).length;
    conteudo.innerHTML = `
      <div class="admin-barra">
        <h2>Inscritos</h2>
        <input type="search" id="busca" placeholder="Buscar por nome, e-mail ou cidade">
        <a class="botao botao--secundario botao--pequeno" href="api/admin.php?acao=inscritos_csv">Baixar planilha</a>
      </div>
      <div class="admin-resumo">
        <div><strong>${lista.length}</strong><span>fichas</span></div>
        <div><strong>${doMes}</strong><span>neste mês</span></div>
        <div><strong>${novidades}</strong><span>aceitam novidades</span></div>
      </div>
      <div class="admin-lista" id="lista">
        ${lista.map((m) => `
          <article class="admin-item" data-busca="${esc([m.nome, m.apelido, m.email, m.cidade].join(" ").toLowerCase())}">
            <span class="admin-item__img">${m.foto ? `<img src="${esc(m.foto)}" alt="">` : esc(iniciais(m.nome))}</span>
            <div>
              <h3>Nº ${String(m.numero).padStart(3, "0")} · ${esc(m.nome)}</h3>
              <p>${esc(m.email)}${m.telefone ? " · " + esc(m.telefone) : ""}${m.cidade ? " · " + esc(m.cidade) : ""}</p>
              <p>${m.aceita_novidades ? `<span class="etiqueta etiqueta--ok">novidades</span>` : ""}inscrição em ${dataBR(m.criado_em)}</p>
            </div>
            <div class="admin-item__acoes"><button class="botao botao--pequeno botao--secundario" data-ver="${m.numero}">Ver ficha</button></div>
          </article>`).join("") || `<p class="vazio">Nenhuma ficha ainda.</p>`}
      </div>`;
    $("#busca").addEventListener("input", (e) => {
      const q = e.target.value.toLowerCase();
      $$("#lista [data-busca]").forEach((el) => { el.style.display = el.dataset.busca.includes(q) ? "" : "none"; });
    });
    $$("[data-ver]").forEach((b) => b.addEventListener("click", () => verInscrito(Number(b.dataset.ver))));
  }

  function verInscrito(numero) {
    const m = cache.inscritos.find((x) => x.numero === numero);
    const linha = (rot, v) => (v ? `<dt>${rot}</dt><dd>${esc(v)}</dd>` : "");
    abrirModal(`
      <div class="admin-detalhe">
        ${m.foto ? `<img src="${esc(m.foto)}" alt="Foto de ${esc(m.nome)}">` : ""}
        <h3>Nº ${String(m.numero).padStart(3, "0")} · ${esc(m.nome)}</h3>
        <dl>
          ${linha("Apelido", m.apelido)}${linha("E-mail", m.email)}${linha("WhatsApp", m.telefone)}
          ${linha("Nascimento", dataBR(m.nascimento))}${linha("Cidade", m.cidade)}${linha("Rede", m.rede)}
          ${linha("No clube desde", m.desde ? m.desde.split("-").reverse().join("/") : "")}
          ${linha("Gêneros", m.generos)}${linha("Livro favorito", m.livro_favorito)}
          <dt>Novidades</dt><dd>${m.aceita_novidades ? "aceita receber" : "não aceitou"}</dd>
          ${linha("Inscrição", dataBR(m.criado_em))}
        </dl>
        <p style="margin-top:20px"><button class="botao botao--perigo botao--pequeno" id="excluir">Excluir ficha</button></p>
        <p><small>Use para pedidos de exclusão de dados (LGPD). A foto também é apagada.</small></p>
      </div>`);
    $("#excluir").addEventListener("click", () => confirmar(`Excluir a ficha de ${m.nome}? Não dá para desfazer.`, async () => {
      try { await api("inscrito_excluir", { numero }); avisar("Ficha excluída"); telaInscritos(); } catch (e) { avisar(e.message); }
    }));
  }

  /* ---------- Parceiros ---------- */
  async function telaParceiros() {
    conteudo.innerHTML = `<p class="vazio">Carregando parceiros…</p>`;
    let lista;
    try { lista = (await api("parceiros")).parceiros; } catch (e) { if (e.message !== "sessao") conteudo.innerHTML = `<p class="vazio">${esc(e.message)}</p>`; return; }
    cache.parceiros = lista;
    const hoje = new Date().toISOString().slice(0, 10);
    conteudo.innerHTML = `
      <div class="admin-barra">
        <h2>Parceiros</h2>
        <button class="botao botao--pequeno" id="novo">+ Novo parceiro</button>
      </div>
      <p class="aviso-texto">O que você salvar aqui aparece na hora na aba Benefícios do site. Parceiros pausados ou vencidos somem do site, mas continuam guardados aqui.</p>
      <div class="admin-lista" style="margin-top:18px">
        ${lista.map((p) => {
          const vencido = p.validade && p.validade < hoje;
          return `<article class="admin-item ${!p.ativo || vencido ? "admin-item--inativo" : ""}">
            <span class="admin-item__img admin-item__img--logo">${p.logo_url ? `<img src="${esc(p.logo_url)}" alt="">` : esc(iniciais(p.nome))}</span>
            <div>
              <h3>${esc(p.nome)}</h3>
              <p>${esc(p.beneficio)}</p>
              <p>${p.para_quem === "assinantes" ? `<span class="etiqueta etiqueta--assinante">só assinantes</span>` : `<span class="etiqueta">todos os membros</span>`}
                ${!p.ativo ? `<span class="etiqueta etiqueta--off">pausado</span>` : ""}${vencido ? `<span class="etiqueta etiqueta--off">vencido</span>` : ""}
                ${p.categoria ? esc(p.categoria) : ""}${p.validade ? ` · até ${dataBR(p.validade)}` : ""}</p>
            </div>
            <div class="admin-item__acoes">
              <button class="botao botao--pequeno botao--secundario" data-editar="${p.id}">Editar</button>
              <button class="botao botao--pequeno botao--secundario" data-alternar="${p.id}">${p.ativo ? "Pausar" : "Reativar"}</button>
              <button class="botao botao--pequeno botao--perigo" data-excluir="${p.id}">Excluir</button>
            </div>
          </article>`;
        }).join("") || `<p class="vazio">Nenhum parceiro ainda. Clique em “+ Novo parceiro”.</p>`}
      </div>`;
    $("#novo").addEventListener("click", () => formParceiro(null));
    $$("[data-editar]").forEach((b) => b.addEventListener("click", () => formParceiro(lista.find((p) => p.id === Number(b.dataset.editar)))));
    $$("[data-alternar]").forEach((b) => b.addEventListener("click", async () => {
      const p = lista.find((x) => x.id === Number(b.dataset.alternar));
      try { await api("parceiro_salvar", { ...p, ativo: !p.ativo }); avisar(p.ativo ? "Parceiro pausado" : "Parceiro reativado"); telaParceiros(); } catch (e) { avisar(e.message); }
    }));
    $$("[data-excluir]").forEach((b) => b.addEventListener("click", () => {
      const p = lista.find((x) => x.id === Number(b.dataset.excluir));
      confirmar(`Excluir ${p.nome}? Se for só uma pausa, use “Pausar”.`, async () => {
        try { await api("parceiro_excluir", { id: p.id }); avisar("Parceiro excluído"); telaParceiros(); } catch (e) { avisar(e.message); }
      });
    }));
  }

  function opcoes(lista, atual) {
    const itens = atual && !lista.includes(atual) ? [...lista, atual] : lista;
    return `<option value="">—</option>` + itens.map((v) => `<option ${v === atual ? "selected" : ""}>${esc(v)}</option>`).join("");
  }

  function formParceiro(p) {
    p = p || { ativo: true, para_quem: "todos", ordem: 0 };
    abrirModal(`
      <h3>${p.id ? "Editar parceiro" : "Novo parceiro"}</h3>
      <form class="admin-form" id="form-parceiro">
        <div class="admin-form__logo">
          <span class="admin-item__img admin-item__img--logo" id="previa-logo">${p.logo_url ? `<img src="${esc(p.logo_url)}" alt="">` : "logo"}</span>
          <label>Logo <small>(JPG, PNG ou WEBP, até 1,5 MB)</small><input name="logo" type="file" accept="image/jpeg,image/png,image/webp"></label>
        </div>
        ${p.logo_url ? `<label class="linha-caixa" style="margin-bottom:12px"><input type="checkbox" name="remover_logo"> Remover a logo</label>` : ""}
        <div class="campos">
          <label>Nome da empresa * <input name="nome" required value="${esc(p.nome)}"></label>
          <label>Categoria <select name="categoria">${opcoes(CATEGORIAS, p.categoria)}</select></label>
        </div>
        <div class="campos">
          <label>Benefício (o que o membro ganha) * <input name="beneficio" required value="${esc(p.beneficio)}" placeholder="15% de desconto em livros"></label>
        </div>
        <div class="campos">
          <label>Como usar <select name="como_usar">${opcoes(COMO_USAR, p.como_usar)}</select></label>
          <label>Código do cupom <input name="codigo" value="${esc(p.codigo)}" placeholder="CANSEI15"></label>
          <label>Para quem
            <select name="para_quem">
              <option value="todos" ${p.para_quem !== "assinantes" ? "selected" : ""}>Todos os membros</option>
              <option value="assinantes" ${p.para_quem === "assinantes" ? "selected" : ""}>Só assinantes (Clube Online)</option>
            </select></label>
        </div>
        <div class="campos">
          <label>Instagram ou site <input name="link" value="${esc(p.link)}" placeholder="@empresa ou https://"></label>
          <label>WhatsApp da empresa <input name="whatsapp" value="${esc(p.whatsapp)}"></label>
        </div>
        <div class="campos">
          <label>Endereço (ou “Online”) <input name="endereco" value="${esc(p.endereco)}"></label>
          <label>Cidade <input name="cidade" value="${esc(p.cidade)}"></label>
          <label>Válido até <small>(vazio = sem prazo)</small><input name="validade" type="date" value="${esc(p.validade)}"></label>
        </div>
        <div class="campos">
          <label>Observações internas <small>(não aparecem no site)</small><input name="observacoes" value="${esc(p.observacoes)}"></label>
          <label>Ordem no site <small>(menor aparece antes)</small><input name="ordem" type="number" value="${Number(p.ordem) || 0}"></label>
        </div>
        <label class="linha-caixa"><input type="checkbox" name="ativo" ${p.ativo ? "checked" : ""}> Mostrar no site</label>
        <p style="margin-top:18px"><button class="botao" type="submit">Salvar parceiro</button></p>
      </form>`);
    const form = $("#form-parceiro");
    let logoDados = "";
    form.logo.addEventListener("change", async () => {
      try {
        logoDados = await lerImagem(form.logo.files[0]);
        $("#previa-logo").innerHTML = logoDados ? `<img src="${logoDados}" alt="">` : "logo";
      } catch (e) { avisar(e.message); form.logo.value = ""; logoDados = ""; }
    });
    form.addEventListener("submit", async (e) => {
      e.preventDefault();
      const f = Object.fromEntries(new FormData(form));
      delete f.logo;
      const dados = { ...f, id: p.id || 0, ativo: form.ativo.checked, remover_logo: !!(form.remover_logo && form.remover_logo.checked), logo_dados: logoDados };
      const botao = form.querySelector("[type=submit]");
      botao.disabled = true; botao.textContent = "Salvando…";
      try { await api("parceiro_salvar", dados); fecharModal(); avisar("Parceiro salvo"); telaParceiros(); }
      catch (erro) { botao.disabled = false; botao.textContent = "Salvar parceiro"; avisar(erro.message); }
    });
  }

  /* ---------- Encontros ---------- */
  async function telaEncontros() {
    conteudo.innerHTML = `<p class="vazio">Carregando encontros…</p>`;
    let lista;
    try { lista = (await api("encontros")).encontros; } catch (e) { if (e.message !== "sessao") conteudo.innerHTML = `<p class="vazio">${esc(e.message)}</p>`; return; }
    const hoje = new Date().toISOString().slice(0, 10);
    const item = (x) => {
      const [a, m, d] = x.data.split("-");
      return `<article class="admin-item ${x.data < hoje ? "admin-item--inativo" : ""}">
        <span class="admin-item__img" style="flex-direction:column;line-height:1.1"><b>${Number(d)}</b><small>${MESES[Number(m) - 1]} ${a.slice(2)}</small></span>
        <div>
          <h3>${esc(x.livro || x.titulo || "Encontro do clube")}</h3>
          <p>${x.tipo === "online" ? `<span class="etiqueta etiqueta--assinante">online</span>` : `<span class="etiqueta">presencial</span>`}
            ${x.hora ? esc(x.hora) + " · " : ""}${esc(x.local || (x.tipo === "online" ? "Zoom" : "local a definir"))}</p>
          ${x.tipo === "online" ? `<p>${x.link ? "Link da sala cadastrado" : "⚠️ Falta o link da sala"}</p>` : ""}
        </div>
        <div class="admin-item__acoes">
          <button class="botao botao--pequeno botao--secundario" data-editar="${x.id}">Editar</button>
          <button class="botao botao--pequeno botao--perigo" data-excluir="${x.id}">Excluir</button>
        </div>
      </article>`;
    };
    const proximos = lista.filter((x) => x.data >= hoje).reverse();
    const passados = lista.filter((x) => x.data < hoje);
    conteudo.innerHTML = `
      <div class="admin-barra"><h2>Encontros</h2><button class="botao botao--pequeno" id="novo">+ Novo encontro</button></div>
      <p class="aviso-texto">Encontros presenciais aparecem na aba Encontros do site. Os online ficam guardados para o Clube Online (o link da sala nunca aparece no site aberto).</p>
      <h3 class="titulo-bloco">Próximos</h3>
      <div class="admin-lista">${proximos.map(item).join("") || `<p class="vazio">Nenhum encontro marcado.</p>`}</div>
      <h3 class="titulo-bloco">Já aconteceram</h3>
      <div class="admin-lista">${passados.map(item).join("") || `<p class="vazio">Nada por aqui ainda.</p>`}</div>`;
    $("#novo").addEventListener("click", () => formEncontro(null));
    $$("[data-editar]").forEach((b) => b.addEventListener("click", () => formEncontro(lista.find((x) => x.id === Number(b.dataset.editar)))));
    $$("[data-excluir]").forEach((b) => b.addEventListener("click", () => confirmar("Excluir este encontro?", async () => {
      try { await api("encontro_excluir", { id: Number(b.dataset.excluir) }); avisar("Encontro excluído"); telaEncontros(); } catch (e) { avisar(e.message); }
    })));
  }

  function formEncontro(x) {
    x = x || { tipo: "presencial" };
    abrirModal(`
      <h3>${x.id ? "Editar encontro" : "Novo encontro"}</h3>
      <form class="admin-form" id="form-encontro">
        <div class="campos">
          <label>Data * <input name="data" type="date" required value="${esc(x.data)}"></label>
          <label>Horário <input name="hora" type="time" value="${esc(x.hora)}"></label>
          <label>Tipo
            <select name="tipo"><option value="presencial" ${x.tipo !== "online" ? "selected" : ""}>Presencial (gratuito)</option>
            <option value="online" ${x.tipo === "online" ? "selected" : ""}>Online (assinantes)</option></select></label>
        </div>
        <div class="campos">
          <label>Livro do encontro <input name="livro" value="${esc(x.livro)}" placeholder="O pequeno príncipe"></label>
          <label>Título (se não for sobre um livro) <input name="titulo" value="${esc(x.titulo)}"></label>
        </div>
        <div class="campos">
          <label>Local <input name="local" value="${esc(x.local)}" placeholder="Café, livraria… ou Zoom"></label>
          <label>Link da sala (online) <input name="link" type="url" value="${esc(x.link)}" placeholder="https://zoom.us/…"></label>
        </div>
        <label>Observações <small>(aparecem no site)</small><textarea name="observacoes" rows="2">${esc(x.observacoes)}</textarea></label>
        <p style="margin-top:18px"><button class="botao" type="submit">Salvar encontro</button></p>
      </form>`);
    $("#form-encontro").addEventListener("submit", async (e) => {
      e.preventDefault();
      const f = Object.fromEntries(new FormData(e.target));
      try { await api("encontro_salvar", { ...f, id: x.id || 0 }); fecharModal(); avisar("Encontro salvo"); telaEncontros(); }
      catch (erro) { avisar(erro.message); }
    });
  }

  iniciar();
})();
