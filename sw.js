/* Service worker: permite instalar o site como aplicativo e abrir sem internet. */
const CACHE = "clube-do-livro-v10";
const ARQUIVOS = [
  "./", "index.html", "css/style.css",
  "js/dados-iniciais.js", "js/armazenamento.js", "js/pagamento.js", "js/app.js",
  "manifest.webmanifest", "img/logo.png", "img/criadora.jpg", "img/favicon.png", "img/icone-192.png"
];

self.addEventListener("install", (e) => {
  e.waitUntil(caches.open(CACHE).then((c) => c.addAll(ARQUIVOS)).then(() => self.skipWaiting()));
});

self.addEventListener("activate", (e) => {
  e.waitUntil(
    caches.keys()
      .then((chaves) => Promise.all(chaves.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
      .then(() => self.clients.claim())
  );
});

// Rede primeiro (para sempre pegar a versão nova), cache como reserva offline.
self.addEventListener("fetch", (e) => {
  if (e.request.method !== "GET") return;
  // Servidor do clube (dados, fotos, painel) nunca vai para o cache do aparelho.
  const url = new URL(e.request.url);
  if (url.origin === location.origin && (url.pathname.includes("/api/") || url.pathname.endsWith("admin.html"))) return;
  e.respondWith(
    fetch(e.request)
      .then((resp) => {
        if (resp.ok && new URL(e.request.url).origin === location.origin) {
          const copia = resp.clone();
          caches.open(CACHE).then((c) => c.put(e.request, copia));
        }
        return resp;
      })
      .catch(() => caches.match(e.request))
  );
});
