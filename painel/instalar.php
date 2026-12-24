<?php
/* =========================================================
   INSTALAÇÃO — roda UMA vez:
   1) sem config.php: mostra chave e token aleatórios para colar no config.php
   2) com config.php: pede o token, cria as tabelas e os 2 administradores
   Depois cria um arquivo de trava e nunca mais funciona.
   APAGUE este arquivo do servidor depois de instalar.
   ========================================================= */
declare(strict_types=1);

$app = null;
foreach (array_filter([getenv('FORMI_APP') ?: null, dirname(__DIR__, 2) . '/formiart-app', dirname(__DIR__) . '/app']) as $dir) {
    if (is_dir($dir) && is_file($dir . '/config.exemplo.php')) { $app = $dir; break; }
}
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'self'; style-src 'self'; script-src 'self'; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

if ($app && is_file($app . '/dados/instalado.lock')) {
    http_response_code(404);
    exit('Não encontrado.');
}

if (!$app || !is_file($app . '/config.php')) {
    $chave = base64_encode(random_bytes(32));
    $token = bin2hex(random_bytes(24));
    ?><!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Instalação · Formi Art</title><link rel="stylesheet" href="assets/painel.css"></head>
    <body class="sem-menu"><main class="conteudo"><div class="cartao cartao--estreito">
    <h1>Instalação — passo 1</h1>
    <p>Copie <code>config.exemplo.php</code> para <code>config.php</code> na pasta privada do app e cole estes valores novos (gerados agora, só para você):</p>
    <label class="campo">chave_app<input type="text" readonly value="<?= htmlspecialchars($chave, ENT_QUOTES) ?>"></label>
    <label class="campo">token_instalacao<input type="text" readonly value="<?= htmlspecialchars($token, ENT_QUOTES) ?>"></label>
    <p class="dica">Depois de salvar o config.php com os dados do banco, recarregue esta página.</p>
    </div></main></body></html><?php
    exit;
}

require $app . '/bootstrap.php';
Seguranca::cabecalhosPainel();
Autenticacao::iniciarSessao();

$erros = [];
$feito = false;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    $chaveLimite = 'instalar:' . Seguranca::ip();
    try {
        Banco::instalarEsquema();
    } catch (Throwable $e) {
        error_log('Instalação: ' . $e->getMessage());
        $erros[] = 'Não foi possível conectar ou criar as tabelas. Confira os dados do banco no config.php.';
    }
    if (!$erros && Seguranca::contarTentativas($chaveLimite, 30) >= 5) $erros[] = 'Muitas tentativas. Espere 30 minutos.';
    if (!$erros && !hash_equals((string) cfg('token_instalacao'), (string) ($_POST['token'] ?? ''))) {
        Seguranca::registrarTentativa($chaveLimite);
        $erros[] = 'Token de instalação incorreto.';
    }
    if (!$erros && (int) Banco::valor('SELECT COUNT(*) FROM usuarios') > 0) $erros[] = 'O painel já tem administradores.';

    $contas = [];
    if (!$erros) {
        foreach ([1, 2] as $n) {
            $usuario = mb_strtolower(Seguranca::texto($_POST["usuario$n"] ?? '', 40));
            $nome = Seguranca::texto($_POST["nome$n"] ?? '', 80);
            $senha = (string) ($_POST["senha$n"] ?? '');
            if ($n === 2 && $usuario === '' && $nome === '' && $senha === '') continue;
            if (!preg_match('/^[a-z0-9._-]{3,40}$/', $usuario)) $erros[] = "Conta $n: usuário com 3 a 40 letras minúsculas, números, ponto, _ ou -.";
            if ($nome === '') $erros[] = "Conta $n: informe o nome.";
            if ($p = Seguranca::problemaSenha($senha, $usuario)) $erros[] = "Conta $n: $p";
            $contas[] = [$nome, $usuario, $senha];
        }
        if (count($contas) === 2 && $contas[0][1] === $contas[1][1]) $erros[] = 'As duas contas precisam ter usuários diferentes.';
    }

    if (!$erros) {
        foreach ($contas as [$nome, $usuario, $senha]) {
            Banco::q('INSERT INTO usuarios (nome, usuario, senha_hash, criado_em) VALUES (?, ?, ?, ?)', [$nome, $usuario, Seguranca::hashSenha($senha), Banco::agora()]);
            Registro::acao('admin_criado', 'Usuário: ' . $usuario . ' (instalação)', Banco::idInserido());
        }
        // Conteúdo inicial vindo do site
        foreach (Conteudo::TEXTOS as $k => $def) Conteudo::salvarTexto($k, $def[3]);
        Conteudo::publicar();
        Integridade::gerarManifesto();
        file_put_contents(FORMI_APP . '/dados/instalado.lock', date('c'));
        Registro::acao('instalacao', 'Painel instalado');
        $feito = true;
    }
}
?><!doctype html>
<html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Instalação · Formi Art</title><link rel="stylesheet" href="assets/painel.css"></head>
<body class="sem-menu"><main class="conteudo">
<div class="cartao cartao--estreito">
<?php if ($feito): ?>
  <h1>Painel instalado</h1>
  <p>Tudo pronto. <strong>Agora apague o arquivo <code>painel/instalar.php</code> do servidor</strong> (ele já está travado, mas é melhor não deixar).</p>
  <p>Depois de entrar, ative a verificação em duas etapas em <em>Minha conta</em>.</p>
  <a class="botao botao--laranja" href="login.php">Ir para o login</a>
<?php else: ?>
  <h1>Instalação — passo 2</h1>
  <p>Crie as contas de administrador. Use senhas longas e diferentes (12+ caracteres).</p>
  <?php foreach ($erros as $er): ?><div class="aviso aviso--erro" role="alert"><?= e($er) ?></div><?php endforeach; ?>
  <form method="post" class="formulario" autocomplete="off">
    <?= Seguranca::campoCsrf() ?>
    <label class="campo">Token de instalação (está no config.php)<input type="password" name="token" required autocomplete="off"></label>
    <fieldset class="grupo"><legend>Conta 1 — dono da Formi Art</legend>
      <label class="campo">Nome<input name="nome1" required maxlength="80"></label>
      <label class="campo">Usuário<input name="usuario1" required maxlength="40" autocapitalize="none" spellcheck="false"></label>
      <label class="campo">Senha<input type="password" name="senha1" required minlength="12" autocomplete="new-password"></label>
    </fieldset>
    <fieldset class="grupo"><legend>Conta 2 — suporte (Ray)</legend>
      <label class="campo">Nome<input name="nome2" maxlength="80"></label>
      <label class="campo">Usuário<input name="usuario2" maxlength="40" autocapitalize="none" spellcheck="false"></label>
      <label class="campo">Senha<input type="password" name="senha2" minlength="12" autocomplete="new-password"></label>
    </fieldset>
    <button class="botao botao--laranja" type="submit">Instalar painel</button>
  </form>
<?php endif; ?>
</div>
</main></body></html>
