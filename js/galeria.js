/* =========================================================
   GALERIA — monta as obras a partir de js/dados.js e filtra
   ========================================================= */
(function () {
  var grade = document.getElementById('galeria-grade');
  var dados = (window.FORMI_DADOS && window.FORMI_DADOS.obras) || [];
  if (!grade) return;

  function criarObra(obra) {
    var fig = document.createElement('figure');
    fig.className = 'obra' + (obra.alta ? ' obra--alta' : '');

    if (obra.foto) {
      var img = document.createElement('img');
      img.src = obra.foto;
      img.alt = obra.titulo;
      img.loading = 'lazy';
      fig.appendChild(img);
    } else {
      var vazio = document.createElement('div');
      vazio.className = 'foto-placeholder';
      vazio.textContent = 'Foto: ' + obra.titulo;
      fig.appendChild(vazio);
    }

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

  function mostrar(categoria) {
    grade.textContent = '';
    dados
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

  mostrar('todos');
})();
