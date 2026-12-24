# Formi Art — landing page

Landing page da **Formi Art** (instalações especiais: rodapés Santa Luzia e outras marcas, roda-teto, ripados, piso vinílico no piso, parede e teto, laminados e boiseries).
Instagram: [@formi_art](https://www.instagram.com/formi_art/)

Desenvolvido por [Ray Sousa](https://raysousa.com.br/).

**Ver o site:** https://raysousa99.github.io/formiart/

![Landing page da Formi Art no computador e no celular](assets/preview/capa.webp)

| Serviços e antes/depois | No celular |
|---|---|
| ![Grade de serviços e comparador de antes e depois](assets/preview/secoes.webp) | ![Menu e serviços no celular](assets/preview/mobile.webp) |

![Logo animada, versões da logo e ícones do site](assets/preview/logo.webp)

## Destaques

- Visual claro com o laranja da marca, régua animada e serviços em grade de tamanhos variados
- Logo animada em SVG (selo e horizontal) com abertura na primeira visita e ícones para aba, iPhone e Android
- Comparador de antes e depois que funciona com mouse, dedo e teclado
- Galeria com filtros e perguntas frequentes vindos de `js/dados.js` (prontos para o painel de controle)
- Formulário de orçamento que abre o WhatsApp com a mensagem pronta
- Responsivo, acessível pelo teclado e respeita "reduzir movimento"

## Painel de controle

O site tem um painel em `/painel/` (PHP 8.1+ e MySQL, pensado para a Hostinger) para a Formi Art cuidar sozinha de:

- **Pedidos de orçamento** enviados pelo formulário (status, responder no WhatsApp, exportar planilha)
- **Obras e fotos** da galeria e do **antes e depois** (fotos tratadas e convertidas automaticamente)
- **Perguntas frequentes**
- **Textos e contatos** (WhatsApp, Instagram, região, textos do topo)
- **Segurança**: registro de atividades e alerta se algum arquivo do site for alterado

O painel publica um `conteudo.json` que o site lê; se o banco cair, o site continua no ar.

- Como publicar: [PUBLICAR-HOSTINGER.md](PUBLICAR-HOSTINGER.md)
- O que protege o site e o painel: [SEGURANCA.md](SEGURANCA.md)

## Como abrir

Site estático: HTML, CSS e JavaScript puros. Abra `index.html` ou use o **Live Server** no VS Code.

## Estrutura

```
formiart/
├── index.html            ← página (cada parte marcada com ===== NOME =====)
├── .htaccess             ← HTTPS, cabeçalhos de segurança, CSP e bloqueios
├── app/                  ← núcleo PRIVADO do painel (vai FORA da public_html)
│   ├── bootstrap.php, config.exemplo.php
│   ├── src/              ← Banco, Seguranca, Humano (robôs e IAs), Autenticacao, Totp, Fotos, Instagram, Ajustes, Conteudo, Integridade, Registro
│   ├── dados/fotos/      ← fotos originais (PRIVADAS; só vão para o site as que estão em uso)
│   ├── sql/              ← tabelas (MySQL e SQLite para testes)
│   └── bin/              ← comandos: criar-admin, gerar-manifesto, verificar-integridade, trancar-arquivos, backup, restaurar, redefinir-2fa
├── painel/               ← telas do painel (login, resumo, pedidos, fotos, perguntas, textos, segurança, conta)
│   ├── foto.php          ← mostra fotos privadas só para quem está logado
│   └── assets/fotos.js   ← prévia, conversão para WebP, editor de fotos e Instagram
├── servidor-local.php    ← servidor seguro para testar no computador (bloqueia app/ e arquivos internos)
├── testes/seguranca.php  ← 118 testes automáticos de segurança: php testes/seguranca.php
├── RELATORIO-SEGURANCA.md ← auditoria, proteções e resultados dos testes
├── api/orcamento.php     ← recebe o formulário do site (só pessoas)
├── api/desafio.php       ← entrega a prova humana do formulário
├── robots.txt, ai.txt    ← proíbem robôs de IA (também bloqueados no .htaccess)
├── .user.ini             ← PHP endurecido (erros escondidos, limites de envio)
├── uploads/obras/        ← fotos enviadas pelo painel (só .webp, nada executa)
├── css/
│   ├── fontes.css        ← fontes servidas pelo próprio site
│   ├── base.css          ← cores da marca, fontes, botões (mude as cores em :root)
│   ├── animacoes.css     ← entrada, revelar ao rolar, selo girando, pulso
│   ├── header.css        ← cabeçalho e menu (computador / tablet / celular)
│   ├── hero.css          ← topo com selo "Instalações especiais"
│   ├── regua.css         ← faixa laranja em forma de régua
│   ├── servicos.css      ← grade bento de serviços
│   ├── antes-depois.css  ← comparador arrastável
│   ├── galeria.css       ← obras com filtros
│   ├── processo.css      ← como funciona
│   ├── faq.css           ← perguntas frequentes
│   ├── contato.css       ← canais + formulário
│   ├── footer.css        ← rodapé
│   └── whatsapp.css      ← botão flutuante
├── js/
│   ├── inicio.js         ← roda antes da página aparecer
│   ├── conteudo.js       ← lê o conteudo.json publicado pelo painel
│   ├── humano.js         ← prova humana (barra robôs e IAs nos formulários)
│   ├── config.js         ← WhatsApp e mensagem padrão
│   ├── dados.js          ← obras da galeria e perguntas (o painel vai editar isto)
│   ├── menu.js           ← menu do celular/tablet
│   ├── galeria.js        ← monta a galeria e os filtros
│   ├── faq.js            ← monta as perguntas
│   ├── antes-depois.js   ← comparador
│   ├── animacoes.js      ← revelar ao rolar
│   └── contato.js        ← chips e formulário → WhatsApp
├── site.webmanifest      ← nome e ícones quando salvam o site na tela do celular
└── assets/
    ├── img/              ← fotos
    ├── preview/          ← imagens de apresentação deste README
    ├── logo/
    │   ├── selo-animado.svg        ← selo redondo animado (abertura e topo)
    │   ├── selo.svg                ← selo parado (para impressão, posts)
    │   ├── logo-animada.svg        ← logo horizontal animada (fundo claro)
    │   ├── logo-animada-branca.svg ← logo horizontal animada (fundo escuro)
    │   ├── logo.svg                ← logo horizontal parada (fundo claro)
    │   └── logo-branca.svg         ← logo horizontal parada (fundo escuro)
    └── icons/
        ├── favicon.svg / favicon.ico / favicon-32.png ← ícone da aba
        ├── apple-touch-icon.png    ← ícone no iPhone
        ├── icon-192.png / icon-512.png ← ícones do Android
        └── icone.svg               ← ícone grande com régua
```

## Logo animada

As logos são SVG com as letras convertidas em desenho (não dependem de fonte instalada) e animação em CSS dentro do próprio arquivo:

- **Selo:** o fundo aparece, as marcações da régua acendem uma a uma, o anel "INSTALAÇÕES ESPECIAIS • FORMI ART" entra girando e continua girando devagar, as letras de "Formi" sobem uma por uma, "Art" é escrito da esquerda para a direita, o traço laranja se desenha e um brilho passa por "Formi" a cada 6 s.
- **Horizontal (cabeçalho):** mesmas entradas de letras, "Art" e traço.
- Quem ativa "reduzir movimento" no aparelho vê a logo parada.

A **abertura** (`css/abertura.css` e `js/abertura.js`) mostra o selo animado por ~2 s só na primeira visita de cada sessão; um clique ou tecla pula.

## Pensando no painel de controle

Tudo o que a Formi Art vai querer trocar sozinha (obras da galeria e perguntas frequentes) está em `js/dados.js`, num formato simples de lista. Quando o painel existir, ele só precisa gerar esse mesmo formato (ou servir um JSON igual) e o site continua funcionando sem mudar o HTML.

## O que falta

- Fotos: topo (`hero.jpg`), antes/depois (`antes-1.jpg`, `depois-1.jpg`) e obras da galeria (preencha `foto:` em `js/dados.js`)
- Respostas das perguntas marcadas com `[ ]` em `js/dados.js`
- Região atendida (`[REGIÃO]` no `index.html`)
- Logo oficial em PNG/SVG, se quiserem trocar o logo em texto

## Testar no computador

Na pasta do projeto:

```
php -S localhost:8000 servidor-local.php
```

Abra `http://localhost:8000/painel/`. Use sempre o `servidor-local.php`: o `php -S` sozinho entrega qualquer arquivo da pasta, inclusive o banco e as fotos privadas em `app/`.

Extensões recomendadas no `php.ini` (tire o `;` da frente): `extension=sodium`, `extension=gd`, `extension=curl`, `extension=openssl`, `extension=pdo_sqlite`. Sem `sodium` o painel usa outra criptografia segura; sem `gd` aceita só fotos convertidas pelo editor do painel. Painel › Segurança mostra o que está ligado.

## Painel: fotos

- **Enviar foto:** mostra a prévia, converte para WebP leve no navegador (mostra o peso antes e depois) e deixa escolher entre **editar** (corte com formatos prontos, girar, espelhar, brilho, contraste, saturação, temperatura e sombras) ou **usar como está**.
- **Fotos postadas:** todas as fotos, com filtros, onde cada uma aparece, editar dados, reeditar a imagem, destacar, tirar do site, mudar a ordem e excluir.
- **Lugares do site:** escolha a foto do topo, do fundo de cada bloco de serviço e do antes e depois.
- **Instagram:** prepara a foto no formato certo (4:5, 1:1 ou 1,91:1) com a legenda. Com a conta conectada (API oficial da Meta), posta direto; sem conexão, abre o app no celular, baixa a foto e copia a legenda.
