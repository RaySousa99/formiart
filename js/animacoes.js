/* =========================================================
   ANIMAÇÕES — revela as seções ao rolar + ano no rodapé
   ========================================================= */
(function () {
  var itens = document.querySelectorAll('.revelar');

  if (!('IntersectionObserver' in window)) {
    itens.forEach(function (el) { el.classList.add('visivel'); });
  } else {
    var obs = new IntersectionObserver(function (entradas) {
      entradas.forEach(function (ent) {
        if (!ent.isIntersecting) return;
        var el = ent.target;
        var irmaos = Array.prototype.filter.call(el.parentElement.children, function (c) {
          return c.classList.contains('revelar');
        });
        var pos = irmaos.indexOf(el);
        el.style.transitionDelay = (pos > 0 ? Math.min(pos, 5) * 80 : 0) + 'ms';
        el.classList.add('visivel');
        obs.unobserve(el);
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -40px 0px' });
    itens.forEach(function (el) { obs.observe(el); });
  }

  var ano = document.querySelector('[data-ano]');
  if (ano) ano.textContent = new Date().getFullYear();
})();
