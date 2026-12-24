<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';

if (Autenticacao::usuario()) redirecionar('index.php');

$etapa = !empty($_SESSION['pendente_2fa']) && $_SESSION['pendente_2fa']['ate'] > time() ? '2fa' : 'senha';
$erro = '';

$motivo = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? Seguranca::conferirPost() : 'metodo';
if ($motivo === 'origem') { http_response_code(403); exit('Origem não permitida.'); }
if ($motivo === 'csrf' || $motivo === 'humano') {
    // Página aberta há muito tempo, enviada 2 vezes ou voltada pelo navegador: mostra o formulário
    // de novo, com códigos novos, em vez de uma página de erro. Nada é aceito sem os códigos certos.
    $erro = 'A página ficou aberta muito tempo ou foi enviada duas vezes. Digite de novo e clique em ' . ($etapa === '2fa' ? 'Confirmar' : 'Entrar') . '.';
}
if ($motivo === null) {
    // Pequena espera fixa: deixa robôs de tentativa e erro bem mais lentos
    usleep(400000);

    if (($_POST['etapa'] ?? '') === '2fa') {
        $r = Autenticacao::verificar2fa((string) ($_POST['codigo'] ?? ''));
        if ($r === 'ok') redirecionar('index.php');
        $erro = match ($r) {
            'bloqueado' => 'Muitas tentativas. Por segurança, o acesso foi pausado por alguns minutos.',
            'expirou'   => 'O tempo para digitar o código acabou. Entre de novo.',
            default     => 'Código incorreto. Confira o app autenticador.',
        };
        $etapa = $r === 'expirou' ? 'senha' : '2fa';
    } else {
        $r = Autenticacao::entrar(Seguranca::texto($_POST['usuario'] ?? '', 40), (string) ($_POST['senha'] ?? ''));
        if ($r === 'ok') redirecionar('index.php');
        if ($r === '2fa') $etapa = '2fa';
        $erro = match ($r) {
            'bloqueado' => 'Muitas tentativas erradas. Por segurança, o acesso foi pausado por alguns minutos.',
            'invalido'  => 'Usuário ou senha incorretos.',
            default     => '',
        };
    }
}

$aviso = $_SESSION['aviso'] ?? '';
unset($_SESSION['aviso']);

topo('Entrar', null);
?>
<div class="login">
  <div class="login__marca">
    <img src="../assets/logo/selo-animado.svg" alt="" width="600" height="600">
  </div>
  <div class="cartao login__cartao">
    <h1><?= $etapa === '2fa' ? 'Verificação em duas etapas' : 'Entrar no painel' ?></h1>
    <?php if ($aviso): ?><div class="aviso aviso--info" role="status"><?= e($aviso) ?></div><?php endif; ?>
    <?php if ($erro): ?><div class="aviso aviso--erro" role="alert"><?= e($erro) ?></div><?php endif; ?>

    <?php if ($etapa === '2fa'): ?>
      <p>Digite o código de 6 dígitos do app autenticador. Sem o celular? Use um código de recuperação.</p>
      <form method="post" class="formulario" autocomplete="off">
        <?= Seguranca::campoCsrf() ?>
        <input type="hidden" name="etapa" value="2fa">
        <label class="campo">Código<input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="11" required autofocus class="campo--codigo"></label>
        <button class="botao botao--laranja botao--largo" type="submit">Confirmar</button>
      </form>
    <?php else: ?>
      <form method="post" class="formulario">
        <?= Seguranca::campoCsrf() ?>
        <input type="hidden" name="etapa" value="senha">
        <label class="campo">Usuário<input name="usuario" autocomplete="username" autocapitalize="none" spellcheck="false" maxlength="40" required autofocus></label>
        <label class="campo">Senha<input type="password" name="senha" autocomplete="current-password" maxlength="200" required></label>
        <button class="botao botao--laranja botao--largo" type="submit">Entrar</button>
      </form>
    <?php endif; ?>
    <p class="dica">Acesso só para a equipe da Formi Art. Todas as entradas são registradas.</p>
  </div>
</div>
<?php fim();
