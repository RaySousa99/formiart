/* =========================================================
   ANTES E DEPOIS — move a divisão conforme o controle.
   A seção só aparece quando o painel tem pelo menos um par
   (Fotos › Antes e depois). Com vários pares, botões trocam.
   ========================================================= */
(function () {
  var site = window.FormiSite = window.FormiSite || {};

  document.querySelectorAll('[data-comparador]').forEach(function (comp) {
    var controle = comp.querySelector('.comparador__controle');
    if (!controle) return;
    function atualizar() { comp.style.setProperty('--pos', controle.value + '%'); }
    controle.addEventListener('input', atualizar);
    atualizar();
  });

  function foto(caixa, src, alt) {
    var img = document.createElement('img');
    img.src = src; img.alt = alt; img.decoding = 'async'; img.loading = 'lazy';
    caixa.textContent = '';
    caixa.appendChild(img);
  }

  site.mostrarAntesDepois = function (pares) {
    var secao = document.getElementById('antes-depois');
    if (!secao || !pares.length) return;
    var comp = secao.querySelector('[data-comparador]');
    var lista = secao.querySelector('.ad__pares');

    function escolher(i) {
      var p = pares[i];
      foto(comp.querySelector('.comparador__antes'), p.antes, 'Antes: ' + p.titulo);
      foto(comp.querySelector('.comparador__depois'), p.depois, 'Depois: ' + p.titulo);
      var c = comp.querySelector('.comparador__controle');
      c.value = 50; c.dispatchEvent(new Event('input'));
      lista.querySelectorAll('button').forEach(function (b, j) { b.setAttribute('aria-pressed', String(i === j)); });
    }

    lista.textContent = '';
    if (pares.length > 1) {
      pares.forEach(function (p, i) {
        var b = document.createElement('button');
        b.type = 'button';
        b.className = 'ad__par';
        b.textContent = p.titulo || 'Obra ' + (i + 1);
        b.addEventListener('click', function () { escolher(i); });
        lista.appendChild(b);
      });
      lista.hidden = false;
    }
    escolher(0);
    secao.hidden = false;
    document.querySelectorAll('[data-so-com-ad]').forEach(function (a) { a.hidden = false; });
  };
})();
