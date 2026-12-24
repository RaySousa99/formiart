/* =========================================================
   PROVA HUMANA — usada pelo site, pelo painel e pela instalação.
   - Conta cliques e teclas de verdade (isTrusted)
   - Resolve a "prova de trabalho" pedida pelo servidor
   - Avisa se o navegador está sendo controlado por programa
   Formulários com o campo "prova_desafio" são resolvidos sozinhos
   antes de enviar.
   ========================================================= */
(function () {
  var inicio = Date.now();
  var interacoes = 0;
  ['pointerdown', 'keydown', 'touchstart'].forEach(function (tipo) {
    window.addEventListener(tipo, function (e) { if (e.isTrusted) interacoes++; }, { capture: true, passive: true });
  });

  function sinais() {
    return JSON.stringify({ w: navigator.webdriver ? 1 : 0, i: interacoes, t: Date.now() - inicio });
  }

  function hexParaBytes(hex) { return new TextEncoder().encode(hex); }

  function zeros(buf, bits) {
    var b = new Uint8Array(buf);
    var cheios = bits >> 3;
    for (var i = 0; i < cheios; i++) if (b[i] !== 0) return false;
    var resto = bits & 7;
    return resto === 0 || (b[cheios] >> (8 - resto)) === 0;
  }

  /** Resolve o desafio "dados.assinatura". Devolve Promise<string nonce>. */
  function resolver(desafio) {
    if (!window.crypto || !crypto.subtle) return Promise.reject(new Error('Abra o site pelo endereço https.'));
    var dados;
    try { dados = JSON.parse(atob(desafio.split('.')[0].replace(/-/g, '+').replace(/_/g, '/'))); }
    catch (e) { return Promise.reject(e); }
    var prefixo = dados.s + ':';
    var bits = dados.d;
    var n = 0;
    return new Promise(function (ok, falha) {
      (function lote() {
        var tentativas = [];
        for (var k = 0; k < 400; k++) tentativas.push(n++);
        Promise.all(tentativas.map(function (x) {
          return crypto.subtle.digest('SHA-256', hexParaBytes(prefixo + x)).then(function (h) { return zeros(h, bits) ? x : -1; });
        })).then(function (r) {
          for (var j = 0; j < r.length; j++) if (r[j] >= 0) return ok(String(r[j]));
          setTimeout(lote, 0);
        }, falha);
      })();
    });
  }

  // ---------- Formulários do painel e da instalação ----------
  function preparar(form) {
    var campo = form.querySelector('input[name="prova_desafio"]');
    if (!campo) return;
    var promessa = null;
    var pendente = false; // já tem um envio a caminho: cliques extras são ignorados
    function comecar() { if (!promessa) promessa = resolver(campo.value); return promessa; }
    // Começa a calcular na primeira interação real com a página, para o envio ser imediato
    form.addEventListener('focusin', function (e) { if (e.isTrusted) comecar(); });
    form.addEventListener('pointerdown', function (e) { if (e.isTrusted) comecar(); });

    form.addEventListener('submit', function (e) {
      // A prova já foi gasta. Num download (a página não muda) recarrega para pegar outra;
      // nos outros casos é um clique repetido enquanto a página já está indo: só ignora
      // (recarregar aqui cancelava o primeiro envio, ex.: clique duplo em Sair ou Entrar)
      if (form.dataset.usado === '1') {
        e.preventDefault(); e.stopImmediatePropagation();
        if (form.hasAttribute('data-baixar')) location.reload();
        return;
      }
      if (form.dataset.provado === '1') return;
      e.preventDefault();
      e.stopImmediatePropagation();
      if (pendente) return;
      pendente = true;
      var quem = e.submitter || null;
      comecar().then(function (nonce) {
        form.querySelector('input[name="prova_nonce"]').value = nonce;
        form.querySelector('input[name="prova_sinais"]').value = sinais();
        form.dataset.provado = '1';
        // setTimeout: se a prova já estava pronta, o envio original ainda está acontecendo
        // e o navegador ignoraria um segundo envio feito agora
        // Se a pessoa clicou logo que a página abriu, espera um instante (o servidor recusa envios instantâneos)
        var espera = Math.max(0, 900 - (Date.now() - inicio));
        setTimeout(function () {
          pendente = false;
          form.querySelector('input[name="prova_sinais"]').value = sinais();
          if (form.requestSubmit) form.requestSubmit(quem && quem.form === form ? quem : undefined);
          else HTMLFormElement.prototype.submit.call(form);
        }, espera);
      }, function (erro) {
        pendente = false;
        alert('Não foi possível confirmar o envio: ' + erro.message);
      });
    }, true);
  }
  document.querySelectorAll('form').forEach(preparar);

  // Depois de todos os outros avisos (ex.: "Tem certeza?"): se a pessoa cancelou, a prova
  // continua valendo; se enviou, ela foi gasta.
  window.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || form.dataset.provado !== '1') return;
    if (e.defaultPrevented) form.dataset.provado = '';
    else form.dataset.usado = '1';
  });

  // ---------- Para o formulário público (desafio vem da API) ----------
  var provaApi = null;
  window.FormiHumano = {
    sinais: sinais,
    /** Busca e resolve um desafio da API. Promise<{prova_desafio, prova_nonce}> */
    preparar: function () {
      if (provaApi) return provaApi;
      provaApi = fetch('api/desafio.php', { credentials: 'omit', cache: 'no-store' })
        .then(function (r) { if (!r.ok) throw new Error('indisponível'); return r.json(); })
        .then(function (j) { return resolver(j.desafio).then(function (nonce) { return { prova_desafio: j.desafio, prova_nonce: nonce }; }); });
      provaApi.catch(function () { provaApi = null; });
      return provaApi;
    },
    /** Usa a prova pronta e já pede outra para o próximo envio. */
    usar: function () {
      var p = this.preparar();
      provaApi = null;
      return p;
    }
  };
})();
