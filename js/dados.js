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
    { titulo: 'Boiserie no home office', categoria: 'boiserie', rotulo: 'Boiserie', foto: 'assets/img/obra-boiserie-home-office.webp', alta: true },
    { titulo: 'Piso vinílico espinha de peixe', categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-espinha-sala.webp' },
    { titulo: 'Rodapé acompanhando pilar curvo', categoria: 'rodape', rotulo: 'Rodapé', foto: 'assets/img/obra-rodape-pilar-curvo.webp' },
    { titulo: 'Piso vinílico espinha de peixe (vídeo)', categoria: 'vinilico', rotulo: 'Vídeo da obra', foto: 'assets/img/obra-piso-vinilico-capa.webp', video: 'assets/video/obra-piso-vinilico.mp4', alta: true },
    { titulo: 'Rodapé em parede curva', categoria: 'rodape', rotulo: 'Rodapé', foto: 'assets/img/obra-rodape-curvo.webp' },
    { titulo: 'Ripado com prateleiras no estande Santa Luzia', categoria: 'ripado', rotulo: 'Ripado', foto: 'assets/img/obra-ripado-santa-luzia.webp', alta: true },
    { titulo: 'Espinha de peixe em tom claro', categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-espinha-claro.webp' },
    { titulo: 'Boiserie em parede inteira', categoria: 'boiserie', rotulo: 'Boiserie', foto: 'assets/img/obra-boiserie-parede-inteira.webp', alta: true },
    { titulo: 'Rodapé com canto arredondado', categoria: 'rodape', rotulo: 'Rodapé', foto: 'assets/img/obra-rodape-canto-arredondado.webp' },
    { titulo: 'Instalação de vinílico espinha de peixe', categoria: 'vinilico', rotulo: 'Em andamento', foto: 'assets/img/obra-vinilico-instalacao.webp', alta: true },
    { titulo: 'Rodapé alto com acabamento perfeito', categoria: 'rodape', rotulo: 'Rodapé', foto: 'assets/img/obra-rodape-alto.webp' },
    { titulo: 'Boiserie com ornamentos e roda-teto', categoria: 'boiserie', rotulo: 'Boiserie', foto: 'assets/img/obra-boiserie-ornamentos.webp', alta: true },
    { titulo: 'Estande Santa Luzia em feira', categoria: 'ripado', rotulo: 'Estande', foto: 'assets/img/obra-estande-santa-luzia.webp' },
    { titulo: 'Rodapé com papel de parede', categoria: 'rodape', rotulo: 'Rodapé', foto: 'assets/img/obra-rodape-papel-de-parede.webp', alta: true },
    { titulo: 'Corredor em espinha de peixe', categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-corredor.webp', alta: true },
    { titulo: 'Boiserie em sala comercial', categoria: 'boiserie', rotulo: 'Boiserie', foto: 'assets/img/obra-boiserie-sala-reuniao.webp' },
    { titulo: 'Rodapé na escada com degraus de madeira', categoria: 'rodape', rotulo: 'Rodapé', foto: 'assets/img/obra-rodape-escada-madeira.webp' },
    { titulo: 'Ripado e espelho no estande Santa Luzia', categoria: 'ripado', rotulo: 'Ripado', foto: 'assets/img/obra-ripado-hall-santa-luzia.webp', alta: true },
    { titulo: 'Boiserie com iluminação no quarto', categoria: 'boiserie', rotulo: 'Boiserie', foto: 'assets/img/obra-boiserie-quarto.webp' },
    { titulo: 'Ambiente do estande Santa Luzia', categoria: 'ripado', rotulo: 'Estande', foto: 'assets/img/obra-estande-santa-luzia-2.webp' },
    { titulo: 'Boiserie no hall', categoria: 'boiserie', rotulo: 'Boiserie', foto: 'assets/img/obra-boiserie-hall.webp', alta: true },
    { titulo: 'Rodapé recortado na escada', categoria: 'rodape', rotulo: 'Rodapé', foto: 'assets/img/obra-rodape-escada.webp' },
    { titulo: 'Espinha de peixe no quarto', categoria: 'vinilico', rotulo: 'Piso vinílico', foto: 'assets/img/obra-vinilico-5.webp' }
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
