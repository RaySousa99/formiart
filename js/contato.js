/* =========================================================
   CONTATO — links do WhatsApp, chips e formulário
   ========================================================= */
(function () {
  var cfg = window.FORMI_CONFIG || {};

  function linkWhatsApp(texto) {
    var numero = (cfg.whatsapp || '').replace(/\D/g, '');
    if (!numero) return null;
    return 'https://wa.me/' + numero + '?text=' + encodeURIComponent(texto || cfg.mensagemPadrao || '');
  }

  document.querySelectorAll('[data-campo]').forEach(function (el) {
    var v = cfg[el.getAttribute('data-campo')];
    if (v) el.textContent = v;
  });

  document.querySelectorAll('[data-whatsapp]').forEach(function (el) {
    var url = linkWhatsApp();
    if (url) { el.href = url; el.target = '_blank'; el.rel = 'noopener'; }
    else { el.href = '#contato'; }
  });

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

  form.addEventListener('submit', function (e) {
    e.preventDefault();
    erro.hidden = true;
    form.querySelectorAll('[aria-invalid]').forEach(function (c) { c.removeAttribute('aria-invalid'); });

    var nome = form.nome.value.trim();
    var tel = form.telefone.value.trim();
    var servicos = Array.prototype.map.call(form.querySelectorAll('.chip[aria-pressed="true"]'), function (c) { return c.textContent.trim(); });

    if (!nome) return falhar('Escreva seu nome para continuar.', form.nome);
    if (tel.replace(/\D/g, '').length < 10) return falhar('Informe um WhatsApp com DDD, por exemplo (11) 90000-0000.', form.telefone);
    if (!servicos.length) return falhar('Escolha pelo menos um serviço.');

    var linhas = ['Olá, Formi Art! Quero um orçamento pelo site.', '',
      '*Nome:* ' + nome,
      '*WhatsApp:* ' + tel];
    if (form.local.value.trim()) linhas.push('*Local:* ' + form.local.value.trim());
    linhas.push('*Serviços:* ' + servicos.join(', '));
    if (form.mensagem.value.trim()) linhas.push('*Sobre o ambiente:* ' + form.mensagem.value.trim());

    var url = linkWhatsApp(linhas.join('\n'));
    if (!url) return falhar('O WhatsApp da empresa não está configurado (js/config.js).');
    window.open(url, '_blank', 'noopener');
  });
})();
