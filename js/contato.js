/* =========================================================
   CONTATO — links do WhatsApp/Instagram, chips e formulário.
   O pedido é salvo no painel (api/orcamento.php) e a mensagem
   pronta abre no WhatsApp da Formi Art.
   ========================================================= */
(function () {
  var site = window.FormiSite = window.FormiSite || {};
  var abertoEm = Date.now();

  function cfg() { return window.FORMI_CONFIG || {}; }

  function linkWhatsApp(texto) {
    var numero = String(cfg().whatsapp || '').replace(/\D/g, '');
    if (!/^55\d{10,11}$/.test(numero)) return null;
    return 'https://wa.me/' + numero + '?text=' + encodeURIComponent(texto || cfg().mensagemPadrao || '');
  }

  site.aplicarContatos = function () {
    var c = cfg();
    document.querySelectorAll('[data-campo]').forEach(function (el) {
      var v = c[el.getAttribute('data-campo')];
      if (v) el.textContent = v;
    });
    document.querySelectorAll('[data-whatsapp]').forEach(function (el) {
      var url = linkWhatsApp();
      if (url) { el.href = url; el.target = '_blank'; el.rel = 'noopener noreferrer'; }
      else { el.href = '#contato'; }
    });
    if (c.instagram && /^[A-Za-z0-9._]{1,30}$/.test(c.instagram)) {
      document.querySelectorAll('[data-instagram]').forEach(function (a) { a.href = 'https://www.instagram.com/' + c.instagram + '/'; });
      document.querySelectorAll('[data-instagram-texto]').forEach(function (el) { el.textContent = '@' + c.instagram; });
    }
  };
  site.aplicarContatos();

  document.querySelectorAll('.chip').forEach(function (chip) {
    chip.addEventListener('click', function () {
      chip.setAttribute('aria-pressed', chip.getAttribute('aria-pressed') === 'true' ? 'false' : 'true');
    });
  });

  var form = document.getElementById('form-orcamento');
  if (!form) return;
  var erro = form.querySelector('.formulario__erro');

  function falhar(msg, campo) {
    erro.textContent = msg;
    erro.hidden = false;
    if (campo) { campo.setAttribute('aria-invalid', 'true'); campo.focus(); }
  }

  // Começa a prova humana quando a pessoa interage com o formulário (fica pronta antes do envio)
  var humano = window.FormiHumano;
  form.addEventListener('focusin', function (e) { if (e.isTrusted && humano) humano.preparar().catch(function () {}); });

  // Salva no painel. Não segura o WhatsApp: a mensagem abre na hora e o pedido segue em segundo plano.
  function salvarNoPainel(dados) {
    if (!humano || !window.fetch) return;
    humano.usar().then(function (prova) {
      dados.prova_desafio = prova.prova_desafio;
      dados.prova_nonce = prova.prova_nonce;
      dados.prova_sinais = humano.sinais();
      return fetch('api/orcamento.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(dados),
        keepalive: true,
        credentials: 'omit'
      });
    }).catch(function () {});
  }

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    erro.hidden = true;
    form.querySelectorAll('[aria-invalid]').forEach(function (c) { c.removeAttribute('aria-invalid'); });

    var nome = form.nome.value.trim();
    var tel = form.telefone.value.trim();
    var local = form.local.value.trim();
    var mensagem = form.mensagem.value.trim();
    var servicos = Array.prototype.map.call(form.querySelectorAll('.chip[aria-pressed="true"]'), function (c) { return c.textContent.trim(); });

    if (nome.length < 2) return falhar('Escreva seu nome para continuar.', form.nome);
    if (tel.replace(/\D/g, '').length < 10) return falhar('Informe um WhatsApp com DDD, por exemplo (11) 90000-0000.', form.telefone);
    if (!servicos.length) return falhar('Escolha pelo menos um serviço.');

    var url;
    var linhas = ['Olá, Formi Art! Quero um orçamento pelo site.', '',
      '*Nome:* ' + nome,
      '*WhatsApp:* ' + tel];
    if (local) linhas.push('*Local:* ' + local);
    linhas.push('*Serviços:* ' + servicos.join(', '));
    if (mensagem) linhas.push('*Sobre o ambiente:* ' + mensagem);
    url = linkWhatsApp(linhas.join('\n'));
    // Avisa a medição dos anúncios (js/medicao.js), se ela estiver ligada e aceita
    try { document.dispatchEvent(new CustomEvent('formi:orcamento')); } catch (err) { /* navegador antigo */ }
    if (!url) return falhar('O WhatsApp da empresa não está configurado.');

    window.open(url, '_blank', 'noopener');
    salvarNoPainel({
      nome: nome, telefone: tel, local: local, mensagem: mensagem, servicos: servicos,
      site: form.site ? form.site.value : '',
      tempo: Date.now() - abertoEm
    });
  });
})();
