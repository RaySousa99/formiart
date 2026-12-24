/* =========================================================
   DADOS DO SITE — obras da galeria e perguntas frequentes.
   Hoje ficam aqui; no futuro o painel de controle vai
   preencher estes mesmos campos (mesmo formato).
   ========================================================= */
window.FORMI_DADOS = {
  // categoria: 'rodape' | 'ripado' | 'vinilico' | 'boiserie'
  // foto: caminho em assets/img/ (deixe '' enquanto não tiver a foto)
  // alta: true deixa a foto ocupando duas linhas na grade
  obras: [
    { titulo: 'Rodapé alto na sala',          categoria: 'rodape',   rotulo: 'Rodapé',        foto: '', alta: true },
    { titulo: 'Painel ripado atrás da TV',     categoria: 'ripado',   rotulo: 'Ripado',        foto: '' },
    { titulo: 'Vinílico no piso do quarto',    categoria: 'vinilico', rotulo: 'Piso vinílico', foto: '' },
    { titulo: 'Boiserie no corredor',          categoria: 'boiserie', rotulo: 'Boiserie',      foto: '', alta: true },
    { titulo: 'Roda-teto na sala de jantar',   categoria: 'rodape',   rotulo: 'Roda-teto',     foto: '' },
    { titulo: 'Vinílico na parede',            categoria: 'vinilico', rotulo: 'Parede',        foto: '' },
    { titulo: 'Cabeceira ripada',              categoria: 'ripado',   rotulo: 'Ripado',        foto: '' }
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
