# Relatório de segurança — Site e painel Formi Art

Data: 24/12/2026. Escopo: código do repositório `RaySousa99/formiart` (site estático + painel PHP + API do formulário).

## 1. Arquitetura analisada

| Item | Encontrado |
|---|---|
| Linguagem | PHP 8.1+ puro (sem framework), HTML/CSS/JS sem bibliotecas externas (só `qrcode.js`, MIT, vendorizado) |
| Banco | MySQL (Hostinger) ou SQLite (computador local), sempre via PDO com consultas preparadas |
| Autenticação | Sessão PHP própria, 2 administradores criados pelo instalador (`painel/instalar.php`) |
| Áreas | Público (`index.html`, `api/orcamento.php`, `api/desafio.php`) · Painel (`painel/*.php`) · Privado (`app/`, fora da `public_html`) |
| Dependências de terceiros | Nenhuma via Composer/npm. Nada a atualizar além do próprio PHP |

## 2. Vulnerabilidades e lacunas encontradas na auditoria

| # | Problema | Risco | Situação |
|---|---|---|---|
| 1 | Bloqueio de login sempre de 15 min, sem crescer; sem detecção de *credential stuffing* | Médio | Corrigido |
| 2 | Sessões só no arquivo do PHP: impossível listar dispositivos, encerrar uma sessão específica ou derrubar todos numa emergência | Médio | Corrigido |
| 3 | Nenhum aviso de login em dispositivo novo | Médio | Corrigido |
| 4 | Desligar o 2FA pedia só a senha (sessão roubada + senha vazada = 2FA desligado) | Alto | Corrigido |
| 5 | Registro de atividades podia ser alterado/apagado no banco sem ninguém perceber; sem sessão e resultado | Médio | Corrigido |
| 6 | Sem backup do banco nem procedimento de restauração | Alto | Corrigido |
| 7 | Sem caminho seguro se o admin perder celular **e** códigos de recuperação | Médio | Corrigido (só pelo SSH) |
| 8 | Sem testes automatizados de segurança no projeto | — | Corrigido (118 testes) |
| 9 | Servidor local `php -S` entregava qualquer arquivo (banco, config) | Médio (só local) | Corrigido antes (`servidor-local.php`) + checagem `realpath` adicionada |
| 10 | Busca no registro: escape de `LIKE` dependia do banco | Baixo | Corrigido (escape portátil) |

## 3. Proteções que já existiam (conferidas no código e nos testes)

Argon2id com *rehash* automático · TOTP RFC 6238 (SHA1, 6 dígitos, 30 s; Google/Microsoft Authenticator) com segredo individual cifrado e anti-reuso de código · 8 códigos de recuperação com hash e uso único · mesma mensagem e mesmo tempo para usuário inexistente · CSRF por token + conferência de `Origin`/`Referer` · prova humana (cálculo assinado + sinais do navegador) em todo POST · cookies `HttpOnly`, `SameSite=Strict`, `Secure` em HTTPS, só em `/painel/` · `session.use_strict_mode` · troca do ID no login e na ativação do 2FA · expiração por inatividade (30 min) e máxima (8 h) · sessão presa ao navegador · logout por POST · troca de senha derruba as outras sessões · CSP sem scripts embutidos, HSTS, `X-Frame-Options: DENY`, `nosniff`, `Referrer-Policy`, COOP/CORP · `.htaccess` com lista branca de arquivos e só GET/HEAD/POST · uploads checados pelos bytes, recriados do zero, nome aleatório, pasta sem execução · fotos fora do site em pasta privada · pedidos de clientes cifrados · manifesto assinado contra alteração de arquivos · robôs de IA e automação barrados · no máximo 2 admins (instalador e CLI) e nenhuma tela que crie/exclua/desative admin.

## 4. Proteções implementadas nesta etapa

| Proteção | Classificação |
|---|---|
| Bloqueio progressivo: 15 → 30 → 60 → 120 min… até 24 h (por conta, por IP e no 2FA) | IMPLEMENTADA E TESTADA |
| *Credential stuffing*: mesmo IP errando 4 usuários diferentes em 1 h é bloqueado | IMPLEMENTADA E TESTADA |
| Sessões guardadas no servidor (token com hash, dispositivo, IP, último uso) e conferidas a cada página | IMPLEMENTADA E TESTADA |
| Logout invalida a sessão no servidor (cookie antigo não funciona mais) | IMPLEMENTADA E TESTADA |
| Cookie usado em outro navegador: acesso negado e a sessão é encerrada | IMPLEMENTADA E TESTADA |
| Encerrar uma sessão específica (de qualquer um dos dois admins) | IMPLEMENTADA E TESTADA |
| Encerrar as próprias outras sessões (com senha) | IMPLEMENTADA E TESTADA |
| Emergência: encerrar TODAS as sessões dos dois admins (senha + digitar ENCERRAR) | IMPLEMENTADA E TESTADA |
| Detecção de dispositivo novo (cookie próprio, só hash no banco) + registro | IMPLEMENTADA E TESTADA |
| Desligar 2FA exige senha **e** código do app (ou de recuperação) | IMPLEMENTADA E TESTADA |
| Registro com sessão (`S12`), resultado (ok/negado/falha), quem, IP e horário | IMPLEMENTADA E TESTADA |
| Registro à prova de adulteração (corrente HMAC-SHA256 + selo do fim) com aviso na central | IMPLEMENTADA E TESTADA |
| Central de segurança: contas, sessões, dispositivos, filtros por admin/tipo/busca | IMPLEMENTADA E TESTADA |
| Backup cifrado (banco + fotos) por Cron e por download com senha; restauração só pelo terminal, com backup prévio automático | IMPLEMENTADA E TESTADA |
| Backup adulterado ou com outra chave é recusado | IMPLEMENTADA E TESTADA |
| Recuperação sem celular nem códigos: `bin/redefinir-2fa.php` (só SSH, registrado e alertado) | IMPLEMENTADA E TESTADA |
| Reautenticação para operações críticas: aprovar arquivos, emergência, backup, teste de e-mail, encerrar sessões, planilha de clientes, Instagram, troca de senha, 2FA | IMPLEMENTADA E TESTADA |
| Alertas por e-mail: bloqueio, dispositivo novo, código 2FA errado após senha certa, senha trocada, 2FA desligado/redefinido, recuperação usada, sessão encerrada por outro admin, emergência, backup restaurado, arquivos alterados | IMPLEMENTADA, MAS NÃO TESTADA EM PRODUÇÃO · DEPENDENTE DE CONFIGURAÇÃO EXTERNA (`email_alertas` + `mail()` da Hostinger). O botão "Enviar e-mail de teste" mostra se o servidor aceitou |
| HTTPS obrigatório, HSTS e cookie `Secure` | IMPLEMENTADA, MAS NÃO TESTADA EM PRODUÇÃO (dependem do SSL da Hostinger) |
| Regras do `.htaccess` (lista branca, métodos, robôs) | IMPLEMENTADA, MAS NÃO TESTADA EM PRODUÇÃO (o mesmo comportamento foi testado com `servidor-local.php`) |

## 5. Itens por vulnerabilidade pedida

| Ameaça | Como está coberta |
|---|---|
| SQL Injection | PDO preparado em 100% das consultas; nomes de tabela só de listas fixas; testado com `' OR '1'='1` |
| XSS | Saída escapada (`e()`), CSP `script-src 'self'`, site usa só `textContent`; testado |
| CSRF | Token + origem + prova humana; testado (sem token, outra origem, prova repetida) |
| SSRF | Única chamada externa é ao `graph.facebook.com` com caminho validado por regex; nenhuma URL vem do usuário |
| Path Traversal | Nomes de foto validados por regex `[a-f0-9]{32}`; servidor local confere `realpath`; testado com `../` |
| IDOR / Broken Access Control | Todas as páginas chamam `exigirLogin()`; recursos são compartilhados pelos dois admins com permissão total; foto privada só por login; testado |
| Clickjacking | `X-Frame-Options: DENY` + `frame-ancestors 'none'` |
| Session Hijacking | Sessão no servidor, presa ao navegador, `HttpOnly`/`Secure`/`Strict`, rotação de ID; testado |
| Brute Force | Bloqueio progressivo por conta/IP/2FA + prova humana + espera fixa no login; testado |
| Mass Assignment | Cada formulário lê só os campos esperados; testado enviando `id`, `usuario_id` e `usuario` extras |
| Open Redirect | `redirecionar()` só aceita `pagina.php?...#ancora` interna; nenhum parâmetro de retorno vindo do usuário |
| RCE | Sem `eval`, `exec`, `system` nem `unserialize` no código web; uploads recriados e sem execução; testado com PHP disfarçado de JPEG |
| Exposição de informações | Erros escondidos em produção (`ambiente => producao`), `X-Powered-By` removido, API devolve só `{"ok":…}`; testado |
| CORS | Nenhum cabeçalho `Access-Control-Allow-*`: só o próprio site usa a API (navegadores bloqueiam outros sites); a API ainda confere a origem |

## 6. Arquivos

**Criados:** `app/src/Backup.php`, `app/bin/backup.php`, `app/bin/restaurar.php`, `app/bin/redefinir-2fa.php`, `testes/seguranca.php`, `RELATORIO-SEGURANCA.md`.

**Modificados:** `app/src/Autenticacao.php` (sessões no servidor, dispositivos, bloqueio progressivo, stuffing), `app/src/Registro.php` (corrente assinada, filtros, alertas), `app/src/Banco.php` (migração v3, `colunas()`), `app/sql/sqlite.sql` e `app/sql/mysql.sql`, `painel/seguranca.php` (central), `painel/conta.php` (2FA só sai com código), `painel/login.php` (mensagens), `painel/assets/painel.css`, `servidor-local.php`, `PUBLICAR-HOSTINGER.md`.

**Instalador e contas:** não foram alterados. As duas contas continuam iguais (testado: senha de um admin não muda com campos extras enviados pelo outro; nenhuma rota cria um 3º).

**Dependências adicionadas:** nenhuma.

## 7. Alterações no banco (migração automática "v3")

Roda sozinha na primeira página do painel depois da atualização (testado a partir das versões 1 e 2):
- `registro`: colunas `sessao`, `resultado`, `assinatura` (linhas antigas assinadas na migração).
- Tabelas novas: `sessoes`, `dispositivos`.
- `ajustes`: `registro_selo` e `esquema = 3`.

## 8. Testes executados

| Ferramenta | Resultado |
|---|---|
| `php testes/seguranca.php` (118 testes por HTTP de verdade: instalador, rotas, login, 2FA, bloqueios, CSRF, sessões, emergência, permissões, upload, API, registro, backup, recuperação) | **118/118 passaram** |
| Playwright (navegador real: fotos, editor, Instagram, perguntas, pedidos, site), atualizando de uma instalação antiga | **33/33 passaram** |
| Semgrep (regras `p/php`, `p/javascript`, `p/secrets`) | 6 avisos `tainted-filename` em `painel/foto.php` e `servidor-local.php`; analisados: falsos positivos (o nome é validado por regex `[a-f0-9]{32}` e, no servidor local, por `realpath`) |
| detect-secrets (Yelp) | 1 aviso em `Totp.php`: é o alfabeto Base32, não um segredo |
| Histórico do Git | Nenhum `config.php`, banco ou chave já foi enviado ao GitHub |
| OWASP ZAP | **Não executado aqui**: este ambiente não consegue baixar o ZAP. Rode no seu computador depois de publicar (comando no `PUBLICAR-HOSTINGER.md`) |
| Trivy | **Não executado aqui** (download bloqueado neste ambiente). Como o projeto não tem dependências de terceiros, o ganho seria só a checagem de segredos/configuração, já coberta pelo detect-secrets e pelo Semgrep |

## 9. O que depende de você ou da Hostinger

1. `config.php` de produção: `ambiente => producao`, `https_obrigatorio => true`, `email_alertas` preenchido, permissão 600, **cópia guardada fora do servidor**.
2. SSL ativo no domínio (HTTPS, HSTS e cookie `Secure` dependem disso).
3. Tarefas Cron: `bin/verificar-integridade.php` (a cada hora) e `bin/backup.php` (diário).
4. MySQL remoto desligado; senha do banco longa e exclusiva.
5. `disable_functions` com `exec, shell_exec, system, passthru, proc_open, popen` (hPanel › PHP). O painel não usa nenhuma delas.
6. Ativar o 2FA nas duas contas do painel, na Hostinger e no GitHub.
7. Depois de publicar: abrir Painel › Segurança e conferir "Servidor" verde, "Registro íntegro" e o e-mail de teste; rodar o OWASP ZAP.

## 10. Não implementado, com justificativa

| Item | Motivo |
|---|---|
| Antivírus nos uploads | Não existe ClamAV na hospedagem compartilhada da Hostinger. A proteção real usada é recriar a imagem do zero (GD) e servir só WebP com nome aleatório, numa pasta que não executa nada: um arquivo malicioso não sobrevive à recriação |
| Firewall / portas | Hospedagem compartilhada: a Hostinger controla o firewall e as portas; não há acesso para configurar |
| Segredos em variáveis de ambiente | A Hostinger compartilhada não oferece variáveis de ambiente para o PHP de forma confiável. O `config.php` fica fora da pasta pública, com permissão 600, ignorado pelo Git (o painel também aceita `FORMI_APP` por variável de ambiente se um dia houver) |
| Notificação por outro canal (WhatsApp/SMS) | Exigiria serviço pago externo; os alertas usam o e-mail do próprio servidor |
| Cargos/níveis de permissão | Pedido explícito: só 2 admins com permissão total |
