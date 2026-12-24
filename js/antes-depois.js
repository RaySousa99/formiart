/* =========================================================
   ANTES E DEPOIS — move a divisão conforme o controle
   ========================================================= */
(function () {
  document.querySelectorAll('[data-comparador]').forEach(function (comp) {
    var controle = comp.querySelector('.comparador__controle');
    if (!controle) return;
    function atualizar() { comp.style.setProperty('--pos', controle.value + '%'); }
    controle.addEventListener('input', atualizar);
    atualizar();
  });
})();
