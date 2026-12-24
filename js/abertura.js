/* =========================================================
   ABERTURA — marca que já foi vista nesta visita e
   deixa a pessoa pular com um clique ou tecla
   ========================================================= */
(function () {
  var el = document.querySelector('.abertura');
  if (!el) return;
  if (document.documentElement.classList.contains('sem-abertura')) { el.remove(); return; }

  try { sessionStorage.setItem('formi-abertura', '1'); } catch (e) {}

  function sair() {
    if (!el.isConnected) return;
    el.classList.add('saindo');
    setTimeout(function () { el.remove(); }, 500);
    document.removeEventListener('keydown', sair);
  }

  el.addEventListener('click', sair);
  document.addEventListener('keydown', sair);
  setTimeout(function () { if (el.isConnected) el.remove(); }, 3000);
})();
