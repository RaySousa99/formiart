# Segurança — o que protege o site e o painel

## Site público

| Ameaça | Proteção |
|---|---|
| Código injetado (XSS) | CSP `script-src 'self'` sem nenhum script embutido; textos entram só com `textContent`; caminhos de foto conferidos por padrão |
| Site dentro de outro site (clickjacking) | `X-Frame-Options: DENY` e `frame-ancestors 'none'` |
| Conexão interceptada | HTTPS obrigatório + HSTS (1 ano) |
| Arquivos sensíveis expostos | `.htaccess` bloqueia `app/`, arquivos ocultos, `.md`, `.sql`, `.log`, backups e qualquer `.php` fora do painel/API |
| Ataques comuns na URL | Bloqueio de `../`, `<script>`, `union select` e afins |
| Envio de arquivo malicioso | Pasta `uploads/` só serve `.webp` com nome aleatório; nenhum script executa ali |
| Rastreamento de visitantes | Fontes servidas pelo próprio site (sem Google Fonts) |
| Mudança dos arquivos do site | Manifesto assinado com a impressão digital de cada arquivo + verificação por hora com alerta por e-mail |

## Formulário de orçamento (`api/orcamento.php`)

- Só aceita POST em JSON vindo do próprio site, até 8 KB
- Campo-isca invisível e tempo mínimo de preenchimento contra robôs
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

## Testado antes de entregar

Instalação, login, bloqueio por tentativas, CSRF, origem falsa, injeção de SQL, 2FA (código errado, reuso, recuperação), cookie roubado, troca de senha derrubando sessões, upload de PHP disfarçado, foto com código escondido, XSS em títulos e pedidos, validação de contatos, API (método, origem, tamanho, robôs, limite por IP), exportação CSV e detecção de arquivos alterados e de manifesto adulterado.
