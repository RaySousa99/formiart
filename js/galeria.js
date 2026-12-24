/* =========================================================
   GALERIA — monta as obras e filtra. Os dados vêm de
   js/dados.js e, quando existir, do conteudo.json do painel.
   ========================================================= */
(function () {
  var site = window.FormiSite = window.FormiSite || {};
  var grade = document.getElementById('galeria-grade');
  if (!grade) return;

  var CATEGORIAS = ['rodape', 'ripado', 'vinilico', 'boiserie'];
  // Só aceita fotos do próprio site (proteção extra caso o conteúdo seja adulterado)
  var FOTO_VALIDA = /^(uploads\/obras\/[a-f0-9]{32}\.webp|assets\/img\/[a-z0-9_\-]+\.(webp|jpe?g|png))$/i;
  var filtroAtual = 'todos';

  function criarObra(obra) {
    var fig = document.createElement('figure');
    fig.className = 'obra' + (obra.alta ? ' obra--alta' : '');

    if (obra.foto && FOTO_VALIDA.test(obra.foto)) {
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
    return fig;
  }

  function obras() {
    var lista = (window.FORMI_DADOS && window.FORMI_DADOS.obras) || [];
    return lista.filter(function (o) { return o && CATEGORIAS.indexOf(o.categoria) !== -1; });
  }

  function mostrar(categoria) {
    filtroAtual = categoria;
    grade.textContent = '';
    obras()
      .filter(function (o) { return categoria === 'todos' || o.categoria === categoria; })
      .forEach(function (o, i) {
        var el = criarObra(o);
        el.style.animationDelay = (i * 60) + 'ms';
        grade.appendChild(el);
      });
  }

  document.querySelectorAll('.filtro').forEach(function (botao) {
    botao.addEventListener('click', function () {
      document.querySelectorAll('.filtro').forEach(function (b) { b.setAttribute('aria-pressed', 'false'); });
      botao.setAttribute('aria-pressed', 'true');
      mostrar(botao.getAttribute('data-filtro'));
    });
  });

  site.renderGaleria = function () { mostrar(filtroAtual); };
  mostrar('todos');
})();
