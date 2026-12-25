/* =========================================================
   CONTEÚDO DO PAINEL — lê o conteudo.json publicado pelo painel
   e atualiza textos, contatos, obras, perguntas e o antes e
   depois. Se o arquivo não existir (ex.: GitHub Pages), o site
   continua com os dados de js/dados.js.
   Tudo é conferido antes de usar e entra só como texto.
   ========================================================= */
(function () {
  var site = window.FormiSite = window.FormiSite || {};
  var FOTO = /^uploads\/obras\/[a-f0-9]{32}\.webp$/;
  var CATEGORIAS = ['rodape', 'ripado', 'vinilico', 'boiserie'];

  function txt(v, max) { return typeof v === 'string' ? v.slice(0, max) : ''; }

  function aplicar(c) {
    if (!c || c.versao !== 1) return;
    var t = c.textos || {};

    // Textos da página
    document.querySelectorAll('[data-texto]').forEach(function (el) {
      var v = txt(t[el.getAttribute('data-texto')], 300);
      if (v) el.textContent = v;
    });

    // Contatos
    var cfg = window.FORMI_CONFIG = window.FORMI_CONFIG || {};
    var zap = txt(t.whatsapp, 15).replace(/\D/g, '');
    if (/^55\d{10,11}$/.test(zap)) cfg.whatsapp = zap;
    if (txt(t.whatsapp_exibicao, 30)) cfg.whatsappExibicao = txt(t.whatsapp_exibicao, 30);
    if (txt(t.mensagem_padrao, 200)) cfg.mensagemPadrao = txt(t.mensagem_padrao, 200);
    if (/^[A-Za-z0-9._]{1,30}$/.test(txt(t.instagram, 30))) cfg.instagram = t.instagram;
    if (site.aplicarContatos) site.aplicarContatos();

    var dados = window.FORMI_DADOS = window.FORMI_DADOS || {};

    // Obras (só troca os exemplos quando o painel já tem obras)
    if (Array.isArray(c.obras) && c.obras.length) {
      dados.obras = c.obras.slice(0, 200).filter(function (o) {
        return o && CATEGORIAS.indexOf(o.categoria) !== -1 && (o.foto === '' || FOTO.test(o.foto));
      }).map(function (o) {
        return { titulo: txt(o.titulo, 120), categoria: o.categoria, rotulo: txt(o.rotulo, 40), foto: o.foto, alta: !!o.alta };
      }).concat((dados.obras || []).filter(function (o) { return o && o.video; }));
      if (site.renderGaleria) site.renderGaleria();
    }

    // Perguntas
    if (Array.isArray(c.perguntas) && c.perguntas.length) {
      dados.perguntas = c.perguntas.slice(0, 40).map(function (p) {
        return { pergunta: txt(p && p.pergunta, 200), resposta: txt(p && p.resposta, 1500) };
      }).filter(function (p) { return p.pergunta && p.resposta; });
      if (site.renderFaq) site.renderFaq();
    }

    // Fotos escolhidas no painel para cada lugar da página (Fotos › Lugares do site)
    var lugares = c.lugares && typeof c.lugares === 'object' ? c.lugares : {};
    document.querySelectorAll('[data-lugar]').forEach(function (caixa) {
      var l = lugares[caixa.getAttribute('data-lugar')];
      if (!l || !FOTO.test(l.foto || '')) return;
      var img = document.createElement('img');
      img.src = l.foto;
      img.alt = txt(l.titulo, 120);
      img.decoding = 'async';
      img.loading = caixa.getAttribute('data-lugar') === 'topo' ? 'eager' : 'lazy';
      if (caixa.classList.contains('bloco')) {
        var antiga = caixa.querySelector('.bloco__fundo');
        if (antiga) antiga.remove();
        img.className = 'bloco__fundo';
        img.alt = '';
        caixa.classList.add('bloco--com-foto');
        caixa.insertBefore(img, caixa.firstChild);
      } else {
        caixa.textContent = '';
        caixa.appendChild(img);
      }
    });

    // Antes e depois: um ou vários pares (Fotos › Antes e depois no painel)
    var pares = Array.isArray(c.comparacoes) ? c.comparacoes : (c.comparacao ? [c.comparacao] : []);
    pares = pares.slice(0, 12).filter(function (p) { return p && FOTO.test(p.antes || '') && FOTO.test(p.depois || ''); });
    if (pares.length && site.mostrarAntesDepois) site.mostrarAntesDepois(pares.map(function (p) {
      return { titulo: txt(p.titulo, 120), antes: p.antes, depois: p.depois };
    }));
  }

  if (!window.fetch || location.protocol === 'file:') return;
  fetch('/conteudo.json', { cache: 'no-cache', credentials: 'omit' })
    .then(function (r) { return r.ok ? r.json() : null; })
    .then(aplicar)
    .catch(function () {});
})();
