/* =========================================================
   MENU — abre/fecha no tablet e celular + sombra ao rolar
   ========================================================= */
(function () {
  var header = document.querySelector('.header');
  var botao = document.querySelector('.hamburguer');
  var menu = document.getElementById('menu-mobile');

  // Borda no cabeçalho quando a página rola
  function aoRolar() { header.classList.toggle('rolou', window.scrollY > 10); }
  window.addEventListener('scroll', aoRolar, { passive: true });
  aoRolar();

  if (!botao || !menu) return;

  function abrir() {
    menu.hidden = false;
    botao.classList.add('aberto');
    botao.setAttribute('aria-expanded', 'true');
    botao.setAttribute('aria-label', 'Fechar menu');
  }
  function fechar() {
    menu.hidden = true;
    botao.classList.remove('aberto');
    botao.setAttribute('aria-expanded', 'false');
    botao.setAttribute('aria-label', 'Abrir menu');
  }

  botao.addEventListener('click', function () { menu.hidden ? abrir() : fechar(); });
  menu.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', fechar); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && !menu.hidden) { fechar(); botao.focus(); }
  });
  window.matchMedia('(min-width: 1024px)').addEventListener('change', function (e) { if (e.matches) fechar(); });
})();
