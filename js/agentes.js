/* =========================================================
   WEBMCP — ferramentas de CONSULTA para assistentes de IA
   que rodam no navegador do visitante (ex.: Chrome com WebMCP).

   Só leitura: listam serviços, obras, perguntas e o contato.
   Nenhuma ferramenta envia formulário, grava dados ou acessa
   o painel — o pedido de orçamento continua sendo feito pela
   pessoa, no WhatsApp ou no formulário do site.
   ========================================================= */
(function () {
  'use strict';

  var mc = (typeof document !== 'undefined' && document.modelContext) ||
           (typeof navigator !== 'undefined' && navigator.modelContext);
  if (!mc || typeof mc.registerTool !== 'function') return; // navegador sem WebMCP: nada a fazer

  var SITE = location.origin + '/';
  var SERVICOS = [
    { id: 'rodape', nome: 'Rodapés', pagina: 'rodapes.html', resumo: 'Rodapés da Santa Luzia e de outras marcas, várias alturas e acabamentos, cantos em 45° e emendas discretas.' },
    { id: 'roda-teto', nome: 'Roda-teto', pagina: 'roda-teto.html', resumo: 'Molduras de teto que fecham o ambiente e escondem imperfeições entre parede e forro.' },
    { id: 'ripado', nome: 'Ripados', pagina: 'ripados.html', resumo: 'Painéis ripados para TV, cabeceira, hall e fachadas internas.' },
    { id: 'vinilico', nome: 'Piso vinílico e laminado', pagina: 'piso-vinilico.html', resumo: 'Vinílico no piso, parede e teto (inclusive espinha de peixe) e laminado com manta e rodapé combinando.' },
    { id: 'boiserie', nome: 'Boiseries', pagina: 'boiseries.html', resumo: 'Molduras clássicas na parede, desenhadas na proporção do ambiente.' }
  ];
  var CATEGORIAS = ['rodape', 'ripado', 'vinilico', 'boiserie'];

  function dados() { return window.FORMI_DADOS || {}; }
  function cfg() { return window.FORMI_CONFIG || {}; }
  function texto(v, max) { return String(v == null ? '' : v).replace(/\s+/g, ' ').trim().slice(0, max || 500); }
  function resposta(obj) { return { content: [{ type: 'text', text: JSON.stringify(obj) }] }; }

  var ferramentas = [
    {
      name: 'listar_servicos',
      description: 'Lista os serviços de instalação da Formi Art (São Paulo e região), com um resumo e o endereço da página de cada um.',
      inputSchema: { type: 'object', properties: {} },
      annotations: { readOnlyHint: true },
      execute: function () {
        return resposta({
          empresa: 'Formi Art',
          regiao: 'São Paulo e região',
          servicos: SERVICOS.map(function (s) { return { nome: s.nome, resumo: s.resumo, pagina: SITE + s.pagina }; })
        });
      }
    },
    {
      name: 'listar_obras',
      description: 'Lista obras já feitas pela Formi Art (título, tipo de serviço e foto). Pode filtrar por categoria: rodape, ripado, vinilico ou boiserie.',
      inputSchema: {
        type: 'object',
        properties: {
          categoria: { type: 'string', enum: CATEGORIAS, description: 'Tipo de serviço (opcional).' },
          limite: { type: 'integer', minimum: 1, maximum: 50, description: 'Quantas obras devolver (padrão 12).' }
        }
      },
      annotations: { readOnlyHint: true },
      execute: function (entrada) {
        entrada = entrada || {};
        var cat = CATEGORIAS.indexOf(entrada.categoria) !== -1 ? entrada.categoria : '';
        var limite = Math.max(1, Math.min(50, parseInt(entrada.limite, 10) || 12));
        var obras = (dados().obras || []).filter(function (o) {
          return o && CATEGORIAS.indexOf(o.categoria) !== -1 && (!cat || o.categoria === cat);
        }).slice(0, limite).map(function (o) {
          return { titulo: texto(o.titulo, 120), categoria: o.categoria, foto: new URL(o.foto, SITE).href, video: o.video ? new URL(o.video, SITE).href : undefined };
        });
        return resposta({ total: obras.length, obras: obras, todas_as_obras: SITE + 'obras.html' });
      }
    },
    {
      name: 'perguntas_frequentes',
      description: 'Devolve as perguntas frequentes da Formi Art com as respostas (material, visita, prazo, regiões atendidas, pagamento).',
      inputSchema: { type: 'object', properties: {} },
      annotations: { readOnlyHint: true },
      execute: function () {
        var lista = (dados().perguntas || []).slice(0, 40).map(function (p) {
          return { pergunta: texto(p.pergunta, 200), resposta: texto(p.resposta, 800) };
        });
        return resposta({ perguntas: lista });
      }
    },
    {
      name: 'contato_para_orcamento',
      description: 'Devolve como pedir orçamento à Formi Art: link do WhatsApp (já com uma mensagem pronta), Instagram e região atendida. Não envia nada: quem manda a mensagem é a pessoa.',
      inputSchema: {
        type: 'object',
        properties: {
          servico: { type: 'string', description: 'Serviço de interesse (opcional), ex.: rodapé, boiserie.' },
          mensagem: { type: 'string', description: 'Detalhes para já irem na mensagem (opcional), ex.: bairro e metragem.' }
        }
      },
      annotations: { readOnlyHint: true },
      execute: function (entrada) {
        entrada = entrada || {};
        var c = cfg();
        var partes = [c.mensagemPadrao || 'Olá, Formi Art! Vi o site e queria um orçamento.'];
        if (entrada.servico) partes.push('Serviço: ' + texto(entrada.servico, 80) + '.');
        if (entrada.mensagem) partes.push(texto(entrada.mensagem, 500));
        var numero = String(c.whatsapp || '').replace(/\D/g, '');
        return resposta({
          whatsapp: numero ? 'https://wa.me/' + numero + '?text=' + encodeURIComponent(partes.join(' ')) : null,
          whatsapp_exibicao: c.whatsappExibicao || null,
          instagram: c.instagram ? 'https://www.instagram.com/' + c.instagram + '/' : null,
          regiao: 'São Paulo e região',
          formulario: SITE + '#contato',
          aviso: 'Valores e prazos são combinados no orçamento.'
        });
      }
    }
  ];

  ferramentas.forEach(function (f) {
    try {
      var r = mc.registerTool(f);
      if (r && typeof r.catch === 'function') r.catch(function () {});
    } catch (e) { /* versão do navegador sem suporte a alguma opção: ignora */ }
  });
})();
