<?php
/* =========================================================
   TESTES AUTOMÁTICOS DE SEGURANÇA DO PAINEL

   Uso (na pasta do projeto):
     php testes/seguranca.php

   O que faz: copia o projeto para uma pasta temporária, cria um
   banco SQLite de teste, sobe um servidor local e ataca o painel
   de verdade por HTTP (como um navegador ou um robô fariam).
   Não toca no seu banco nem nas suas fotos.
   Precisa do PHP com pdo_sqlite. Sai com código 1 se algo falhar.
   ========================================================= */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$ORIGEM = dirname(__DIR__);
$TMP = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'formiart-teste-' . bin2hex(random_bytes(4));
$PORTA = random_int(18100, 18900);
$BASE = "http://127.0.0.1:$PORTA";
$UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
$SENHA1 = 'Tq8#vLm2-Rx9pZ!w4Kd';
$SENHA2 = 'Hn4$wQz7-Lp2xV!m9Tc';
$falhas = 0;
$total = 0;

function ok(string $nome, bool $passou, string $extra = ''): void
{
    global $falhas, $total;
    $total++;
    if (!$passou) $falhas++;
    echo ($passou ? "  \033[32mOK\033[0m    " : "  \033[31mFALHOU\033[0m ") . $nome . ($extra !== '' && !$passou ? " — $extra" : '') . PHP_EOL;
}
function secao(string $t): void { echo PHP_EOL . "== $t ==" . PHP_EOL; }

// ---------- Cópia do projeto ----------
function copiar(string $de, string $para, string $rel = ''): void
{
    @mkdir($para, 0777, true);
    foreach (scandir($de) ?: [] as $nome) {
        if ($nome === '.' || $nome === '..') continue;
        $r = ltrim($rel . '/' . $nome, '/');
        if (preg_match('#^(\.git$|app/config\.php$|app/dados/(?!\.htaccess$|\.gitkeep$|\.gitignore$)|conteudo\.json$|uploads/(obras|instagram)/[^.]|testes$)#', $r)) continue;
        is_dir("$de/$nome") ? copiar("$de/$nome", "$para/$nome", $r) : copy("$de/$nome", "$para/$nome");
    }
}
function apagarPasta(string $p): void
{
    foreach (scandir($p) ?: [] as $n) {
        if ($n === '.' || $n === '..') continue;
        is_dir("$p/$n") && !is_link("$p/$n") ? apagarPasta("$p/$n") : @unlink("$p/$n");
    }
    @rmdir($p);
}
copiar($ORIGEM, $TMP);
$CHAVE = base64_encode(random_bytes(32));
// Banco do teste: SQLite por padrão. Com FORMI_TESTE_MYSQL="host;banco;usuario;senha" roda no MySQL/MariaDB
// (o mesmo banco da Hostinger) — o banco indicado é APAGADO e recriado.
$BANCO_TESTE = ['driver' => 'sqlite', 'sqlite' => "$TMP/app/dados/dev.sqlite"];
if (getenv('FORMI_TESTE_MYSQL')) {
    [$h, $n, $u, $s] = explode(';', (string) getenv('FORMI_TESTE_MYSQL')) + ['', '', '', ''];
    $pdoTeste = new PDO("mysql:host=$h;dbname=$n;charset=utf8mb4", $u, $s);
    $pdoTeste->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdoTeste->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t) $pdoTeste->exec('DROP TABLE `' . $t . '`');
    $pdoTeste = null;
    $BANCO_TESTE = ['driver' => 'mysql', 'host' => $h, 'nome' => $n, 'usuario' => $u, 'senha' => $s, 'sqlite' => "$TMP/app/dados/dev.sqlite"];
    echo "Banco do teste: MySQL ($n)\n";
}
$TOKEN = bin2hex(random_bytes(12));
file_put_contents("$TMP/app/config.php", "<?php\nreturn " . var_export([
    'ambiente' => 'desenvolvimento',
    'banco' => $BANCO_TESTE,
    'chave_app' => $CHAVE, 'token_instalacao' => $TOKEN, 'pasta_site' => $TMP,
    'https_obrigatorio' => false, 'sessao_minutos_parado' => 30, 'sessao_horas_max' => 8,
    'bloquear_automacao' => true, 'email_alertas' => '',
], true) . ";\n");

// ---------- Servidor ----------
$proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$PORTA", 'servidor-local.php'], [0 => ['pipe', 'r'], 1 => ['file', "$TMP/servidor.log", 'a'], 2 => ['file', "$TMP/servidor.log", 'a']], $pipes, $TMP);
if (!is_resource($proc)) { fwrite(STDERR, "Não foi possível iniciar o servidor de teste (proc_open).\n"); exit(2); }
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $PORTA); $i++) usleep(100000);
register_shutdown_function(function () use ($proc, $TMP) {
    @proc_terminate($proc);
    if (!getenv('FORMI_MANTER_TESTE')) apagarPasta($TMP); // apaga a pasta temporária
});

// ---------- Cliente HTTP com cookies ----------
final class Navegador
{
    public array $cookies = [];
    public array $setCookies = [];
    public function __construct(public string $ua) {}

    public function req(string $metodo, string $url, $corpo = null, array $extra = []): array
    {
        global $BASE;
        $cab = ['User-Agent: ' . $this->ua];
        if ($this->cookies) $cab[] = 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies));
        if (is_array($corpo)) { $corpo = http_build_query($corpo); $cab[] = 'Content-Type: application/x-www-form-urlencoded'; }
        if ($metodo === 'POST' && !preg_grep('/^Origin:/i', $extra)) $cab[] = 'Origin: ' . $BASE;
        $cab = array_merge($cab, $extra);
        $ctx = stream_context_create(['http' => ['method' => $metodo, 'header' => implode("\r\n", $cab), 'content' => (string) $corpo, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 30]]);
        $html = (string) @file_get_contents($BASE . $url, false, $ctx);
        $hs = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
        $status = 0;
        $this->setCookies = [];
        foreach ($hs as $h) {
            if (preg_match('#^HTTP/\S+ (\d{3})#', $h, $m)) $status = (int) $m[1];
            if (stripos($h, 'Set-Cookie:') === 0) {
                $this->setCookies[] = $h;
                [$par] = explode(';', trim(substr($h, 11)), 2);
                [$k, $v] = array_pad(explode('=', $par, 2), 2, '');
                if ($v === '' || $v === 'deleted' || stripos($h, 'expires=Thu, 01 Jan 1970') !== false || preg_match('/Max-Age=0\b/i', $h)) unset($this->cookies[$k]);
                else $this->cookies[$k] = $v;
            }
        }
        $local = '';
        foreach ($hs as $h) if (stripos($h, 'Location:') === 0) $local = trim(substr($h, 9));
        return ['status' => $status, 'html' => $html, 'cabecalhos' => $hs, 'local' => $local];
    }

    /** Abre a página, acha o formulário da ação, resolve a prova humana e envia. */
    public function enviar(string $pagina, array $campos, ?string $acao = null, ?string $paginaPost = null): array
    {
        $r = $this->req('GET', $pagina);
        $form = formulario($r['html'], $acao);
        $dados = array_merge($form, $campos);
        return $this->req('POST', $paginaPost ?? $pagina, $dados);
    }
}

function formulario(string $html, ?string $acao): array
{
    foreach (preg_split('/<form\b/i', $html) as $i => $parte) {
        if ($i === 0 || !str_contains($parte, 'name="csrf"')) continue;
        if ($acao !== null && !preg_match('/name="(acao|etapa)" value="' . preg_quote($acao, '/') . '"/', $parte)) continue;
        preg_match('/name="csrf" value="([^"]+)"/', $parte, $c);
        preg_match('/name="prova_desafio" value="([^"]+)"/', $parte, $d);
        $campos = ['csrf' => $c[1] ?? '', 'prova_desafio' => $d[1] ?? '', 'prova_sinais' => json_encode(['w' => 0, 'i' => 3, 't' => 5000])];
        if ($acao !== null) $campos[str_contains($parte, 'name="etapa"') ? 'etapa' : 'acao'] = $acao;
        $campos['prova_nonce'] = $campos['prova_desafio'] ? resolverProva($campos['prova_desafio']) : '';
        return $campos;
    }
    return ['csrf' => '', 'prova_desafio' => '', 'prova_nonce' => '', 'prova_sinais' => ''];
}

function resolverProva(string $desafio): string
{
    $j = json_decode(base64_decode(strtr(explode('.', $desafio)[0], '-_', '+/')), true);
    for ($n = 0; ; $n++) {
        $h = hash('sha256', $j['s'] . ':' . $n, true);
        $b = $j['d'];
        $ok = true;
        for ($i = 0; $i < intdiv($b, 8); $i++) if ($h[$i] !== "\0") { $ok = false; break; }
        if ($ok && $b % 8 && (ord($h[intdiv($b, 8)]) >> (8 - $b % 8)) !== 0) $ok = false;
        if ($ok) return (string) $n;
    }
}

/** Roda código PHP dentro da cópia de teste (acesso direto ao banco, como um invasor com o banco). */
function php(string $codigo): string
{
    global $TMP;
    $arq = "$TMP/app/dados/t" . bin2hex(random_bytes(4)) . '.php';
    file_put_contents($arq, "<?php require '" . addslashes("$TMP/app/bootstrap.php") . "';\n" . $codigo);
    $saida = (string) shell_exec_seguro([PHP_BINARY, $arq]);
    @unlink($arq);
    return trim($saida);
}
function shell_exec_seguro(array $cmd, array $env = []): string
{
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $env ? array_merge(getenv(), $env) : null);
    $out = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    proc_close($p);
    return $out;
}
function sql(string $q): string { return php('echo json_encode(Banco::todos(' . var_export($q, true) . '));'); }
function limparTentativas(): void { php("Banco::q('DELETE FROM tentativas');"); }
function totp(string $segredo, int $desloc = 0): string { return php('echo Totp::codigo(' . var_export($segredo, true) . ', intdiv(time(), 30) + ' . $desloc . ');'); }

function entrar(Navegador $n, string $usuario, string $senha): array
{
    return $n->enviar('/painel/login.php', ['usuario' => $usuario, 'senha' => $senha], 'senha');
}

echo "Testes de segurança — servidor de teste em $BASE" . PHP_EOL;

// =========================================================
secao('Arquivos privados e robôs');
$a = new Navegador($UA);
foreach (['/app/config.php', '/app/bootstrap.php', '/painel/_inicio.php', '/README.md', '/servidor-local.php', '/.htaccess', '/app/sql/mysql.sql'] as $p) {
    ok("Bloqueia $p", $a->req('GET', $p)['status'] === 403);
}
ok('Bloqueia PUT', $a->req('PUT', '/index.html', 'x')['status'] === 405);
ok('Bloqueia DELETE no painel', $a->req('DELETE', '/painel/index.php')['status'] === 405);
ok('Robô de IA (GPTBot) barrado no painel', (new Navegador('GPTBot/1.2'))->req('GET', '/painel/login.php')['status'] === 403);
ok('Programa de automação (curl) barrado', (new Navegador('curl/8.4'))->req('GET', '/painel/login.php')['status'] === 403);
ok('Site público abre', $a->req('GET', '/index.html')['status'] === 200);

// =========================================================
secao('Instalador');
$r = $a->enviar('/painel/instalar.php', ['token' => 'errado', 'nome1' => 'Ray', 'usuario1' => 'ray', 'senha1' => $SENHA1, 'nome2' => 'Irmão', 'usuario2' => 'irmao', 'senha2' => $SENHA2]);
ok('Token errado não instala', str_contains($r['html'], 'Token de instalação incorreto'));
limparTentativas();
$r = $a->enviar('/painel/instalar.php', ['token' => $TOKEN, 'nome1' => 'Ray', 'usuario1' => 'ray', 'senha1' => $SENHA1, 'nome2' => 'Irmão', 'usuario2' => 'irmao', 'senha2' => $SENHA2]);
ok('Instalação cria as 2 contas', php("echo Banco::valor('SELECT COUNT(*) FROM usuarios');") === '2', strip_tags(substr($r['html'], 0, 300)));
ok('Instalador se tranca depois de usado', $a->req('GET', '/painel/instalar.php')['status'] === 404);
ok('Banco de dados não pode ser baixado', $a->req('GET', '/app/dados/dev.sqlite')['status'] === 403);
$hash = php("echo Banco::valor('SELECT senha_hash FROM usuarios WHERE usuario = ?', ['ray']);");
ok('Senha guardada com Argon2id', str_starts_with($hash, '$argon2id$'), substr($hash, 0, 12));

// =========================================================
secao('Rotas protegidas');
$anon = new Navegador($UA);
foreach (['/painel/index.php', '/painel/pedidos.php', '/painel/fotos.php', '/painel/perguntas.php', '/painel/textos.php', '/painel/seguranca.php', '/painel/conta.php', '/painel/foto.php?f=' . str_repeat('a', 32)] as $p) {
    $r = $anon->req('GET', $p);
    ok("Sem login, $p manda para o login", $r['status'] === 302 && str_contains($r['local'], 'login.php'));
}
$r = $anon->req('POST', '/painel/perguntas.php', ['acao' => 'nova', 'pergunta' => 'x', 'resposta' => 'y']);
ok('POST sem login e sem token é recusado', $r['status'] === 403 || ($r['status'] === 302 && str_contains($r['local'], 'login')));

// =========================================================
secao('Login');
limparTentativas();
$r = entrar($a, 'ray', 'senha-errada-123');
ok('Senha errada recusada', str_contains($r['html'], 'Usuário ou senha incorretos'));
$r2 = entrar($a, 'naoexiste', 'senha-errada-123');
ok('Usuário inexistente tem a MESMA mensagem', str_contains($r2['html'], 'Usuário ou senha incorretos'));
$antes = $a->cookies['formi_painel'] ?? '';
$r = entrar($a, 'ray', $SENHA1);
ok('Login correto entra', $r['status'] === 303 && str_contains($r['local'], 'index.php'));
ok('ID da sessão trocado no login', ($a->cookies['formi_painel'] ?? '') !== '' && ($a->cookies['formi_painel'] ?? '') !== $antes);
$cookie = implode(' ', array_filter($a->setCookies, fn($c) => str_contains($c, 'formi_painel=')));
ok('Cookie de sessão HttpOnly', stripos($cookie, 'HttpOnly') !== false);
ok('Cookie de sessão SameSite=Strict', stripos($cookie, 'SameSite=Strict') !== false);
ok('Cookie de sessão só no /painel/', stripos($cookie, 'path=/painel/') !== false);
ok('Login registrado com sessão e IP', (bool) preg_match('/"acao":"login".*"sessao":"S\d+"/', sql("SELECT acao, sessao, ip FROM registro WHERE acao = 'login' ORDER BY id DESC LIMIT 1")));
ok('Primeiro acesso registra dispositivo novo', str_contains(sql("SELECT acao FROM registro WHERE acao = 'novo_dispositivo'"), 'novo_dispositivo'));
$r = $a->req('GET', '/painel/index.php');
ok('Painel abre logado', $r['status'] === 200 && str_contains($r['html'], 'Ray'));
foreach (['Content-Security-Policy: default-src', 'X-Frame-Options: DENY', 'X-Content-Type-Options: nosniff', 'Referrer-Policy: same-origin'] as $h) {
    ok("Cabeçalho $h", (bool) array_filter($r['cabecalhos'], fn($x) => stripos($x, $h) === 0));
}

// =========================================================
secao('CSRF, origem e prova humana');
$f = formulario($a->req('GET', '/painel/perguntas.php')['html'], 'nova');
$r = $a->req('POST', '/painel/perguntas.php', ['acao' => 'nova', 'pergunta' => 'x', 'resposta' => 'y'] + array_diff_key($f, ['csrf' => 1]));
ok('Sem token CSRF: 403', $r['status'] === 403);
$f = formulario($a->req('GET', '/painel/perguntas.php')['html'], 'nova');
$r = $a->req('POST', '/painel/perguntas.php', $f + ['pergunta' => 'x', 'resposta' => 'y'], ['Origin: https://site-do-atacante.com']);
ok('Origem de outro site: 403', $r['status'] === 403);
$f = formulario($a->req('GET', '/painel/perguntas.php')['html'], 'nova');
$r = $a->req('POST', '/painel/perguntas.php', ['prova_nonce' => '1'] + $f + ['pergunta' => 'x', 'resposta' => 'y']);
ok('Prova humana errada: 403', $r['status'] === 403);
$f = formulario($a->req('GET', '/painel/perguntas.php')['html'], 'nova');
$r = $a->req('POST', '/painel/perguntas.php', ['prova_sinais' => json_encode(['w' => 1, 'i' => 3, 't' => 5000])] + $f + ['pergunta' => 'x', 'resposta' => 'y']);
ok('Navegador controlado por programa: 403', $r['status'] === 403);
$f = formulario($a->req('GET', '/painel/perguntas.php')['html'], 'nova');
$a->req('POST', '/painel/perguntas.php', $f + ['pergunta' => 'Teste com <script>alert(1)</script>?', 'resposta' => 'Resposta.']);
$r = $a->req('POST', '/painel/perguntas.php', $f + ['pergunta' => 'De novo', 'resposta' => 'x']);
ok('Mesma prova não serve duas vezes', $r['status'] === 403);
$pagina = $a->req('GET', '/painel/perguntas.php')['html'];
ok('XSS sai escapado no painel', str_contains($pagina, '&lt;script&gt;') && !str_contains($pagina, '<script>alert(1)'));
ok('SQL injection não quebra o login', !str_contains(entrar(new Navegador($UA), "ray' OR '1'='1", "x' OR '1'='1")['html'], 'Olá'));

// =========================================================
secao('Verificação em duas etapas');
limparTentativas();
$a->enviar('/painel/conta.php', [], '2fa_iniciar');
$pg = $a->req('GET', '/painel/conta.php?configurar=1')['html'];
preg_match('/secret=([A-Z2-7]+)/', html_entity_decode($pg), $m);
$segredo = $m[1] ?? '';
ok('QR do app autenticador gerado (otpauth, SHA1, 6 dígitos, 30 s)', $segredo !== '' && str_contains(html_entity_decode($pg), 'otpauth://totp/'));
$r = $a->enviar('/painel/conta.php?configurar=1', ['codigo' => '000000'], '2fa_confirmar', '/painel/conta.php');
ok('Código errado não ativa', php("echo Banco::valor('SELECT totp_ativo FROM usuarios WHERE usuario = ?', ['ray']);") === '0');
$r = $a->enviar('/painel/conta.php?configurar=1', ['codigo' => totp($segredo)], '2fa_confirmar', '/painel/conta.php');
preg_match_all('/<code>([0-9A-F]{5}-[0-9A-F]{5})<\/code>/', $r['html'], $cods);
ok('2FA ativado com 8 códigos de recuperação', php("echo Banco::valor('SELECT totp_ativo FROM usuarios WHERE usuario = ?', ['ray']);") === '1' && count($cods[1]) === 8);
$guardado = php("echo Banco::valor('SELECT totp_segredo FROM usuarios WHERE usuario = ?', ['ray']);");
ok('Segredo do 2FA guardado cifrado', $guardado !== '' && !str_contains($guardado, $segredo));
ok('Segredo de cada admin é separado (irmão sem 2FA)', php("echo Banco::valor('SELECT COUNT(*) FROM usuarios WHERE totp_segredo IS NOT NULL');") === '1');

$f = formulario($a->req('GET', '/painel/conta.php')['html'], '2fa_desativar');
$r = $a->req('POST', '/painel/conta.php', $f + ['senha_atual' => $SENHA1, 'codigo' => '123456']);
ok('Desligar 2FA só com a senha é recusado', php("echo Banco::valor('SELECT totp_ativo FROM usuarios WHERE usuario = ?', ['ray']);") === '1');

$cookieVelho = $a->cookies['formi_painel'];
$a->enviar('/painel/index.php', [], null, '/painel/sair.php');
$velho = new Navegador($UA);
$velho->cookies = ['formi_painel' => $cookieVelho];
$r = $velho->req('GET', '/painel/index.php');
ok('Depois de sair, o cookie antigo não funciona mais', $r['status'] === 302);

limparTentativas();
$r = entrar($a, 'ray', $SENHA1);
ok('Com 2FA, a senha certa pede o código', str_contains($r['html'], 'Verificação em duas etapas'));
$r = $a->enviar('/painel/login.php', ['codigo' => '111111'], '2fa');
ok('Código 2FA errado recusado', str_contains($r['html'], 'Código incorreto'));
sleep(1);
$codigoUsado = totp($segredo, 1);
$r = $a->enviar('/painel/login.php', ['codigo' => $codigoUsado], '2fa');
ok('Código 2FA certo entra', $r['status'] === 303);
$b = new Navegador($UA);
entrar($b, 'ray', $SENHA1);
$r = $b->enviar('/painel/login.php', ['codigo' => $codigoUsado], '2fa');
ok('O mesmo código 2FA não serve duas vezes', $r['status'] !== 303);
$r = $b->enviar('/painel/login.php', ['codigo' => $cods[1][0]], '2fa');
ok('Código de recuperação entra', $r['status'] === 303);
$c = new Navegador($UA);
entrar($c, 'ray', $SENHA1);
$r = $c->enviar('/painel/login.php', ['codigo' => $cods[1][0]], '2fa');
ok('Código de recuperação só serve uma vez', $r['status'] !== 303);

// =========================================================
secao('Bloqueio contra tentativa e erro');
limparTentativas();
$x = new Navegador($UA);
for ($i = 0; $i < 5; $i++) entrar($x, 'irmao', 'errada-' . $i . '-xxxxxx');
$r = entrar($x, 'irmao', $SENHA2);
ok('5 senhas erradas bloqueiam a conta (mesmo com a senha certa depois)', str_contains($r['html'], 'pausado'));
$trava1 = php("echo (strtotime(Banco::valor(\"SELECT MAX(quando) FROM tentativas WHERE chave = 'trava:u:irmao'\")) - time());");
ok('Primeiro bloqueio: ~15 min', (int) $trava1 > 800 && (int) $trava1 <= 900, $trava1);
php("Banco::q(\"UPDATE tentativas SET quando = ? WHERE chave = 'trava:u:irmao'\", [date('Y-m-d H:i:s', time() - 60)]);");
for ($i = 0; $i < 5; $i++) entrar($x, 'irmao', 'errada-b' . $i . '-xxxxxx');
$trava2 = php("echo (strtotime(Banco::valor(\"SELECT MAX(quando) FROM tentativas WHERE chave = 'trava:u:irmao'\")) - time());");
ok('Bloqueio progressivo: segundo bloqueio dobra (~30 min)', (int) $trava2 > 1700 && (int) $trava2 <= 1800, $trava2);
limparTentativas();
foreach (['joao', 'maria', 'admin', 'teste'] as $nome) entrar($x, $nome, 'senha-vazada-123');
$r = entrar($x, 'irmao', $SENHA2);
ok('Credential stuffing: IP que testa vários usuários é bloqueado', str_contains($r['html'], 'pausado'));
limparTentativas();

// =========================================================
secao('Sessões');
$i1 = new Navegador($UA);
$i2 = new Navegador('Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36');
ok('Irmão entra no computador', entrar($i1, 'irmao', $SENHA2)['status'] === 303);
ok('Irmão entra no celular', entrar($i2, 'irmao', $SENHA2)['status'] === 303);
$r = $a->req('GET', '/painel/seguranca.php');
ok('Central mostra as sessões dos dois admins', substr_count($r['html'], 'Irmão <code>S') >= 2 && str_contains($r['html'], 'Ray <code>S'));
ok('Central identifica o dispositivo', str_contains($r['html'], 'Chrome no Android'));
preg_match('/Irmão <code>S(\d+)<\/code><\/td>\s*<td>Chrome no Android/', $r['html'], $m);
$a->enviar('/painel/seguranca.php', ['sessao' => $m[1] ?? 0], 'encerrar_sessao');
ok('Encerrar uma sessão derruba só aquele dispositivo', $i2->req('GET', '/painel/index.php')['status'] === 302 && $i1->req('GET', '/painel/index.php')['status'] === 200);
$roubado = new Navegador('Mozilla/5.0 (X11; Linux x86_64) Firefox/133.0');
$roubado->cookies = $i1->cookies;
ok('Cookie roubado usado em outro navegador não funciona', $roubado->req('GET', '/painel/index.php')['status'] === 302);
ok('Sessão com cookie roubado é encerrada também para o dono', $i1->req('GET', '/painel/index.php')['status'] === 302);
entrar($i1, 'irmao', $SENHA2);
entrar($i2, 'irmao', $SENHA2);
$r = $i1->enviar('/painel/conta.php', ['senha_atual' => $SENHA2, 'senha_nova' => 'Vk7#pQ2m-Zt9wLx4Rb', 'senha_repetir' => 'Vk7#pQ2m-Zt9wLx4Rb'], 'senha');
ok('Trocar a senha mantém a sessão atual', $i1->req('GET', '/painel/index.php')['status'] === 200);
ok('Trocar a senha derruba as outras sessões', $i2->req('GET', '/painel/index.php')['status'] === 302);
$SENHA2 = 'Vk7#pQ2m-Zt9wLx4Rb';
$f = formulario($a->req('GET', '/painel/seguranca.php')['html'], 'emergencia');
$r = $a->req('POST', '/painel/seguranca.php', $f + ['senha_atual' => 'errada', 'confirmacao' => 'ENCERRAR']);
ok('Emergência com senha errada não faz nada', $i1->req('GET', '/painel/index.php')['status'] === 200);
$r = $a->enviar('/painel/seguranca.php', ['senha_atual' => $SENHA1, 'confirmacao' => 'ENCERRAR'], 'emergencia');
ok('Emergência derruba o outro admin', $i1->req('GET', '/painel/index.php')['status'] === 302);
ok('Emergência derruba quem apertou também', $a->req('GET', '/painel/index.php')['status'] === 302);
ok('Nenhuma sessão aberta depois da emergência', php("echo Banco::valor('SELECT COUNT(*) FROM sessoes WHERE encerrada_em IS NULL');") === '0');
ok('As duas contas continuam existindo', php("echo Banco::valor('SELECT COUNT(*) FROM usuarios');") === '2');

// =========================================================
secao('Permissões e acesso a recursos');
limparTentativas();
entrar($i1, 'irmao', $SENHA2);
ok('Foto com nome inválido: 404', $i1->req('GET', '/painel/foto.php?f=../../app/config')['status'] === 404);
ok('Foto que não existe: 404', $i1->req('GET', '/painel/foto.php?f=' . str_repeat('b', 32))['status'] === 404);
$r = $i1->enviar('/painel/conta.php', ['senha_atual' => $SENHA2, 'senha_nova' => 'Outra#Senha-2028abc', 'senha_repetir' => 'Outra#Senha-2028abc', 'id' => '1', 'usuario_id' => '1', 'usuario' => 'ray'], 'senha');
ok('Campos extras não mudam a conta do outro admin (mass assignment)', php("echo password_verify(" . var_export($SENHA1, true) . ", Banco::valor('SELECT senha_hash FROM usuarios WHERE usuario = ?', ['ray'])) ? 'sim' : 'nao';") === 'sim');
$SENHA2 = 'Outra#Senha-2028abc';
entrar($i1, 'irmao', $SENHA2);
ok('Não existe rota para criar admin', in_array($i1->req('GET', '/painel/usuarios.php')['status'], [403, 404], true) && $i1->req('GET', '/painel/instalar.php')['status'] === 404);
$limite = shell_exec_seguro([PHP_BINARY, "$TMP/app/bin/criar-admin.php", 'terceiro', 'Terceiro'], ['FORMI_SENHA' => 'Bq5!xTm8-Wr3zKp6Jd']);
ok('Nem pelo terminal dá para criar um 3º admin', str_contains($limite, 'no máximo 2') && php("echo Banco::valor('SELECT COUNT(*) FROM usuarios');") === '2', $limite);
$falso = "\xFF\xD8\xFF\xE0<?php system(\$_GET['c']); ?>";
$corpoUp = formulario($i1->req('GET', '/painel/fotos.php?aba=enviar')['html'], 'enviar');
$lim = '----formi' . bin2hex(random_bytes(6));
$mp = '';
foreach ($corpoUp + ['titulo' => 'x', 'categoria' => 'rodape', 'na_galeria' => '1'] as $k => $v) $mp .= "--$lim\r\nContent-Disposition: form-data; name=\"$k\"\r\n\r\n$v\r\n";
$mp .= "--$lim\r\nContent-Disposition: form-data; name=\"foto\"; filename=\"foto.jpg\"\r\nContent-Type: image/jpeg\r\n\r\n$falso\r\n--$lim--\r\n";
$i1->req('POST', '/painel/fotos.php', $mp, ['Content-Type: multipart/form-data; boundary=' . $lim]);
$achou = false;
foreach (array_merge(glob("$TMP/uploads/obras/*") ?: [], glob("$TMP/app/dados/fotos/*") ?: []) as $arq) if (str_contains((string) file_get_contents($arq), '<?php')) $achou = true;
ok('PHP disfarçado de foto é recusado e não é salvo', !$achou && php("echo Banco::valor('SELECT COUNT(*) FROM fotos');") === '0');
$f = formulario($i1->req('GET', '/painel/pedidos.php')['html'], 'exportar');
$r = $i1->req('POST', '/painel/pedidos.php', $f + ['senha_atual' => 'errada']);
ok('Planilha de clientes não baixa sem a senha', !str_contains($r['html'], 'WhatsApp;'));

// =========================================================
secao('API pública do formulário');
$api = new Navegador($UA);
ok('GET na API: 405', $api->req('GET', '/api/orcamento.php')['status'] === 405);
ok('Pedido sem prova humana: 403', $api->req('POST', '/api/orcamento.php', json_encode(['nome' => 'Ana', 'telefone' => '11999998888', 'tempo' => 9000]), ['Content-Type: application/json'])['status'] === 403);
$api->req('POST', '/api/orcamento.php', json_encode(['nome' => 'Robô', 'telefone' => '11999998888', 'site' => 'http://spam']), ['Content-Type: application/json']);
ok('Robô que preenche o campo-isca não é salvo', php("echo Banco::valor('SELECT COUNT(*) FROM pedidos');") === '0');
$des = json_decode($api->req('GET', '/api/desafio.php', null, ['Sec-Fetch-Site: same-origin'])['html'], true)['desafio'] ?? '';
$r = $api->req('POST', '/api/orcamento.php', json_encode(['nome' => 'Ana Teste', 'telefone' => '11999998888', 'local' => 'SP', 'mensagem' => 'Quero orçar', 'servicos' => ['Rodapés'], 'site' => '', 'tempo' => 9000, 'prova_desafio' => $des, 'prova_nonce' => resolverProva($des), 'prova_sinais' => json_encode(['w' => 0, 'i' => 3, 't' => 5000])]), ['Content-Type: application/json']);
ok('Pedido de pessoa é aceito', $r['status'] === 201, (string) $r['status']);
$cru = sql('SELECT nome, telefone FROM pedidos');
ok('Dados do cliente ficam cifrados no banco', !str_contains($cru, 'Ana') && str_contains($cru, 'c:'));
ok('Resposta da API não devolve dados internos', !preg_match('/ip|hash|id|sql/i', $r['html']), $r['html']);

// =========================================================
secao('Registro de atividades (auditoria)');
$todos = sql('SELECT acao, detalhe, usuario_id, sessao, resultado FROM registro');
foreach (['login', 'login_falhou', '2fa_ativado', '2fa_falhou', '2fa_desativar_negado', 'logout', 'novo_dispositivo', 'bloqueio_progressivo', 'sessao_encerrada', 'senha_trocada', 'sessoes_emergencia', 'pergunta_criada'] as $ev) {
    ok("Registra $ev", str_contains($todos, '"acao":"' . $ev . '"'));
}
ok('Registro mostra quem fez (os dois admins aparecem)', str_contains($todos, '"usuario_id":1') && str_contains($todos, '"usuario_id":2'));
ok('Registro marca o que foi negado', str_contains($todos, '"resultado":"negado"'));
$sensivel = [$SENHA1, $SENHA2, $segredo, $cods[1][1] ?? 'zzz', $TOKEN];
ok('Nenhuma senha, segredo 2FA, código ou token no registro', !array_filter($sensivel, fn($s) => str_contains($todos, $s)));
ok('Corrente de assinaturas íntegra', php('echo json_encode(Registro::verificar());') !== '' && str_contains(php('echo json_encode(Registro::verificar());'), '"ok":true'));
php("Banco::q(\"UPDATE registro SET detalhe = 'apagando rastros' WHERE acao = 'sessoes_emergencia'\");");
ok('Linha alterada direto no banco é detectada', str_contains(php('echo json_encode(Registro::verificar());'), '"ok":false'));
php("Registro::assinarAntigos();"); // não conserta: só assina linhas sem assinatura
php("Banco::q('DELETE FROM registro WHERE id = (SELECT MAX(id) FROM registro)');");
ok('Linhas apagadas do fim também são detectadas', str_contains(php('echo json_encode(Registro::verificar());'), '"ok":false'));
$r = $i1->req('GET', '/painel/seguranca.php');
ok('Central avisa que o registro foi adulterado', str_contains($r['html'], 'foi adulterado'));
ok('Central filtra por administrador', str_contains($i1->req('GET', '/painel/seguranca.php?quem=2&tipo=seguranca')['html'], 'Irmão'));

// =========================================================
secao('Backup');
$saida = shell_exec_seguro([PHP_BINARY, "$TMP/app/bin/backup.php"]);
$arquivos = glob("$TMP/app/dados/backups/*.formi") ?: [];
ok('Backup gerado na pasta privada', count($arquivos) === 1, $saida);
$conteudo = (string) @file_get_contents($arquivos[0] ?? '');
ok('Backup é cifrado (sem dados legíveis)', $conteudo !== '' && !str_contains($conteudo, 'irmao') && !str_contains($conteudo, 'Ana Teste'));
php("Banco::q('DELETE FROM perguntas');");
$r = shell_exec_seguro([PHP_BINARY, "$TMP/app/bin/restaurar.php", $arquivos[0] ?? ''], ['FORMI_CONFIRMAR' => 'RESTAURAR']);
ok('Restauração traz os dados de volta', (int) php("echo Banco::valor('SELECT COUNT(*) FROM perguntas');") >= 7, $r);
file_put_contents("$TMP/adulterado.formi", substr($conteudo, 0, -10) . 'AAAAAAAAAA');
$r = shell_exec_seguro([PHP_BINARY, "$TMP/app/bin/restaurar.php", "$TMP/adulterado.formi"], ['FORMI_CONFIRMAR' => 'RESTAURAR']);
ok('Backup adulterado é recusado', str_contains($r, 'alterado') || str_contains($r, 'outra'));
ok('Restaurar pela internet é impossível', $a->req('GET', '/app/bin/restaurar.php')['status'] === 403);

// =========================================================
secao('Recuperação de acesso');
$r = shell_exec_seguro([PHP_BINARY, "$TMP/app/bin/redefinir-2fa.php", 'ray'], ['FORMI_CONFIRMAR' => 'DESLIGAR']);
ok('Terminal do servidor desliga o 2FA de quem perdeu o celular', php("echo Banco::valor('SELECT totp_ativo FROM usuarios WHERE usuario = ?', ['ray']);") === '0', $r);
ok('Isso fica registrado', str_contains(sql("SELECT acao FROM registro WHERE acao = '2fa_redefinido_cli'"), '2fa_redefinido_cli'));

echo PHP_EOL . ($falhas ? "\033[31m$falhas de $total testes FALHARAM\033[0m" : "\033[32mTodos os $total testes passaram\033[0m") . PHP_EOL;
exit($falhas ? 1 : 0);
