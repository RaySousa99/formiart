/* =========================================================
   FOTOS DO PAINEL
   - Prévia da foto escolhida e conversão para WebP leve
     (tudo no navegador, antes de enviar)
   - Editor opcional: corte, girar, espelhar, luz e cor
   - Reedição de fotos já postadas
   - Preparação para o Instagram (formato certo + legenda)
   Sem bibliotecas externas: funciona com a política de
   segurança do painel (nenhum script de fora).
   ========================================================= */
(function () {
  'use strict';

  var MAX_LADO = 1920;      // maior lado da foto que vai para o site
  var QUALIDADE = 0.82;     // WebP: ótimo equilíbrio entre peso e nitidez
  var MAX_BASE = 2400;      // resolução de trabalho do editor
  var MAX_BYTES = 12 * 1024 * 1024;

  // ---------- Utilidades ----------
  function $(sel, raiz) { return (raiz || document).querySelector(sel); }
  function $$(sel, raiz) { return Array.prototype.slice.call((raiz || document).querySelectorAll(sel)); }

  function peso(bytes) {
    if (bytes >= 1048576) return (bytes / 1048576).toFixed(1).replace('.', ',') + ' MB';
    return Math.max(1, Math.round(bytes / 1024)) + ' KB';
  }

  function carregarImagem(src) {
    return new Promise(function (ok, falha) {
      var img = new Image();
      img.decoding = 'async';
      img.onload = function () { ok(img); };
      img.onerror = function () { falha(new Error('Não foi possível abrir a foto.')); };
      img.src = src;
    });
  }

  function novaTela(w, h) {
    var c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(w));
    c.height = Math.max(1, Math.round(h));
    return c;
  }

  function reduzir(origem, maxLado) {
    var w = origem.naturalWidth || origem.width, h = origem.naturalHeight || origem.height;
    var esc = Math.min(1, maxLado / Math.max(w, h));
    var c = novaTela(w * esc, h * esc);
    var ctx = c.getContext('2d');
    ctx.imageSmoothingQuality = 'high';
    ctx.drawImage(origem, 0, 0, c.width, c.height);
    return c;
  }

  function paraBlob(tela, tipo, q) {
    return new Promise(function (ok, falha) {
      tela.toBlob(function (b) { b ? ok(b) : falha(new Error('Não foi possível converter a foto.')); }, tipo, q);
    });
  }

  /** WebP leve; se o navegador não gerar WebP (Safari antigo), usa JPEG. */
  function converter(tela) {
    return paraBlob(tela, 'image/webp', QUALIDADE).then(function (b) {
      return b.type === 'image/webp' ? b : paraBlob(tela, 'image/jpeg', 0.86);
    });
  }

  function colocarNoCampo(input, blob, nome) {
    try {
      var dt = new DataTransfer();
      var ext = blob.type === 'image/webp' ? '.webp' : '.jpg';
      dt.items.add(new File([blob], nome + ext, { type: blob.type, lastModified: Date.now() }));
      input.files = dt.files;
      return true;
    } catch (e) {
      return false; // navegador antigo: vai o arquivo original e o servidor converte
    }
  }

  // ---------- Ajustes de luz e cor ----------
  var AJ_ZERO = { brilho: 0, contraste: 0, saturacao: 0, temperatura: 0, sombras: 0 };

  function semAjuste(aj) {
    return !aj.brilho && !aj.contraste && !aj.saturacao && !aj.temperatura && !aj.sombras;
  }

  function aplicarAjustes(tela, aj) {
    if (semAjuste(aj)) return tela;
    var ctx = tela.getContext('2d');
    var dados = ctx.getImageData(0, 0, tela.width, tela.height);
    var d = dados.data;
    var b = aj.brilho / 100, c = aj.contraste / 100, s = aj.saturacao / 100, t = aj.temperatura / 100, sh = aj.sombras / 100;
    var fc = c >= 0 ? 1 + c * 1.2 : 1 + c * 0.8;
    var tabela = new Uint8ClampedArray(256);
    for (var i = 0; i < 256; i++) {
      var v = i + b * 70;
      v += sh * Math.pow(1 - Math.min(255, Math.max(0, v)) / 255, 2) * 90;
      v = (v - 128) * fc + 128;
      tabela[i] = v;
    }
    var fs = 1 + s, tr = t * 28, tb = -t * 28;
    for (var p = 0; p < d.length; p += 4) {
      var r = tabela[d[p]], g = tabela[d[p + 1]], bl = tabela[d[p + 2]];
      if (s) {
        var cinza = 0.299 * r + 0.587 * g + 0.114 * bl;
        r = cinza + (r - cinza) * fs; g = cinza + (g - cinza) * fs; bl = cinza + (bl - cinza) * fs;
      }
      d[p] = r + tr; d[p + 1] = g; d[p + 2] = bl + tb;
    }
    ctx.putImageData(dados, 0, 0);
    return tela;
  }

  // =========================================================
  //  EDITOR
  // =========================================================
  var Editor = (function () {
    var janela = $('[data-editor]');
    if (!janela) return null;
    var palco = $('[data-palco]', janela);
    var tela = $('[data-tela]', janela);
    var ctx = tela.getContext('2d');
    var est, aoAplicar, previa, previaAjustada, pendente = false, arrasto = null;

    function reiniciar(img) {
      est = { img: img, rot: 0, espelho: false, prop: 0, corte: { x: 0, y: 0, w: 1, h: 1 }, aj: Object.assign({}, AJ_ZERO) };
      $$('[data-ajuste]', janela).forEach(function (r) { r.value = 0; });
      $$('[data-saida]', janela).forEach(function (o) { o.textContent = '0'; });
      marcarProporcao(0);
      montarBase();
    }

    function montarBase() {
      var origem = reduzir(est.img, MAX_BASE);
      var deitado = est.rot % 180 !== 0;
      var b = novaTela(deitado ? origem.height : origem.width, deitado ? origem.width : origem.height);
      var c = b.getContext('2d');
      c.translate(b.width / 2, b.height / 2);
      c.rotate(est.rot * Math.PI / 180);
      if (est.espelho) c.scale(-1, 1);
      c.drawImage(origem, -origem.width / 2, -origem.height / 2);
      est.base = b;
      definirProporcao(est.prop);
      montarPrevia();
    }

    function montarPrevia() {
      var r = palco.getBoundingClientRect();
      var largura = Math.max(200, r.width - 4), altura = Math.max(200, Math.min(r.height || 9999, window.innerHeight * 0.62));
      var esc = Math.min(largura / est.base.width, altura / est.base.height, 1);
      var dpr = Math.min(window.devicePixelRatio || 1, 2);
      previa = novaTela(est.base.width * esc * dpr, est.base.height * esc * dpr);
      previa.getContext('2d').drawImage(est.base, 0, 0, previa.width, previa.height);
      tela.width = previa.width;
      tela.height = previa.height;
      tela.style.width = Math.round(previa.width / dpr) + 'px';
      tela.style.height = Math.round(previa.height / dpr) + 'px';
      atualizarCor();
    }

    function atualizarCor() {
      previaAjustada = novaTela(previa.width, previa.height);
      previaAjustada.getContext('2d').drawImage(previa, 0, 0);
      aplicarAjustes(previaAjustada, est.aj);
      desenhar();
    }

    function desenhar() {
      var W = tela.width, H = tela.height, k = est.corte;
      var x = k.x * W, y = k.y * H, w = k.w * W, h = k.h * H;
      ctx.clearRect(0, 0, W, H);
      ctx.drawImage(previaAjustada, 0, 0);
      // escurece o que fica fora do corte
      ctx.fillStyle = 'rgba(20, 20, 20, .58)';
      ctx.fillRect(0, 0, W, y);
      ctx.fillRect(0, y + h, W, H - y - h);
      ctx.fillRect(0, y, x, h);
      ctx.fillRect(x + w, y, W - x - w, h);
      // moldura e linhas dos terços
      var dpr = W / tela.clientWidth || 1;
      ctx.strokeStyle = 'rgba(255,255,255,.55)';
      ctx.lineWidth = 1 * dpr;
      ctx.beginPath();
      for (var i = 1; i < 3; i++) {
        ctx.moveTo(x + w * i / 3, y); ctx.lineTo(x + w * i / 3, y + h);
        ctx.moveTo(x, y + h * i / 3); ctx.lineTo(x + w, y + h * i / 3);
      }
      ctx.stroke();
      ctx.strokeStyle = '#E8641E';
      ctx.lineWidth = 2.5 * dpr;
      ctx.strokeRect(x, y, w, h);
      ctx.fillStyle = '#E8641E';
      var a = 12 * dpr;
      [[x, y], [x + w, y], [x, y + h], [x + w, y + h]].forEach(function (p) { ctx.fillRect(p[0] - a / 2, p[1] - a / 2, a, a); });
    }

    function agendar() {
      if (pendente) return;
      pendente = true;
      requestAnimationFrame(function () { pendente = false; atualizarCor(); });
    }

    // ---------- Corte ----------
    function razaoNormal() { // altura normalizada por unidade de largura normalizada
      return est.prop ? est.base.width / (est.prop * est.base.height) : 0;
    }

    function definirProporcao(p) {
      est.prop = p;
      if (!p) { est.corte = { x: 0, y: 0, w: 1, h: 1 }; return; }
      var k = razaoNormal(), w = 1, h = k;
      if (h > 1) { h = 1; w = 1 / k; }
      est.corte = { x: (1 - w) / 2, y: (1 - h) / 2, w: w, h: h };
    }

    function marcarProporcao(p) {
      $$('[data-proporcao]', janela).forEach(function (b) { b.setAttribute('aria-pressed', String(Number(b.dataset.proporcao) === p)); });
    }

    function ponto(e) {
      var r = tela.getBoundingClientRect();
      return { x: Math.min(1, Math.max(0, (e.clientX - r.left) / r.width)), y: Math.min(1, Math.max(0, (e.clientY - r.top) / r.height)), r: r };
    }

    function cantoProximo(p) {
      var k = est.corte, lim = 22;
      var cantos = { nw: [k.x, k.y], ne: [k.x + k.w, k.y], sw: [k.x, k.y + k.h], se: [k.x + k.w, k.y + k.h] };
      for (var nome in cantos) {
        if (Math.abs((cantos[nome][0] - p.x) * p.r.width) < lim && Math.abs((cantos[nome][1] - p.y) * p.r.height) < lim) return nome;
      }
      return null;
    }

    function retanguloDe(ax, ay, px, py) {
      var w = Math.abs(px - ax), h = Math.abs(py - ay), k = razaoNormal();
      if (k) {
        h = w * k;
        var maxH = py < ay ? ay : 1 - ay, maxW = px < ax ? ax : 1 - ax;
        if (h > maxH) { h = maxH; w = h / k; }
        if (w > maxW) { w = maxW; h = w * k; }
      }
      w = Math.max(w, 0.04); h = Math.max(h, k ? w * k : 0.04);
      return { x: px < ax ? ax - w : ax, y: py < ay ? ay - h : ay, w: w, h: h };
    }

    tela.addEventListener('pointerdown', function (e) {
      e.preventDefault();
      tela.setPointerCapture(e.pointerId);
      var p = ponto(e), k = est.corte, canto = cantoProximo(p);
      if (canto) {
        var opostos = { nw: [k.x + k.w, k.y + k.h], ne: [k.x, k.y + k.h], sw: [k.x + k.w, k.y], se: [k.x, k.y] };
        arrasto = { tipo: 'canto', ax: opostos[canto][0], ay: opostos[canto][1] };
      } else if (p.x > k.x && p.x < k.x + k.w && p.y > k.y && p.y < k.y + k.h) {
        arrasto = { tipo: 'mover', dx: p.x - k.x, dy: p.y - k.y };
      } else {
        arrasto = { tipo: 'canto', ax: p.x, ay: p.y };
      }
    });
    tela.addEventListener('pointermove', function (e) {
      var p = ponto(e);
      if (!arrasto) {
        tela.style.cursor = cantoProximo(p) ? 'nwse-resize' : 'crosshair';
        return;
      }
      var k = est.corte;
      if (arrasto.tipo === 'mover') {
        k.x = Math.min(1 - k.w, Math.max(0, p.x - arrasto.dx));
        k.y = Math.min(1 - k.h, Math.max(0, p.y - arrasto.dy));
      } else {
        est.corte = retanguloDe(arrasto.ax, arrasto.ay, p.x, p.y);
      }
      desenhar();
    });
    ['pointerup', 'pointercancel'].forEach(function (t) { tela.addEventListener(t, function () { arrasto = null; }); });

    // ---------- Botões ----------
    $$('[data-proporcao]', janela).forEach(function (b) {
      b.addEventListener('click', function () {
        var p = Number(b.dataset.proporcao);
        marcarProporcao(p);
        definirProporcao(p);
        desenhar();
      });
    });
    $$('[data-girar]', janela).forEach(function (b) {
      b.addEventListener('click', function () { est.rot = (est.rot + Number(b.dataset.girar) + 360) % 360; montarBase(); });
    });
    $('[data-espelhar]', janela).addEventListener('click', function () { est.espelho = !est.espelho; montarBase(); });
    $$('[data-ajuste]', janela).forEach(function (r) {
      r.addEventListener('input', function () {
        est.aj[r.dataset.ajuste] = Number(r.value);
        $('[data-saida="' + r.dataset.ajuste + '"]', janela).textContent = (r.value > 0 ? '+' : '') + r.value;
        agendar();
      });
    });
    $('[data-desfazer]', janela).addEventListener('click', function () { reiniciar(est.img); });
    $('[data-fechar]', janela).addEventListener('click', function () { janela.close(); });
    $('[data-aplicar]', janela).addEventListener('click', function () {
      var b = est.base, k = est.corte;
      var sx = Math.round(k.x * b.width), sy = Math.round(k.y * b.height), sw = Math.round(k.w * b.width), sh = Math.round(k.h * b.height);
      var esc = Math.min(1, MAX_LADO / Math.max(sw, sh));
      var saida = novaTela(sw * esc, sh * esc);
      var c = saida.getContext('2d');
      c.imageSmoothingQuality = 'high';
      c.drawImage(b, sx, sy, sw, sh, 0, 0, saida.width, saida.height);
      aplicarAjustes(saida, est.aj);
      janela.close();
      if (aoAplicar) aoAplicar(saida);
    });
    window.addEventListener('resize', function () { if (janela.open) montarPrevia(); });

    return {
      abrir: function (img, callback) {
        aoAplicar = callback;
        janela.showModal();
        reiniciar(img);
      }
    };
  })();

  // =========================================================
  //  ENVIO DE FOTO — cada área [data-envio-foto] cuida da sua
  //  foto (aba "Enviar foto" tem uma; "Antes e depois" tem duas)
  // =========================================================
  function iniciarEnvio(raiz) {
    var form = raiz.closest('form');
    var campo = $('[data-arquivo]', raiz), soltar = $('[data-soltar]', raiz), previa = $('[data-previa]', raiz);
    var info = $('[data-info]', raiz), textoPeso = $('[data-peso]', raiz), estado = $('[data-estado]', raiz);
    var enviar = form && $('[data-enviar]', form);
    var original = null, imagem = null, urlPrevia = null;

    function ocupado(mais) {
      if (!form) return;
      var n = Math.max(0, Number(form.dataset.convertendo || 0) + mais);
      form.dataset.convertendo = n;
      if (enviar) enviar.disabled = n > 0;
    }

    function mostrar(blob) {
      if (urlPrevia) URL.revokeObjectURL(urlPrevia);
      urlPrevia = URL.createObjectURL(blob);
      previa.src = urlPrevia;
      previa.hidden = false;
      soltar.classList.add('soltar--cheio');
      raiz.dispatchEvent(new CustomEvent('foto-pronta', { bubbles: true, detail: { url: urlPrevia, lado: raiz.dataset.envioFoto } }));
    }

    function prontoPara(tela, editada) {
      ocupado(1);
      textoPeso.textContent = 'Convertendo para ficar leve…';
      return converter(tela).then(function (blob) {
        var ok = colocarNoCampo(campo, blob, 'foto');
        mostrar(ok ? blob : original);
        var economia = Math.round((1 - blob.size / original.size) * 100);
        textoPeso.textContent = '';
        var a = document.createElement('span');
        a.textContent = 'Original: ' + imagem.naturalWidth + '×' + imagem.naturalHeight + ' · ' + peso(original.size);
        var b = document.createElement('strong');
        b.textContent = 'Vai para o site: ' + tela.width + '×' + tela.height + ' · ' + peso(blob.size) + (economia > 0 ? ' (' + economia + '% mais leve)' : '');
        textoPeso.appendChild(a); textoPeso.appendChild(document.createElement('br')); textoPeso.appendChild(b);
        if (!ok) textoPeso.appendChild(document.createTextNode(' — este navegador não deixou trocar o arquivo; o servidor vai converter.'));
        if (estado) {
          estado.textContent = editada ? 'Foto editada' : 'Usando como está';
          estado.classList.toggle('selo-estado--editada', !!editada);
        }
      }).catch(function (e) {
        textoPeso.textContent = e.message;
      }).then(function () { ocupado(-1); });
    }

    function escolher(arquivo) {
      if (!arquivo) return;
      if (!/^image\/(jpeg|png|webp)$/.test(arquivo.type)) { alert('Use fotos JPG, PNG ou WebP.'); campo.value = ''; return; }
      if (arquivo.size > MAX_BYTES) { alert('A foto passou de 12 MB.'); campo.value = ''; return; }
      original = arquivo;
      var url = URL.createObjectURL(arquivo);
      carregarImagem(url).then(function (img) {
        imagem = img;
        info.hidden = false;
        var titulo = form && $('input[name="titulo"]', form);
        if (titulo && !titulo.value) titulo.focus({ preventScroll: true });
        return prontoPara(reduzir(img, MAX_LADO), false);
      }).catch(function (e) { alert(e.message); });
    }

    campo.addEventListener('change', function () { escolher(campo.files[0]); });
    var trocar = $('[data-trocar]', raiz);
    if (trocar) trocar.addEventListener('click', function () { campo.click(); });
    var abrirEditor = $('[data-abrir-editor]', raiz);
    if (abrirEditor) abrirEditor.addEventListener('click', function () {
      if (imagem && Editor) Editor.abrir(imagem, function (tela) { prontoPara(tela, true); });
    });
    ['dragenter', 'dragover'].forEach(function (t) { soltar.addEventListener(t, function (e) { e.preventDefault(); soltar.classList.add('soltar--sobre'); }); });
    ['dragleave', 'drop'].forEach(function (t) { soltar.addEventListener(t, function () { soltar.classList.remove('soltar--sobre'); }); });
    soltar.addEventListener('drop', function (e) {
      e.preventDefault();
      var f = e.dataTransfer && e.dataTransfer.files[0];
      if (f) escolher(f);
    });
  }
  $$('[data-envio-foto]').forEach(iniciarEnvio);

  // ---------- Comparadores do painel (prévia e lista de antes e depois) ----------
  $$('[data-comparar]').forEach(function (c) {
    var r = $('input[type="range"]', c);
    if (!r) return;
    var f = function () { c.style.setProperty('--pos', r.value + '%'); };
    r.addEventListener('input', f);
    f();
  });
  // Prévia ao vivo: aparece quando as duas fotos do par estão escolhidas
  var previaPar = $('[data-previa-par]');
  if (previaPar) {
    var urls = {};
    document.addEventListener('foto-pronta', function (e) {
      if (!e.detail.lado) return;
      urls[e.detail.lado] = e.detail.url;
      if (urls.antes && urls.depois) {
        $('.comparar__antes', previaPar).src = urls.antes;
        $('.comparar__depois', previaPar).src = urls.depois;
        previaPar.hidden = false;
      }
    });
  }

  // =========================================================
  //  EDITAR FOTO JÁ POSTADA
  // =========================================================
  var formTrocar = $('[data-form-trocar]');
  $$('[data-editar-foto]').forEach(function (botao) {
    botao.addEventListener('click', function () {
      if (!Editor || !formTrocar) return;
      botao.disabled = true;
      carregarImagem(botao.dataset.src).then(function (img) {
        botao.disabled = false;
        Editor.abrir(img, function (tela) {
          botao.textContent = 'Salvando…';
          botao.disabled = true;
          converter(tela).then(function (blob) {
            formTrocar.querySelector('[name="id"]').value = botao.dataset.editarFoto;
            if (!colocarNoCampo(formTrocar.querySelector('[name="foto"]'), blob, 'foto')) throw new Error('Este navegador não permite salvar a edição. Atualize o navegador.');
            formTrocar.requestSubmit();
          }).catch(function (e) { alert(e.message); botao.disabled = false; botao.textContent = 'Editar foto'; });
        });
      }).catch(function (e) { botao.disabled = false; alert(e.message); });
    });
  });

  // =========================================================
  //  INSTAGRAM
  // =========================================================
  (function () {
    var janela = $('[data-janela-ig]');
    if (!janela) return;
    var tela = $('[data-ig-canvas]', janela), legenda = $('[data-ig-legenda]', janela), textoPeso = $('[data-ig-peso]', janela);
    var postar = $('[data-ig-postar]', janela), compartilhar = $('[data-ig-compartilhar]', janela);
    var atual = null, img = null, blobAtual = null;
    var FORMATOS = { '4:5': [1080, 1350], '1:1': [1080, 1080], '1.91:1': [1080, 566] };

    function valor(nome) { var r = $('input[name="' + nome + '"]:checked', janela); return r ? r.value : ''; }

    function montar() {
      if (!img) return Promise.resolve();
      var f = FORMATOS[valor('ig_formato')] || FORMATOS['4:5'];
      tela.width = f[0]; tela.height = f[1];
      var c = tela.getContext('2d');
      c.fillStyle = '#ffffff';
      c.fillRect(0, 0, f[0], f[1]);
      c.imageSmoothingQuality = 'high';
      var iw = img.naturalWidth, ih = img.naturalHeight;
      var esc = valor('ig_encaixe') === 'bordas' ? Math.min(f[0] / iw, f[1] / ih) : Math.max(f[0] / iw, f[1] / ih);
      var w = iw * esc, h = ih * esc;
      c.drawImage(img, (f[0] - w) / 2, (f[1] - h) / 2, w, h);
      return paraBlob(tela, 'image/jpeg', 0.9).then(function (b) {
        blobAtual = b;
        textoPeso.textContent = f[0] + '×' + f[1] + ' · JPEG · ' + peso(b.size);
        var arq = new File([b], 'formi-art.jpg', { type: 'image/jpeg' });
        compartilhar.hidden = !(navigator.canShare && navigator.canShare({ files: [arq] }));
      });
    }

    function copiar() {
      var t = legenda.value;
      if (navigator.clipboard && window.isSecureContext) return navigator.clipboard.writeText(t);
      legenda.select();
      document.execCommand('copy');
      return Promise.resolve();
    }

    function abrir(botao) {
      atual = botao;
      legenda.value = botao.dataset.legenda || '';
      legenda.dispatchEvent(new Event('input'));
      img = null;
      textoPeso.textContent = 'Preparando…';
      janela.showModal();
      carregarImagem(botao.dataset.src).then(function (i) {
        img = i;
        // Escolhe o formato que mais se parece com a foto
        var r = i.naturalWidth / i.naturalHeight;
        var formato = r < 0.9 ? '4:5' : r < 1.4 ? '1:1' : '1.91:1';
        $('input[name="ig_formato"][value="' + formato + '"]', janela).checked = true;
        return montar();
      }).catch(function (e) { textoPeso.textContent = e.message; });
    }

    $$('[data-instagram]').forEach(function (b) {
      b.addEventListener('click', function () { abrir(b); });
      if (b.hasAttribute('data-abrir-agora')) setTimeout(function () { abrir(b); }, 200);
    });
    $$('input[name="ig_formato"], input[name="ig_encaixe"]', janela).forEach(function (r) { r.addEventListener('change', montar); });
    $('[data-fechar]', janela).addEventListener('click', function () { janela.close(); });

    $('[data-ig-copiar]', janela).addEventListener('click', function (e) {
      var b = e.currentTarget;
      copiar().then(function () { b.textContent = 'Legenda copiada'; setTimeout(function () { b.textContent = 'Copiar legenda'; }, 2000); });
    });
    $('[data-ig-baixar]', janela).addEventListener('click', function () {
      if (!blobAtual) return;
      var a = document.createElement('a');
      a.href = URL.createObjectURL(blobAtual);
      a.download = 'formi-art-instagram.jpg';
      document.body.appendChild(a);
      a.click();
      setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
    });
    compartilhar.addEventListener('click', function () {
      if (!blobAtual) return;
      var arq = new File([blobAtual], 'formi-art.jpg', { type: 'image/jpeg' });
      copiar().catch(function () {}).then(function () {
        return navigator.share({ files: [arq], text: legenda.value });
      }).catch(function () {});
    });
    if (postar) postar.addEventListener('click', function () {
      if (!blobAtual || !atual) return;
      var form = $('[data-form-instagram]');
      form.querySelector('[name="id"]').value = atual.dataset.instagram;
      form.querySelector('[name="legenda"]').value = legenda.value;
      if (!colocarNoCampo(form.querySelector('[name="ig"]'), blobAtual, 'instagram')) { alert('Atualize o navegador para postar daqui.'); return; }
      postar.disabled = true;
      postar.textContent = 'Postando… pode levar alguns segundos';
      form.requestSubmit();
    });
    $('[data-ig-marcar]', janela).addEventListener('click', function () {
      if (!atual) return;
      var form = $('[data-form-instagram-marcar]');
      form.querySelector('[name="id"]').value = atual.dataset.instagram;
      form.querySelector('[name="legenda"]').value = legenda.value;
      form.requestSubmit();
    });
  })();

  // ---------- Contador de caracteres das legendas ----------
  $$('textarea[data-contador]').forEach(function (t) {
    var s = document.createElement('small');
    s.className = 'contador';
    t.insertAdjacentElement('afterend', s);
    function contar() {
      var n = t.value.length, tags = (t.value.match(/#[\p{L}\p{N}_]+/gu) || []).length;
      s.textContent = n + ' / ' + t.maxLength + (tags ? ' · ' + tags + ' hashtag' + (tags > 1 ? 's' : '') + (tags > 30 ? ' (o Instagram aceita até 30)' : '') : '');
    }
    t.addEventListener('input', contar);
    contar();
  });
})();
