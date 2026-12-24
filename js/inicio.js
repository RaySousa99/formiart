/* =========================================================
   INÍCIO — roda antes da página aparecer (estava embutido no
   HTML; virou arquivo para a CSP poder proibir scripts embutidos).
   ========================================================= */
document.documentElement.classList.add('js');
// Abertura com a logo só na primeira visita da sessão (e nunca para quem reduz movimento)
try {
  if (sessionStorage.getItem('formi-abertura') || matchMedia('(prefers-reduced-motion: reduce)').matches) {
    document.documentElement.classList.add('sem-abertura');
  }
} catch (e) {}
