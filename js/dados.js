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
    { titulo: 'Ambiente do estande Santa Luzia', categoria: 'ripado', rotulo: 'Estande', foto: 'assets/img/obra-estande-santa-luzia-2.webp' },
    { titulo: 'Boiserie no hall', categoria: 'boiserie', rotulo: 'Boiserie', foto: 'assets/img/obra-boiserie-hall.webp', alta: true },
  ],



  perguntas: [
    { pergunta: 'Vocês fornecem o material ou só a instalação?', resposta: 'Os dois jeitos. Se você já comprou o material, a gente instala. Se ainda não comprou, a Formi Art orça o material junto com a instalação e ajuda a escolher o modelo e a quantidade certa, para não sobrar nem faltar.' },
    { pergunta: 'Trabalham com quais marcas de rodapé?', resposta: 'Trabalhamos com rodapés da Santa Luzia e de outras marcas do mercado, em várias alturas e acabamentos. Se você já tem uma marca em mente, é só falar no orçamento.' },
    { pergunta: 'Dá para colocar piso vinílico na parede e no teto?', resposta: 'Dá, sim. O vinílico vai no piso, na parede e no teto, e usar o mesmo material nos três deixa o ambiente com um visual contínuo. A parede ou o teto só precisam estar firmes e nivelados, e isso a gente confere na medição.' },
    { pergunta: 'A visita para medir é cobrada?', resposta: 'Mande fotos e as medidas aproximadas pelo WhatsApp que já dá para passar uma estimativa. Se precisar da visita técnica para medir, a gente combina com você antes, já explicando como funciona.' },
    { pergunta: 'Quanto tempo leva uma instalação?', resposta: 'Depende do tamanho do ambiente e do material. Um cômodo costuma ser rápido; obras maiores, com boiserie ou vários ambientes, levam mais tempo. No orçamento você recebe o prazo combinado para a sua obra.' },
    { pergunta: 'Quais regiões vocês atendem?', resposta: 'Atendemos São Paulo e região. Se a sua obra é em outra cidade, chame no WhatsApp que a gente vê se consegue atender.' },
    { pergunta: 'Quais as formas de pagamento?', resposta: 'As formas de pagamento são combinadas no orçamento, de acordo com o tamanho da obra. É só perguntar pelo WhatsApp que a gente explica as opções.' },
    { pergunta: 'A instalação faz muita sujeira?', resposta: 'A gente protege o piso e os móveis antes de começar e deixa o ambiente limpo no final. O corte das peças é feito com cuidado para levantar o mínimo de pó.' }
  ]
};
