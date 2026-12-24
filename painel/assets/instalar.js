/* =========================================================
   INSTALAÇÃO — copiar valores, mostrar senha e medir força.
   As regras da força seguem as mesmas do servidor
   (o servidor sempre confere de novo).
   ========================================================= */
(function () {
  // Copiar chave/token
  document.querySelectorAll('[data-copiar]').forEach(function (botao) {
    botao.addEventListener('click', function () {
      var campo = document.getElementById(botao.getAttribute('data-copiar'));
      if (!campo) return;
      var pronto = function () {
        var antes = botao.textContent;
        botao.textContent = 'Copiado';
        botao.classList.add('botao--copiado');
        setTimeout(function () { botao.textContent = antes; botao.classList.remove('botao--copiado'); }, 1800);
      };
      if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(campo.value).then(pronto, function () { campo.select(); });
      } else {
        campo.select();
        try { document.execCommand('copy'); pronto(); } catch (e) {}
      }
    });
  });

  // Mostrar / esconder senha
  document.querySelectorAll('[data-mostrar]').forEach(function (botao) {
    botao.addEventListener('click', function () {
      var campo = document.getElementById(botao.getAttribute('data-mostrar'));
      if (!campo) return;
      var mostrando = campo.type === 'text';
      campo.type = mostrando ? 'password' : 'text';
      botao.setAttribute('aria-pressed', mostrando ? 'false' : 'true');
      botao.setAttribute('aria-label', mostrando ? 'Mostrar senha' : 'Esconder senha');
    });
  });

  // Força da senha
  var FRACAS = ['123456', 'senha', 'password', 'qwerty', 'formi', 'abcdef', '111111', 'admin'];
  function avaliar(senha, usuario) {
    if (!senha) return { nivel: 0, texto: 'Mínimo de 12 caracteres' };
    var baixa = senha.toLowerCase();
    if (senha.length < 12) return { nivel: 1, texto: 'Faltam ' + (12 - senha.length) + ' caracteres' };
    if (usuario && baixa.indexOf(usuario.toLowerCase()) !== -1) return { nivel: 1, texto: 'Não use o nome de usuário na senha' };
    for (var i = 0; i < FRACAS.length; i++) if (baixa.indexOf(FRACAS[i]) !== -1) return { nivel: 1, texto: 'Evite sequências e palavras óbvias' };
    var unicos = {};
    for (var j = 0; j < senha.length; j++) unicos[senha[j]] = 1;
    if (Object.keys(unicos).length < 6) return { nivel: 1, texto: 'Use mais variedade de caracteres' };
    var tipos = [/[a-z]/, /[A-Z]/, /\d/, /[^A-Za-z0-9]/].filter(function (r) { return r.test(senha); }).length;
    if (senha.length >= 20 || (senha.length >= 16 && tipos >= 3)) return { nivel: 4, texto: 'Senha muito forte' };
    if (senha.length >= 14 || tipos >= 3) return { nivel: 3, texto: 'Senha forte' };
    return { nivel: 2, texto: 'Boa. Um pouco mais longa fica ainda melhor' };
  }

  document.querySelectorAll('input[data-forca]').forEach(function (campo) {
    var caixa = document.getElementById(campo.id + '-forca');
    var usuarioCampo = campo.getAttribute('data-usuario') ? document.getElementById(campo.getAttribute('data-usuario')) : null;
    function atualizar() {
      var r = avaliar(campo.value, usuarioCampo ? usuarioCampo.value.trim() : '');
      caixa.setAttribute('data-nivel', String(r.nivel));
      caixa.querySelector('.forca__texto').textContent = r.texto;
    }
    campo.addEventListener('input', atualizar);
    if (usuarioCampo) usuarioCampo.addEventListener('input', atualizar);
    atualizar();
  });

  // Evita clique duplo no "Instalar"
  var form = document.querySelector('.instalacao form');
  if (form) form.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return;
    var b = form.querySelector('button[type="submit"]');
    setTimeout(function () { b.disabled = true; b.textContent = 'Instalando…'; }, 0);
  });
})();
