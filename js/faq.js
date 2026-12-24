/* =========================================================
   PERGUNTAS FREQUENTES — monta a lista a partir de js/dados.js
   (usa <details>, que abre e fecha sem precisar de mais código)
   ========================================================= */
(function () {
  var lista = document.getElementById('faq-lista');
  var perguntas = (window.FORMI_DADOS && window.FORMI_DADOS.perguntas) || [];
  if (!lista) return;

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

  // Abre uma por vez
  lista.addEventListener('toggle', function (e) {
    if (!e.target.open) return;
    lista.querySelectorAll('details[open]').forEach(function (d) { if (d !== e.target) d.open = false; });
  }, true);
})();
