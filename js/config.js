/* =========================================================
   CONFIGURAÇÃO — contatos da Formi Art
   ========================================================= */
window.FORMI_CONFIG = {
  // Só números, com 55 + DDD (o número da bio do Instagram)
  whatsapp: '5511976756998',

  // Como o número aparece escrito no site
  whatsappExibicao: '(11) 97675-6998',

  // Mensagem do botão flutuante e do "Perguntar no WhatsApp"
  // Instagram (sem @)
  instagram: 'formi_art',

  mensagemPadrao: 'Olá, Formi Art! Vi o site e queria um orçamento.',

  // Medição dos anúncios. Vazio = desligado (nenhum script de fora é carregado
  // e o aviso de cookies não aparece). Preencha com os IDs das contas:
  medicao: {
    googleAds: '',        // ex.: 'AW-123456789'          (Google Ads › Ferramentas › Conversões)
    ga4: '',              // ex.: 'G-ABC123XYZ'           (Google Analytics, opcional)
    metaPixel: '',        // ex.: '123456789012345'       (Meta › Gerenciador de Eventos)
    conversoes: {
      whatsapp: '',       // ex.: 'AW-123456789/AbCdEfGh' (conversão "Clique no WhatsApp")
      formulario: ''      // ex.: 'AW-123456789/IjKlMnOp' (conversão "Pedido de orçamento")
    }
  }
};
