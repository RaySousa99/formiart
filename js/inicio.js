/* =========================================================
   INÍCIO — roda antes da página aparecer (estava embutido no
   HTML; virou arquivo para a CSP poder proibir scripts embutidos).
   ========================================================= */
// Força HTTPS também em servidores sem .htaccess (ex.: GitHub Pages).
// No computador de desenvolvimento (localhost) continua em http.
(function () {
  var h = location.hostname;
  var local = h === 'localhost' || h === '127.0.0.1' || h === '[::1]' || h === '' || /\.(localhost|test)$/.test(h);
  if (location.protocol === 'http:' && !local) {
    location.replace('https://' + location.host + location.pathname + location.search + location.hash);
  }
})();
document.documentElement.classList.add('js');
// Abertura com a logo só na primeira visita da sessão (e nunca para quem reduz movimento)
try {
  if (sessionStorage.getItem('formi-abertura') || matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.documentElement.classList.add('sem-abertura');
  }
} catch (e) {}
