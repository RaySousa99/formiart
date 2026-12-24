/* =========================================================
   GALERIA — monta as obras, filtra e abre em tela cheia.
   Os dados vêm de js/dados.js e, quando existir, do
   conteudo.json do painel. Aceita fotos e vídeos (.mp4).
   ========================================================= */
(function () {
  var site = window.FormiSite = window.FormiSite || {};
  var grade = document.getElementById('galeria-grade');
  if (!grade) return;

  var CATEGORIAS = ['rodape', 'ripado', 'vinilico', 'boiserie'];
  // Só aceita arquivos do próprio site (proteção extra caso o conteúdo seja adulterado)
  var FOTO_VALIDA = /^(uploads\/obras\/[a-f0-9]{32}\.webp|assets\/img\/[a-z0-9_\-]+\.(webp|jpe?g|png))$/i;
  var VIDEO_VALIDO = /^assets\/video\/[a-z0-9_\-]+\.mp4$/i;
  var calmo = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var filtroAtual = 'todos';
  var visiveis = [];

  // Vídeos só tocam quando aparecem na tela (economiza internet do celular)
  var observador = 'IntersectionObserver' in window ? new IntersectionObserver(function (entradas) {
    entradas.forEach(function (e) {
      if (e.isIntersecting) { var p = e.target.play(); if (p && p.catch) p.catch(function () {}); }
      else e.target.pause();
    });
  }, { threshold: 0.35 }) : null;

  function criarObra(obra, indice) {
    var fig = document.createElement('figure');
    fig.className = 'obra' + (obra.alta ? ' obra--alta' : '') + (obra.video ? ' obra--video' : '');

    if (obra.video && VIDEO_VALIDO.test(obra.video)) {
      var v = document.createElement('video');
      v.src = obra.video;
      if (obra.foto && FOTO_VALIDA.test(obra.foto)) v.poster = obra.foto;
      v.muted = true; v.loop = true; v.playsInline = true;
      v.setAttribute('playsinline', ''); v.setAttribute('muted', '');
      v.preload = 'metadata';
      v.setAttribute('aria-label', obra.titulo);
      fig.appendChild(v);
      if (observador && !calmo) observador.observe(v);
      var selo = document.createElement('span');
      selo.className = 'obra__selo';
      selo.textContent = 'Vídeo';
      fig.appendChild(selo);
    } else if (obra.foto && FOTO_VALIDA.test(obra.foto)) {
      var img = document.createElement('img');
      img.src = obra.foto;
      img.alt = obra.titulo;
      img.loading = 'lazy';
      img.decoding = 'async';
      fig.appendChild(img);
    } else {
      var vazio = document.createElement('div');
      vazio.className = 'foto-placeholder';
      vazio.textContent = 'Foto: ' + obra.titulo;
      fig.appendChild(vazio);
    }

    // textContent (nunca innerHTML): textos nunca viram código
    var legenda = document.createElement('figcaption');
    var titulo = document.createElement('strong');
    titulo.textContent = obra.titulo;
    var rotulo = document.createElement('span');
    rotulo.textContent = obra.rotulo;
    legenda.appendChild(titulo);
    legenda.appendChild(rotulo);
    fig.appendChild(legenda);

    // Abre em tela cheia
    if (obra.foto || obra.video) {
      fig.tabIndex = 0;
      fig.setAttribute('role', 'button');
      fig.setAttribute('aria-label', 'Ampliar: ' + obra.titulo);
      fig.addEventListener('click', function () { abrir(indice); });
      fig.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); abrir(indice); } });
    }
    return fig;
  }

  function obras() {
    var lista = (window.FORMI_DADOS && window.FORMI_DADOS.obras) || [];
    return lista.filter(function (o) { return o && CATEGORIAS.indexOf(o.categoria) !== -1; });
  }

  function mostrar(categoria) {
    filtroAtual = categoria;
    grade.textContent = '';
    visiveis = obras().filter(function (o) { return categoria === 'todos' || o.categoria === categoria; });
    visiveis.forEach(function (o, i) {
      var el = criarObra(o, i);
      el.style.animationDelay = (i * 60) + 'ms';
      grade.appendChild(el);
    });
  }

  // ---------- Visor em tela cheia ----------
  var visor, palco, legenda, atual = 0;
  function botao(classe, rotulo, texto) {
    var b = document.createElement('button');
    b.type = 'button'; b.className = classe; b.setAttribute('aria-label', rotulo); b.textContent = texto;
    return b;
  }
  function montarVisor() {
    visor = document.createElement('dialog');
    visor.className = 'visor';
    visor.setAttribute('aria-label', 'Obra ampliada');
    var fechar = botao('visor__fechar', 'Fechar', '×');
    var ant = botao('visor__seta visor__seta--ant', 'Anterior', '‹');
    var prox = botao('visor__seta visor__seta--prox', 'Próxima', '›');
    palco = document.createElement('div'); palco.className = 'visor__palco';
    legenda = document.createElement('p'); legenda.className = 'visor__legenda';
    [fechar, ant, palco, prox, legenda].forEach(function (el) { visor.appendChild(el); });
    document.body.appendChild(visor);
    fechar.addEventListener('click', function () { visor.close(); });
    ant.addEventListener('click', function () { ir(-1); });
    prox.addEventListener('click', function () { ir(1); });
    visor.addEventListener('click', function (e) { if (e.target === visor) visor.close(); });
    visor.addEventListener('close', function () { palco.textContent = ''; });
    visor.addEventListener('keydown', function (e) {
      if (e.key === 'ArrowLeft') ir(-1);
      if (e.key === 'ArrowRight') ir(1);
    });
    var x0 = null;
    palco.addEventListener('touchstart', function (e) { x0 = e.touches[0].clientX; }, { passive: true });
    palco.addEventListener('touchend', function (e) {
      if (x0 === null) return;
      var dx = e.changedTouches[0].clientX - x0;
      if (Math.abs(dx) > 50) ir(dx < 0 ? 1 : -1);
      x0 = null;
    });
  }
  function exibir() {
    var o = visiveis[atual];
    palco.textContent = '';
    if (o.video && VIDEO_VALIDO.test(o.video)) {
      var v = document.createElement('video');
      v.src = o.video; v.controls = true; v.autoplay = true; v.muted = true; v.loop = true; v.playsInline = true;
      if (o.foto && FOTO_VALIDA.test(o.foto)) v.poster = o.foto;
      palco.appendChild(v);
    } else {
      var img = document.createElement('img');
      img.src = o.foto; img.alt = o.titulo;
      palco.appendChild(img);
    }
    legenda.textContent = o.titulo + '  ·  ' + (atual + 1) + ' de ' + visiveis.length;
  }
  function ir(passo) { atual = (atual + passo + visiveis.length) % visiveis.length; exibir(); }
  function abrir(i) {
    if (!window.HTMLDialogElement) return;
    if (!visor) montarVisor();
    atual = i;
    exibir();
    visor.showModal();
  }

  document.querySelectorAll('.filtro').forEach(function (b) {
    b.addEventListener('click', function () {
      document.querySelectorAll('.filtro').forEach(function (x) { x.setAttribute('aria-pressed', 'false'); });
      b.setAttribute('aria-pressed', 'true');
      mostrar(b.getAttribute('data-filtro'));
    });
  });

  site.renderGaleria = function () { mostrar(filtroAtual); };
  mostrar('todos');
})();
