/* =========================================================
   PERGUNTAS FREQUENTES — monta a lista (dados.js ou painel)
   ========================================================= */
(function () {
  var site = window.FormiSite = window.FormiSite || {};
  var lista = document.getElementById('faq-lista');
  if (!lista) return;

  function render() {
    var perguntas = (window.FORMI_DADOS && window.FORMI_DADOS.perguntas) || [];
    lista.textContent = '';
    perguntas.forEach(function (item, i) {
      var det = document.createElement('details');
      det.className = 'pergunta';
      if (i === 0) det.open = true;

      var sum = document.createElement('summary');
      sum.textContent = item.pergunta;

      var resp = document.createElement('p');
      resp.className = 'pergunta__resposta';
      resp.textContent = item.resposta;

      det.appendChild(sum);
      det.appendChild(resp);
      lista.appendChild(det);
    });
  }

  // Abre uma por vez
  lista.addEventListener('toggle', function (e) {
    if (!e.target.open) return;
    lista.querySelectorAll('details[open]').forEach(function (d) { if (d !== e.target) d.open = false; });
  }, true);

  site.renderFaq = render;
  render();
})();
