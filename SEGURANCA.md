# Segurança — o que protege o site e o painel

Relatório completo da auditoria e dos testes: [RELATORIO-SEGURANCA.md](RELATORIO-SEGURANCA.md). Para testar: `php testes/seguranca.php`.

## Site público

| Ameaça | Proteção |
|---|---|
| Código injetado (XSS) | CSP `script-src 'self'` sem nenhum script embutido; textos entram só com `textContent`; caminhos de foto conferidos por padrão |
| Site dentro de outro site (clickjacking) | `X-Frame-Options: DENY` e `frame-ancestors 'none'` |
| Conexão interceptada | HTTPS obrigatório + HSTS (1 ano) |
| Arquivos sensíveis expostos | **Lista branca** no `.htaccess`: só abrem páginas, estilos, scripts, fontes, imagens, `conteudo.json` e os PHP do painel/API. Qualquer outro arquivo (config, banco, backup, README, licenças) dá "Acesso negado"; `app/` fica fora da pasta pública |
| Editar ou apagar arquivos pela internet | Só GET, HEAD e POST são aceitos (PUT, DELETE, PATCH, WebDAV → 405, no `.htaccess` e no PHP); POST só no painel e no formulário |
| Editar ou apagar arquivos no servidor | `bin/trancar-arquivos.php` deixa tudo somente leitura (444/555), menos `conteudo.json` e `uploads/obras/`. Mesmo achando uma falha, o servidor recusa gravar, trocar ou apagar |
| Ataques comuns na URL | Bloqueio de `../`, `<script>`, `union select` e afins |
| Envio de arquivo malicioso | Pasta `uploads/` só serve `.webp` com nome aleatório; nenhum script executa ali |
| Rastreamento de visitantes | Fontes servidas pelo próprio site (sem Google Fonts) |
| Mudança dos arquivos do site | Manifesto assinado com a impressão digital de cada arquivo + verificação por hora com alerta por e-mail |

## Robôs e IAs

| O quê | Como |
|---|---|
| Robôs de IA (GPTBot, ClaudeBot, PerplexityBot, CCBot, Bytespider, Google-Extended, Meta, Apple, Amazon, DeepSeek e outros) | Bloqueados no `.htaccess` (403 em tudo) e no PHP; listados também no `robots.txt` e no `ai.txt` |
| Uso do conteúdo para treinar IA | `noai, noimageai` e `tdm-reservation` (cabeçalho, meta tag e `.well-known/tdmrep.json`) |
| Programas de automação (curl, Python, Selenium, Puppeteer, Playwright, navegador sem tela) | Barrados no painel, na instalação e na API |
| Agente que se disfarça de navegador | Toda ação (instalar, entrar, salvar, excluir, pedir orçamento) exige **prova humana**: um cálculo que o navegador resolve em menos de 1 segundo, assinado, válido por 10 min e de uso único, mais sinais do navegador (sem `navigator.webdriver`, com clique ou tecla de verdade, sem pressa robótica). Recusas ficam no registro como `robo_bloqueado` |

**Limite honesto:** nenhum site do mundo consegue identificar com 100% de certeza uma IA usando o navegador normal de uma pessoa. Contra isso valem a senha forte e a verificação em duas etapas: sem o celular do dono, nenhuma IA entra no painel.

## Formulário de orçamento (`api/orcamento.php`)

- Só aceita POST em JSON vindo do próprio site, até 8 KB
- Campo-isca invisível, tempo mínimo de preenchimento e prova humana (desafio de `api/desafio.php`) contra robôs
- Limite de 5 pedidos por hora e 15 por dia por visitante
- Cada campo validado e limitado; serviços só da lista oficial
- IP guardado só como código (hash), nunca o IP real (LGPD)

## Painel

| Ameaça | Proteção |
|---|---|
| Senha descoberta | Argon2id, mínimo 12 caracteres, recusa senhas óbvias |
| Tentativa e erro | 5 erros por conta ou 20 por IP em 15 min → bloqueio, com alerta por e-mail |
| Senha vazada | Verificação em duas etapas (app autenticador), códigos de uso único, 8 códigos de recuperação |
| Sessão roubada | Cookie HttpOnly + Secure + SameSite=Strict só no `/painel/`; nova sessão a cada login; presa ao navegador; expira com 30 min parado ou 8 h no total |
| Ações forjadas (CSRF) | Token único em todo formulário + conferência da origem |
| Injeção de SQL | Consultas sempre preparadas (PDO) |
| XSS no painel | Tudo escapado na saída + CSP sem scripts embutidos |
| Foto maliciosa | Confere o tipo real, tamanho e dimensões; recria a imagem do zero (remove código escondido e GPS); salva como WebP com nome aleatório |
| Planilha maliciosa | Exportação neutraliza fórmulas (`=`, `+`, `-`, `@`) |
| Rastros | Registro de entradas, falhas e alterações, com IP e horário |
| Ações sensíveis | Trocar senha, desativar 2FA e aprovar arquivos pedem a senha de novo; trocar a senha derruba as outras sessões |
| Instalador | Exige token, cria no máximo 2 contas e se trava para sempre |

## Privacidade de fotos e clientes

| O quê | Como |
|---|---|
| Fotos que não estão no site | Ficam em `app/dados/fotos/` (fora da pasta pública). O painel mostra por `painel/foto.php`, que exige login. Só existe cópia pública enquanto a foto está em uso; tirou do site, a cópia some |
| Dados escondidos nas fotos | O navegador recria a imagem e o servidor recria de novo com GD: somem GPS, dados da câmera e qualquer código escondido |
| Dados de clientes | Nome, telefone, endereço, mensagem e anotações dos pedidos ficam **cifrados** no banco (sodium, ou AES-256-GCM, ou HMAC-SHA256 se o PHP não tiver nenhum dos dois) |
| Planilha de pedidos | Só baixa com a senha digitada de novo; fica registrado quem baixou |
| Token do Instagram | Cifrado no banco, nunca aparece na tela nem no site; trocar exige a senha |
| Foto temporária do Instagram | JPEG com nome aleatório em `uploads/instagram/`, apagado logo depois de postar |
| Testes no computador | `servidor-local.php` bloqueia `app/`, arquivos ocultos e internos, como o `.htaccess` faz na Hostinger |

## Testado antes de entregar

Instalação, login, bloqueio por tentativas, CSRF, origem falsa, injeção de SQL, 2FA (código errado, reuso, recuperação), cookie roubado, troca de senha derrubando sessões, upload de PHP disfarçado, foto com código escondido, XSS em títulos e pedidos, validação de contatos, API (método, origem, tamanho, robôs, limite por IP), exportação CSV e detecção de arquivos alterados e de manifesto adulterado. Depois: robôs de IA e automação barrados (instalação, painel, API), navegador controlado por programa recusado, prova adulterada / reutilizada / errada / sem clique recusada, PUT e DELETE recusados, arquivos trancados recusando edição, criação e exclusão.
