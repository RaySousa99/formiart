/* =========================================================
   DADOS DO SITE — obras da galeria e perguntas frequentes.
   Hoje ficam aqui; no futuro o painel de controle vai
   preencher estes mesmos campos (mesmo formato).
   ========================================================= */
window.FORMI_DADOS = {
  // categoria: 'rodape' | 'ripado' | 'vinilico' | 'boiserie'
  // foto: caminho em assets/img/ (deixe '' enquanto não tiver a foto)
  // video (opcional): caminho em assets/video/ (.mp4). A foto vira a capa do vídeo.
  // alta: true deixa a foto ocupando duas linhas na grade
  obras: [
    { titulo: 'Boiserie com iluminação no quarto',       categoria: 'boiserie', rotulo: 'Boiserie',      foto: 'assets/img/obra-boiserie-quarto.webp', alta: true },
    { titulo: 'Piso vinílico espinha de peixe (vídeo)',    categoria: 'vinilico', rotulo: 'Vídeo da obra', foto: 'assets/img/obra-piso-vinilico-capa.webp', video: 'assets/video/obra-piso-vinilico.mp4', alta: true },
    { titulo: 'Rodapé recortado na escada',               categoria: 'rodape',   rotulo: 'Rodapé',        foto: 'assets/img/obra-rodape-escada.webp' },
    { titulo: 'Painel de boiserie no escritório',         categoria: 'boiserie', rotulo: 'Boiserie',      foto: 'assets/img/obra-boiserie-escritorio.webp' },
    { titulo: 'Espinha de peixe no quarto',               categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-5.webp' },
    { titulo: 'Boiserie no corredor',                     categoria: 'boiserie', rotulo: 'Boiserie',      foto: 'assets/img/obra-boiserie-corredor.webp', alta: true },
    { titulo: 'Corredor em espinha de peixe',             categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-1.webp' },
    { titulo: 'Piso vinílico na sala',                    categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-2.webp' },
    { titulo: 'Quarto com vista, espinha de peixe',       categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-7.webp' },
    { titulo: 'Paginação contínua entre os ambientes',    categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-8.webp' },
    { titulo: 'Encontro do piso com o corredor',          categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-6.webp' }
  ],


  // As respostas entre [ ] precisam ser confirmadas com a Formi Art antes de publicar.
  perguntas: [
    { pergunta: 'Vocês fornecem o material ou só a instalação?', resposta: '[RESPOSTA DA FORMI ART]' },
    { pergunta: 'Trabalham com quais marcas de rodapé?', resposta: 'Trabalhamos com rodapés da Santa Luzia e de outras marcas. [CONFIRMAR OUTRAS MARCAS]' },
    { pergunta: 'Dá para colocar piso vinílico na parede e no teto?', resposta: 'Sim, a Formi Art instala piso vinílico no piso, na parede e no teto. [DETALHES DA FORMI ART]' },
    { pergunta: 'A visita para medir é cobrada?', resposta: '[RESPOSTA DA FORMI ART]' },
    { pergunta: 'Quanto tempo leva uma instalação?', resposta: '[RESPOSTA DA FORMI ART — ex.: tempo médio de um quarto]' },
    { pergunta: 'Quais regiões vocês atendem?', resposta: 'São Paulo e [REGIÕES ATENDIDAS].' },
    { pergunta: 'Quais as formas de pagamento?', resposta: '[RESPOSTA DA FORMI ART]' }
  ]
};
