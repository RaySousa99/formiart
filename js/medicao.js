/* =========================================================
   MEDIÇÃO DOS ANÚNCIOS (Google Ads, Google Analytics, Meta)
   com aviso de cookies (LGPD).

   - Sem IDs em js/config.js (FORMI_CONFIG.medicao): não faz nada.
   - Com IDs: mostra o aviso. Só carrega Google/Meta se a pessoa
     clicar em "Aceitar". Recusou: nada é carregado.
   - Conta como conversão: clique no WhatsApp e envio do
     formulário de orçamento.
   ========================================================= */
(function () {
  'use strict';

  var cfg = (window.FORMI_CONFIG && window.FORMI_CONFIG.medicao) || {};
  var conv = cfg.conversoes || {};
  // Só aceita IDs no formato oficial (nada de texto livre indo para URL)
  var GA4 = /^G-[A-Z0-9]{4,20}$/.test(cfg.ga4 || '') ? cfg.ga4 : '';
  var ADS = /^AW-\d{6,15}$/.test(cfg.googleAds || '') ? cfg.googleAds : '';
  var PIXEL = /^\d{10,20}$/.test(cfg.metaPixel || '') ? cfg.metaPixel : '';
  var CONV_OK = /^AW-\d{6,15}\/[A-Za-z0-9_\-]{4,40}$/;
  var CONV_WHATS = CONV_OK.test(conv.whatsapp || '') ? conv.whatsapp : '';
  var CONV_FORM = CONV_OK.test(conv.formulario || '') ? conv.formulario : '';

  if (!GA4 && !ADS && !PIXEL) return; // medição desligada

  var CHAVE = 'formi_cookies';
  function lerEscolha() { try { return localStorage.getItem(CHAVE); } catch (e) { return null; } }
  function salvarEscolha(v) { try { localStorage.setItem(CHAVE, v); } catch (e) { /* navegador sem armazenamento */ } }

  // ---------- Carregar Google e Meta (só com consentimento) ----------
  var ligado = false;
  function carregarScript(src) {
    var s = document.createElement('script');
    s.async = true;
    s.src = src;
    document.head.appendChild(s);
  }

  function ligar() {
    if (ligado) return;
    ligado = true;
    if (GA4 || ADS) {
      window.dataLayer = window.dataLayer || [];
      window.gtag = function () { window.dataLayer.push(arguments); };
      window.gtag('consent', 'default', { ad_storage: 'granted', analytics_storage: 'granted', ad_user_data: 'granted', ad_personalization: 'granted' });
      window.gtag('js', new Date());
      if (GA4) window.gtag('config', GA4);
      if (ADS) window.gtag('config', ADS);
      carregarScript('https://www.googletagmanager.com/gtag/js?id=' + encodeURIComponent(GA4 || ADS));
    }
    if (PIXEL) {
      // Mesmo "stub" do código oficial da Meta, sem script inline (por causa da CSP)
      var n = window.fbq = function () { n.callMethod ? n.callMethod.apply(n, arguments) : n.queue.push(arguments); };
      if (!window._fbq) window._fbq = n;
      n.push = n; n.loaded = true; n.version = '2.0'; n.queue = [];
      window.fbq('init', PIXEL);
      window.fbq('track', 'PageView');
      carregarScript('https://connect.facebook.net/en_US/fbevents.js');
    }
  }

  // ---------- Conversões ----------
  function registrar(tipo) {
    if (!ligado) return;
    if (window.gtag) {
      var envio = tipo === 'formulario' ? CONV_FORM : CONV_WHATS;
      if (envio) window.gtag('event', 'conversion', { send_to: envio });
      if (GA4) window.gtag('event', 'generate_lead', { method: tipo === 'formulario' ? 'formulario' : 'whatsapp', page_path: location.pathname });
    }
    if (window.fbq) window.fbq('track', tipo === 'formulario' ? 'Lead' : 'Contact');
  }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('a[href*="wa.me/"], a[href*="api.whatsapp.com"]');
    if (a) registrar('whatsapp');
  }, true);
  document.addEventListener('formi:orcamento', function () { registrar('formulario'); });

  // ---------- Aviso de cookies ----------
  var aviso = null;
  function fechar() { if (aviso) { aviso.remove(); aviso = null; } }
  function mostrarAviso() {
    if (aviso) return;
    aviso = document.createElement('div');
    aviso.className = 'cookies';
    aviso.setAttribute('role', 'region');
    aviso.setAttribute('aria-label', 'Aviso de cookies');
    var p = document.createElement('p');
    p.className = 'cookies__texto';
    p.appendChild(document.createTextNode('Usamos cookies do Google e da Meta só para saber quais anúncios trazem pedidos de orçamento. Você escolhe. '));
    var saiba = document.createElement('a');
    saiba.href = 'termos.html#cookies';
    saiba.textContent = 'Saiba mais';
    p.appendChild(saiba);
    var acoes = document.createElement('div');
    acoes.className = 'cookies__acoes';
    var recusar = document.createElement('button');
    recusar.type = 'button';
    recusar.className = 'btn btn--linha cookies__btn';
    recusar.textContent = 'Recusar';
    var aceitar = document.createElement('button');
    aceitar.type = 'button';
    aceitar.className = 'btn btn--laranja cookies__btn';
    aceitar.textContent = 'Aceitar';
    recusar.addEventListener('click', function () {
      salvarEscolha('nao');
      fechar();
      if (ligado) location.reload(); // já estava ligado: recarrega sem Google/Meta
    });
    aceitar.addEventListener('click', function () { salvarEscolha('sim'); fechar(); ligar(); });
    acoes.appendChild(recusar);
    acoes.appendChild(aceitar);
    aviso.appendChild(p);
    aviso.appendChild(acoes);
    document.body.appendChild(aviso);
  }

  // "Preferências de cookies" no rodapé reabre o aviso
  document.querySelectorAll('[data-preferencias-cookies]').forEach(function (b) {
    b.hidden = false;
    b.addEventListener('click', mostrarAviso);
  });

  var escolha = lerEscolha();
  if (escolha === 'sim') ligar();
  else if (escolha !== 'nao') mostrarAviso();
})();
