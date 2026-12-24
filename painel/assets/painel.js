/* =========================================================
   PAINEL — comportamento (sem código embutido nas páginas)
   ========================================================= */
(function () {
  // Menu no celular
  var botao = document.querySelector('.botao-menu');
  var lateral = document.getElementById('lateral');
  if (botao && lateral) {
    botao.addEventListener('click', function () {
      var aberto = lateral.classList.toggle('aberta');
      botao.setAttribute('aria-expanded', aberto ? 'true' : 'false');
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && lateral.classList.contains('aberta')) { lateral.classList.remove('aberta'); botao.setAttribute('aria-expanded', 'false'); botao.focus(); }
    });
    document.addEventListener('click', function (e) {
      if (lateral.classList.contains('aberta') && !lateral.contains(e.target) && !botao.contains(e.target)) {
        lateral.classList.remove('aberta'); botao.setAttribute('aria-expanded', 'false');
      }
    });
  }

  // Confirmação antes de excluir
  document.querySelectorAll('form[data-confirmar]').forEach(function (form) {
    form.addEventListener('submit', function (e) {
      if (!window.confirm(form.getAttribute('data-confirmar'))) e.preventDefault();
    });
  });
  document.querySelectorAll('[data-confirmar-botao]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      if (!window.confirm(btn.getAttribute('data-confirmar-botao'))) e.preventDefault();
    });
  });

  // Evita clique duplo em "enviar" (fotos grandes demoram)
  document.querySelectorAll('form').forEach(function (form) {
    if (form.hasAttribute('data-baixar')) return; // download: a página não muda, o botão continua ativo
    form.addEventListener('submit', function (e) {
      if (e.defaultPrevented) return;
      var b = form.querySelector('button[type="submit"]:not([name])');
      // Botão só com ícone (ex.: Sair) fica desativado, mas mantém o ícone
      if (b) { setTimeout(function () { b.disabled = true; if (!b.querySelector('svg')) b.textContent = 'Enviando…'; }, 0); }
    });
  });

  // Prévia da foto antes de enviar (e aviso de tamanho)
  document.querySelectorAll('input[type="file"][data-previa]').forEach(function (input) {
    input.addEventListener('change', function () {
      var antiga = input.parentElement.querySelector('.previa');
      if (antiga) antiga.remove();
      var f = input.files && input.files[0];
      if (!f) return;
      if (f.size > 10 * 1024 * 1024) { alert('Essa foto passou de 10 MB. Escolha outra ou reduza no celular.'); input.value = ''; return; }
      if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { alert('Use fotos JPG, PNG ou WebP.'); input.value = ''; return; }
      var img = document.createElement('img');
      img.className = 'previa';
      img.alt = 'Prévia da foto escolhida';
      img.src = URL.createObjectURL(f);
      img.onload = function () { URL.revokeObjectURL(img.src); };
      input.insertAdjacentElement('afterend', img);
    });
  });

  // QR code do 2FA (gerado aqui no navegador; o segredo não vai para nenhum serviço de fora)
  var qr = document.querySelector('[data-otpauth]');
  if (qr && window.qrcode) {
    var q = window.qrcode(0, 'M');
    q.addData(qr.getAttribute('data-otpauth'));
    q.make();
    var n = q.getModuleCount();
    var ns = 'http://www.w3.org/2000/svg';
    var svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 ' + n + ' ' + n);
    svg.setAttribute('shape-rendering', 'crispEdges');
    var d = '';
    for (var y = 0; y < n; y++) for (var x = 0; x < n; x++) if (q.isDark(y, x)) d += 'M' + x + ' ' + y + 'h1v1h-1z';
    var p = document.createElementNS(ns, 'path');
    p.setAttribute('d', d);
    p.setAttribute('fill', '#161616');
    svg.appendChild(p);
    qr.appendChild(svg);
  }
})();
