# Publicar na Hostinger com segurança

Guia passo a passo para colocar o site e o painel da Formi Art no ar.

## 0. Antes de tudo (contas)

- [ ] Ative a **verificação em duas etapas na Hostinger** (hPanel › Perfil › Segurança).
- [ ] Ative a **verificação em duas etapas no GitHub**.
- [ ] Use senhas diferentes para Hostinger, banco de dados e painel.

## 1. Banco de dados

1. hPanel › **Bancos de dados MySQL** › criar banco e usuário.
2. Anote nome do banco, usuário e senha (senha longa, gerada pela Hostinger).
3. **Acesso remoto ao MySQL desligado** (hPanel › Bancos de dados › MySQL remoto: nenhum IP liberado). O banco só aceita conexão do próprio servidor.
4. O usuário do banco só precisa de: `SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX`. Na Hostinger ele recebe todas as permissões do próprio banco (e só dele); se o plano deixar escolher, marque só essas.
5. PHP: hPanel › **Configuração do PHP** › versão **8.1 ou mais nova**, com as extensões `pdo_mysql`, `gd`, `sodium`, `fileinfo` e `mbstring` ligadas.

## 2. Onde cada pasta vai

```
/home/SEU_USUARIO/domains/SEU-DOMINIO/
├── formiart-app/        ← SÓ a parte privada: config.php e dados/ (FORA da public_html)
└── public_html/         ← o repositório inteiro (deploy do GitHub), inclusive app/ com o código
```

- **`formiart-app/`** guarda os segredos: `config.php` (senha do banco, chave) e `dados/` (fotos originais, backups, registro, trava da instalação). Fica fora da `public_html`, onde nenhum navegador chega, e o deploy do GitHub nunca mexe nela.
- **`public_html/app/`** é o código do painel. O deploy atualiza essa pasta sozinho e o `.htaccess` bloqueia qualquer acesso a ela pelo navegador.
- O painel acha as duas sozinho: usa o código de `public_html/app` e, se existir `formiart-app/config.php`, a parte privada de lá.
- Instalações antigas podiam ter cópias de `src/`, `sql/`, `bin/` e `bootstrap.php` dentro da `formiart-app`. Elas não são mais usadas e podem ser apagadas (deixe só `config.php` e `dados/`).

Não envie para o servidor: `README.md`, `PUBLICAR-HOSTINGER.md`, `SEGURANCA.md`, `RELATORIO-SEGURANCA.md`, `testes/`, `servidor-local.php`, `assets/preview/`, `.gitignore`.

## 3. Configuração

**Antes de tudo, ligue o SSL (cadeado):** hPanel › Segurança › SSL › instale o certificado grátis do domínio e ative **Forçar HTTPS**. O site já força HTTPS sozinho em várias camadas: o `.htaccess` redireciona `http://` para `https://` (301), envia o cabeçalho HSTS (o navegador passa a usar só HTTPS por 2 anos) e a CSP traz `upgrade-insecure-requests`; o painel em PHP também redireciona; e, se o site for aberto num servidor sem `.htaccess` (GitHub Pages, por exemplo), o `js/inicio.js` faz o redirecionamento. Sem certificado instalado, o redirecionamento leva a um erro de segurança, então instale o SSL primeiro.

1. Acesse `https://SEU-DOMINIO/painel/instalar.php`. Sem `config.php`, ele mostra uma **chave** e um **token** novos.
2. No Gerenciador de Arquivos, crie a pasta `formiart-app` (ao lado da `public_html`), copie `public_html/app/config.exemplo.php` para `formiart-app/config.php` e preencha:
   - dados do banco (passo 1)
   - `chave_app` e `token_instalacao` (gerados agora)
   - `pasta_site` → `'/home/SEU_USUARIO/public_html'`
   - `email_alertas` → e-mail que recebe os alertas de segurança (depois teste em Painel › Segurança › "Enviar e-mail de teste")
   - `ambiente` → `'producao'` (esconde erros do visitante) e `https_obrigatorio` → `true`
   - **Guarde uma cópia do `config.php` fora do servidor** (gerenciador de senhas): sem a `chave_app`, nem os backups nem o 2FA podem ser lidos.
3. Permissão do `config.php`: **600** (ou 640).

## 4. Instalar

1. Recarregue `painel/instalar.php`, digite o token e crie as duas contas (dono da Formi Art e Ray).
2. Ao terminar, o `painel/instalar.php` **se apaga sozinho** (só no servidor, com `ambiente => producao`). Se um deploy do GitHub trouxer o arquivo de volta, ele se apaga de novo na primeira visita e responde "não encontrado".
3. Entre no painel e ative a **verificação em duas etapas** nas duas contas (Minha conta).

## 5. Proteção contra mudança de arquivos

1. hPanel › **Tarefas Cron** › nova tarefa a cada hora:
   ```
   php /home/SEU_USUARIO/domains/SEU-DOMINIO/public_html/app/bin/verificar-integridade.php
   ```
   Se algum arquivo do site mudar sem você publicar, chega e-mail e o painel mostra o alerta.
2. **Tranque os arquivos** (ninguém edita, troca nem apaga, nem por uma falha no site). No Terminal SSH:
   ```
   php ~/domains/SEU-DOMINIO/public_html/app/bin/trancar-arquivos.php
   ```
   Continuam liberados só `conteudo.json` e `uploads/obras/`, que o painel usa.
3. Para **você** atualizar o site: destranque, envie os arquivos, tranque de novo e aprove os arquivos em **Painel › Segurança** (pede sua senha):
   ```
   php ~/domains/SEU-DOMINIO/public_html/app/bin/trancar-arquivos.php --destrancar
   # ...envie os arquivos novos...
   php ~/domains/SEU-DOMINIO/public_html/app/bin/trancar-arquivos.php
   ```
4. hPanel › **Avançado › Configuração do PHP**: em *disable_functions* coloque `exec,shell_exec,system,passthru,proc_open,popen,pcntl_exec` (o painel não usa nenhuma delas).

## 5a. Backup automático

hPanel › **Tarefas Cron** › nova tarefa **1 vez por dia** (madrugada):
```
php /home/SEU_USUARIO/domains/SEU-DOMINIO/public_html/app/bin/backup.php
```
Guarda os 14 backups mais recentes, cifrados, em `formiart-app/dados/backups/`. De vez em quando, baixe um em **Painel › Segurança › Baixar backup cifrado** e guarde fora do servidor.

**Restaurar** (só pelo Terminal SSH; faz backup do estado atual antes):
```
php ~/domains/SEU-DOMINIO/public_html/app/bin/restaurar.php ~/domains/SEU-DOMINIO/formiart-app/dados/backups/backup-AAAAMMDD-HHMMSS-xxxxxx.formi
```

**Perdeu o celular e os códigos de recuperação?** Pelo Terminal SSH:
```
php ~/domains/SEU-DOMINIO/public_html/app/bin/redefinir-2fa.php usuario
```
Entre só com a senha e ative o 2FA de novo.

## 5b. Instagram (opcional)

No painel, **Fotos › Instagram**: cole o ID da conta profissional, o token de longa duração e o endereço do site com https. O passo a passo está na própria tela. O token vence em cerca de 60 dias.

## 6. Conferir

- [ ] `http://` redireciona para `https://`
- [ ] `https://SEU-DOMINIO/app/` e `https://SEU-DOMINIO/README.md` dão **acesso negado**
- [ ] `https://SEU-DOMINIO/uploads/obras/` dá **acesso negado** (sem lista de arquivos)
- [ ] `https://SEU-DOMINIO/assets/fonts/LICENCA.txt` e `https://SEU-DOMINIO/.user.ini` dão **acesso negado** (lista branca funcionando)
- [ ] `https://SEU-DOMINIO/robots.txt` abre e lista os robôs de IA
- [ ] Robô de IA barrado: em https://reqbin.com ou no terminal, `curl -A "GPTBot" https://SEU-DOMINIO/` → **403**
- [ ] Ninguém apaga pela internet: `curl -X DELETE https://SEU-DOMINIO/index.html` → **405**
- [ ] Teste os cabeçalhos em https://securityheaders.com (meta: nota **A**)
- [ ] Envie um orçamento de teste pelo site e veja se aparece em **Painel › Pedidos**
- [ ] Hostinger › **Backups**: confirme que estão ligados (diários)
- [ ] Painel › Segurança: "Servidor" todo verde, "Registro íntegro", e-mail de teste recebido
- [ ] Varredura com o OWASP ZAP (no seu computador, com Docker): `docker run -t ghcr.io/zaproxy/zaproxy:stable zap-baseline.py -t https://SEU-DOMINIO/`

## Se perder o acesso

- **Esqueceu a senha:** pelo SSH, `php domains/SEU-DOMINIO/public_html/app/bin/criar-admin.php usuario "Nome"` cria uma senha nova.
- **Perdeu o celular do 2FA:** entre com um dos códigos de recuperação. Sem códigos, use o comando acima e depois desative/ative o 2FA de novo.
