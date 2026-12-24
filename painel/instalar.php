<?php
/* =========================================================
   INSTALAÇÃO — roda UMA vez:
   1) sem config.php: mostra chave e token aleatórios para colar no config.php
   2) com config.php: pede o token, cria as tabelas e os 2 administradores
   3) mostra a conclusão
   Depois cria um arquivo de trava e nunca mais funciona.
   No servidor (ambiente 'producao') ele se APAGA sozinho ao terminar.
   Se um deploy do GitHub trouxer o arquivo de volta, ele se apaga
   de novo na primeira visita e responde "não encontrado".
   ========================================================= */
declare(strict_types=1);

// $app = código do painel; $privado = onde ficam config.php e dados/ (na Hostinger: formiart-app, fora da public_html)
$app = null;
foreach (array_filter([getenv('FORMI_APP') ?: null, dirname(__DIR__) . '/app', dirname(__DIR__, 2) . '/formiart-app']) as $dir) {
    if (is_dir($dir) && is_file($dir . '/config.exemplo.php')) { $app = $dir; break; }
}
$privado = $app;
foreach (array_filter([getenv('FORMI_PRIVADO') ?: null, dirname(__DIR__, 2) . '/formiart-app']) as $dir) {
    if (is_file($dir . '/config.php')) { $privado = $dir; break; }
}
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; img-src 'self' data:; font-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'; object-src 'none'");
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
header('Referrer-Policy: same-origin');
header('X-Content-Type-Options: nosniff');

// Robôs de IA e programas de automação não chegam nem ao passo 1
if ($app) {
    require_once $app . '/src/Humano.php';
    if (Humano::eRobo((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))) {
        http_response_code(403);
        exit('Acesso negado.');
    }
}

/** Apaga este arquivo, só no servidor (no computador de desenvolvimento ele fica). */
function apagarInstalador(string $app): void
{
    $cfg = is_file($app . '/config.php') ? (include $app . '/config.php') : [];
    if (is_array($cfg) && ($cfg['ambiente'] ?? 'producao') === 'producao') @unlink(__FILE__);
}

if ($privado && is_file($privado . '/dados/instalado.lock')) {
    apagarInstalador($privado);
    http_response_code(404);
    exit('Não encontrado.');
}

function h($v): string { return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }

/** Moldura da instalação: marca e passos à esquerda, conteúdo à direita. */
function moldura(int $passo, callable $conteudo): void
{
    $passos = [
        1 => ['Configuração', 'Chave secreta e banco de dados'],
        2 => ['Contas', 'Quem vai cuidar do site'],
        3 => ['Pronto', 'Painel no ar e protegido'],
    ];
    ?><!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Instalação · Painel Formi Art</title>
  <link rel="icon" href="../assets/icons/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="assets/painel.css">
  <script src="../js/humano.js" defer></script>
  <script src="assets/instalar.js" defer></script>
</head>
<body class="instalacao">
  <aside class="instalacao__lado">
    <div class="instalacao__marca">
      <img src="../assets/logo/selo-animado.svg" alt="" width="600" height="600" class="instalacao__selo">
      <p class="instalacao__eyebrow">Instalação do painel</p>
      <h1>Vamos deixar o painel da Formi Art pronto.</h1>
      <p class="instalacao__sub">Três passos, uma vez só. Depois disso o instalador se tranca sozinho.</p>
    </div>
    <ol class="trilha" aria-label="Passos da instalação">
      <?php foreach ($passos as $n => [$titulo, $desc]):
          $estado = $n < $passo ? 'feito' : ($n === $passo ? 'atual' : 'proximo'); ?>
        <li class="trilha__passo trilha__passo--<?= $estado ?>"<?= $n === $passo ? ' aria-current="step"' : '' ?>>
          <span class="trilha__num" aria-hidden="true"><?php if ($estado === 'feito'): ?><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12l5 5L20 7"/></svg><?php else: ?><?= $n ?><?php endif; ?></span>
          <span><strong><?= h($titulo) ?></strong><small><?= h($desc) ?></small></span>
        </li>
      <?php endforeach; ?>
    </ol>
    <ul class="selos-seguranca">
      <li>Senhas criptografadas (Argon2id)</li>
      <li>Verificação em duas etapas</li>
      <li>Instalador se tranca depois de usado</li>
    </ul>
  </aside>
  <main class="instalacao__principal" id="conteudo">
    <div class="instalacao__caixa">
      <?php $conteudo(); ?>
    </div>
  </main>
</body>
</html>
<?php
}

function campoSenha(string $nome, string $rotulo, string $usuarioCampo = ''): void
{
    ?>
    <div class="campo campo--senha">
      <label for="<?= h($nome) ?>"><?= h($rotulo) ?></label>
      <div class="senha">
        <input type="password" id="<?= h($nome) ?>" name="<?= h($nome) ?>" minlength="12" maxlength="200" autocomplete="new-password" data-forca<?= $usuarioCampo ? ' data-usuario="' . h($usuarioCampo) . '"' : '' ?> aria-describedby="<?= h($nome) ?>-forca">
        <button type="button" class="senha__olho" data-mostrar="<?= h($nome) ?>" aria-label="Mostrar senha" aria-pressed="false">
          <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
        </button>
      </div>
      <div class="forca" id="<?= h($nome) ?>-forca" aria-live="polite">
        <span class="forca__barra"><i></i></span>
        <span class="forca__texto">Mínimo de 12 caracteres</span>
      </div>
    </div>
    <?php
}

// ---------------- Passo 1: ainda sem config.php ----------------
if (!$app || !is_file($privado . '/config.php')) {
    $chave = base64_encode(random_bytes(32));
    $token = bin2hex(random_bytes(24));
    moldura(1, function () use ($chave, $token) { ?>
      <p class="passo-rotulo">Passo 1 de 3</p>
      <h2>Crie o arquivo de configuração</h2>
      <p class="instalacao__texto">Na pasta privada do app, copie <code>config.exemplo.php</code> para <code>config.php</code>. Depois cole estes dois valores, gerados agora só para você:</p>

      <div class="segredo">
        <label for="chave">chave_app <small>criptografa o 2FA. Nunca troque depois de instalar.</small></label>
        <div class="segredo__linha">
          <input id="chave" type="text" readonly value="<?= h($chave) ?>" spellcheck="false">
          <button type="button" class="botao botao--linha botao--copiar" data-copiar="chave">Copiar</button>
        </div>
      </div>
      <div class="segredo">
        <label for="token">token_instalacao <small>usado só para liberar esta instalação.</small></label>
        <div class="segredo__linha">
          <input id="token" type="text" readonly value="<?= h($token) ?>" spellcheck="false">
          <button type="button" class="botao botao--linha botao--copiar" data-copiar="token">Copiar</button>
        </div>
      </div>

      <ol class="checklist">
        <li><span>Preencha também os dados do <strong>banco de dados</strong> e a <code>pasta_site</code>.</span></li>
        <li><span>Salve o <code>config.php</code> (na Hostinger, com permissão <strong>600</strong>).</span></li>
        <li><span>Recarregue esta página para ir ao passo 2.</span></li>
      </ol>
      <a class="botao botao--laranja botao--grande" href="instalar.php">Já salvei, continuar</a>
      <p class="dica">Recarregar esta página gera valores novos. Copie os dois de uma vez.</p>
    <?php });
    exit;
}

// ---------------- Passos 2 e 3 ----------------
require $app . '/bootstrap.php';
Humano::bloquearRobos();
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) { http_response_code(405); exit('Método não permitido.'); }
Seguranca::cabecalhosPainel();

// Já existem administradores (ex.: uma instalação que parou no meio): tranca e some
try {
    if ((int) Banco::valor('SELECT COUNT(*) FROM usuarios') > 0) {
        if (!is_file(FORMI_APP . '/dados/instalado.lock')) {
            file_put_contents(FORMI_APP . '/dados/instalado.lock', date('c'));
            Registro::acao('instalacao', 'Instalador trancado: o painel já tinha administradores');
        }
        apagarInstalador(FORMI_APP);
        http_response_code(404);
        exit('Não encontrado.');
    }
} catch (Throwable $e) {
    // tabela ainda não existe: instalação nova, segue normalmente
}

Autenticacao::iniciarSessao();

$erros = [];
$feito = false;
$antigo = ['nome1' => '', 'usuario1' => '', 'nome2' => '', 'usuario2' => ''];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    // Tabelas primeiro: a prova humana usa a tabela de tentativas
    try {
        Banco::instalarEsquema();
    } catch (Throwable $e) {
        error_log('Instalação: ' . $e->getMessage());
        $erros[] = 'Não foi possível conectar ou criar as tabelas. Confira os dados do banco no config.php.';
    }
    if (!$erros) Seguranca::exigirPostSeguro();
    foreach ($antigo as $k => $_) $antigo[$k] = Seguranca::texto($_POST[$k] ?? '', 80);
    $chaveLimite = 'instalar:' . Seguranca::ip();
    if (!$erros && Seguranca::contarTentativas($chaveLimite, 30) >= 5) $erros[] = 'Muitas tentativas. Espere 30 minutos.';
    if (!$erros && !hash_equals((string) cfg('token_instalacao'), (string) ($_POST['token'] ?? ''))) {
        Seguranca::registrarTentativa($chaveLimite);
        $erros[] = 'Token de instalação incorreto. Ele está no config.php, em token_instalacao.';
    }
    if (!$erros && (int) Banco::valor('SELECT COUNT(*) FROM usuarios') > 0) $erros[] = 'O painel já tem administradores.';

    $contas = [];
    if (!$erros) {
        foreach ([1, 2] as $n) {
            $usuario = mb_strtolower(Seguranca::texto($_POST["usuario$n"] ?? '', 40));
            $nome = Seguranca::texto($_POST["nome$n"] ?? '', 80);
            $senha = (string) ($_POST["senha$n"] ?? '');
            if ($n === 2 && $usuario === '' && $nome === '' && $senha === '') continue;
            $quem = $n === 1 ? 'Conta do dono' : 'Conta de suporte';
            if (!preg_match('/^[a-z0-9._-]{3,40}$/', $usuario)) $erros[] = "$quem: o usuário precisa ter de 3 a 40 letras minúsculas, números, ponto, _ ou -.";
            if ($nome === '') $erros[] = "$quem: informe o nome.";
            if ($p = Seguranca::problemaSenha($senha, $usuario)) $erros[] = "$quem: $p";
            $contas[] = [$nome, $usuario, $senha];
        }
        if (count($contas) === 2 && $contas[0][1] === $contas[1][1]) $erros[] = 'As duas contas precisam ter usuários diferentes.';
    }

    if (!$erros) {
        foreach ($contas as [$nome, $usuario, $senha]) {
            Banco::q('INSERT INTO usuarios (nome, usuario, senha_hash, criado_em) VALUES (?, ?, ?, ?)', [$nome, $usuario, Seguranca::hashSenha($senha), Banco::agora()]);
            Registro::acao('admin_criado', 'Usuário: ' . $usuario . ' (instalação)', Banco::idInserido());
        }
        // Tranca logo depois de criar as contas: se algo abaixo falhar, o instalador já não abre mais
        file_put_contents(FORMI_APP . '/dados/instalado.lock', date('c'));
        try {
            Banco::migrar(); // perguntas do site e versão do banco
            foreach (Conteudo::TEXTOS as $k => $def) Conteudo::salvarTexto($k, $def[3]);
            Conteudo::publicar();
            Integridade::gerarManifesto();
        } catch (Throwable $e) {
            // O painel termina sozinho: ele roda a atualização do banco ao abrir e publica ao salvar
            error_log('Instalação (finalização): ' . $e->getMessage());
        }
        Registro::acao('instalacao', 'Painel instalado');
        apagarInstalador(FORMI_APP);
        if (!is_file(__FILE__)) Registro::acao('instalacao', 'Instalador apagado do servidor');
        $feito = true;
    }
}

if ($feito) {
    moldura(3, function () { ?>
      <div class="concluido">
        <span class="concluido__icone" aria-hidden="true"><svg width="44" height="44" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path class="concluido__check" d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
        <p class="passo-rotulo">Passo 3 de 3</p>
        <h2>Painel instalado</h2>
        <p class="instalacao__texto">As contas foram criadas, o conteúdo do site foi publicado e a impressão digital dos arquivos foi registrada.</p>
      </div>
      <ol class="checklist checklist--acoes">
        <?php if (is_file(__FILE__)): ?>
        <li><span><strong>Apague <code>painel/instalar.php</code> do servidor.</strong> Ele já está trancado, mas é melhor não deixar.</span></li>
        <?php else: ?>
        <li><span><strong>O instalador se apagou sozinho.</strong> Esta página não abre mais; mesmo se um deploy trouxer o arquivo de volta, ele se apaga na primeira visita.</span></li>
        <?php endif; ?>
        <li><span>Entre no painel e ative a <strong>verificação em duas etapas</strong> em <em>Minha conta</em> (nas duas contas).</span></li>
        <li><span>Na Hostinger, crie a <strong>tarefa agendada</strong> de verificação dos arquivos (está no guia).</span></li>
      </ol>
      <a class="botao botao--laranja botao--grande" href="login.php">Entrar no painel</a>
    <?php });
    exit;
}

moldura(2, function () use ($erros, $antigo) { ?>
  <p class="passo-rotulo">Passo 2 de 3</p>
  <h2>Crie as contas de acesso</h2>
  <p class="instalacao__texto">Duas contas no máximo: uma para a Formi Art e uma para o suporte técnico. Use senhas longas e diferentes.</p>

  <?php if ($erros): ?>
    <div class="aviso aviso--erro" role="alert">
      <strong>Confira antes de continuar:</strong>
      <ul><?php foreach ($erros as $er): ?><li><?= e($er) ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <form method="post" class="formulario" autocomplete="off" novalidate>
    <?= Seguranca::campoCsrf() ?>

    <div class="campo">
      <label for="token">Token de instalação</label>
      <div class="senha">
        <input type="password" id="token" name="token" required autocomplete="off" spellcheck="false" placeholder="Está no config.php, em token_instalacao">
        <button type="button" class="senha__olho" data-mostrar="token" aria-label="Mostrar token" aria-pressed="false">
          <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>
        </button>
      </div>
    </div>

    <div class="contas">
      <fieldset class="conta">
        <legend><span class="conta__icone" aria-hidden="true">F</span>Conta do dono <small>Formi Art</small></legend>
        <label class="campo">Nome<input name="nome1" required maxlength="80" value="<?= e($antigo['nome1']) ?>" placeholder="Ex.: João da Formi Art" autocomplete="off"></label>
        <label class="campo">Usuário<input id="usuario1" name="usuario1" required maxlength="40" autocapitalize="none" spellcheck="false" value="<?= e($antigo['usuario1']) ?>" placeholder="ex.: joao" autocomplete="off"></label>
        <?php campoSenha('senha1', 'Senha', 'usuario1'); ?>
      </fieldset>

      <fieldset class="conta conta--suporte">
        <legend><span class="conta__icone" aria-hidden="true">R</span>Conta de suporte <small>Ray Sousa · opcional</small></legend>
        <label class="campo">Nome<input name="nome2" maxlength="80" value="<?= e($antigo['nome2']) ?>" placeholder="Ex.: Ray Sousa" autocomplete="off"></label>
        <label class="campo">Usuário<input id="usuario2" name="usuario2" maxlength="40" autocapitalize="none" spellcheck="false" value="<?= e($antigo['usuario2']) ?>" placeholder="ex.: ray" autocomplete="off"></label>
        <?php campoSenha('senha2', 'Senha', 'usuario2'); ?>
      </fieldset>
    </div>

    <p class="dica">Dica de senha forte e fácil de lembrar: 4 ou 5 palavras soltas com um número, como <em>ripado-laranja-telhado-27</em>.</p>
    <button class="botao botao--laranja botao--grande" type="submit">Instalar painel</button>
  </form>
<?php });
