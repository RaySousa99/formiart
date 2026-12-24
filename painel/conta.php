<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

$codigosNovos = null;

/** Ações sensíveis pedem a senha atual de novo. */
function conferirSenhaAtual(array $u): bool
{
    $chave = 'reauth:' . $u['id'];
    if (Seguranca::contarTentativas($chave, 15) >= 5) { avisar('Muitas tentativas. Espere 15 minutos.', 'erro'); return false; }
    if (!password_verify((string) ($_POST['senha_atual'] ?? ''), $u['senha_hash'])) {
        Seguranca::registrarTentativa($chave);
        Registro::acao('reauth_falhou', 'Senha atual incorreta em Minha conta');
        avisar('Senha atual incorreta.', 'erro');
        return false;
    }
    return true;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    $acao = $_POST['acao'] ?? '';

    if ($acao === 'dados' && conferirSenhaAtual($u)) {
        $nome = Seguranca::texto($_POST['nome'] ?? '', 80);
        $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
        if (mb_strlen($nome) < 2) avisar('Informe seu nome.', 'erro');
        elseif ($email !== '' && (strlen($email) > 190 || !filter_var($email, FILTER_VALIDATE_EMAIL))) avisar('Esse e-mail não parece certo. Confira e tente de novo.', 'erro');
        else {
            Banco::q('UPDATE usuarios SET nome = ?, email = ? WHERE id = ?', [$nome, $email === '' ? null : $email, $u['id']]);
            $mudou = [];
            if ($nome !== $u['nome']) $mudou[] = 'nome';
            if ($email !== (string) ($u['email'] ?? '')) $mudou[] = 'e-mail';
            Registro::acao('conta_dados', $mudou ? 'Alterou ' . implode(' e ', $mudou) : 'Salvou sem mudanças');
            avisar($mudou ? 'Seus dados foram atualizados.' : 'Nada mudou.');
        }
        redirecionar('conta.php');
    }

    if ($acao === 'senha' && conferirSenhaAtual($u)) {
        $nova = (string) ($_POST['senha_nova'] ?? '');
        if ($nova !== (string) ($_POST['senha_repetir'] ?? '')) avisar('As senhas novas não conferem.', 'erro');
        elseif ($p = Seguranca::problemaSenha($nova, $u['usuario'])) avisar($p, 'erro');
        elseif (password_verify($nova, $u['senha_hash'])) avisar('A senha nova precisa ser diferente da atual.', 'erro');
        else {
            Banco::q('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [Seguranca::hashSenha($nova), $u['id']]);
            Autenticacao::invalidarOutrasSessoes((int) $u['id']);
            Registro::acao('senha_trocada', 'Outras sessões encerradas');
            Registro::alertar('Senha trocada', "A senha da conta \"{$u['usuario']}\" foi trocada.");
            avisar('Senha trocada. Qualquer outra sessão aberta foi encerrada.');
        }
        redirecionar('conta.php');
    }

    if ($acao === '2fa_iniciar' && !(int) $u['totp_ativo']) {
        $_SESSION['totp_novo'] = Totp::novoSegredo();
        redirecionar('conta.php?configurar=1');
    }

    if ($acao === '2fa_confirmar' && !empty($_SESSION['totp_novo'])) {
        $segredo = $_SESSION['totp_novo'];
        $passo = Totp::verificar($segredo, (string) ($_POST['codigo'] ?? ''));
        if ($passo === null) {
            avisar('Código incorreto. Confira se o horário do celular está automático e tente de novo.', 'erro');
            redirecionar('conta.php?configurar=1');
        }
        [$textos, $hashes] = Totp::codigosRecuperacao();
        Banco::q('UPDATE usuarios SET totp_segredo = ?, totp_ativo = 1, totp_ultimo_passo = ?, codigos_recuperacao = ? WHERE id = ?',
            [Seguranca::cifrar($segredo), $passo, json_encode($hashes), $u['id']]);
        unset($_SESSION['totp_novo']);
        Autenticacao::invalidarOutrasSessoes((int) $u['id']);
        Registro::acao('2fa_ativado');
        Registro::alertar('Verificação em duas etapas ativada', "A conta \"{$u['usuario']}\" ativou o 2FA.");
        $codigosNovos = $textos;
        $u = Banco::um('SELECT * FROM usuarios WHERE id = ?', [$u['id']]);
    }

    if ($acao === '2fa_desativar' && conferirSenhaAtual($u)) {
        // Senha + código do app (ou de recuperação): quem roubou a sessão e a senha não desliga o 2FA
        $segredo = Seguranca::decifrar((string) $u['totp_segredo']);
        $codigo = trim((string) ($_POST['codigo'] ?? ''));
        $passo = $segredo ? Totp::verificar($segredo, $codigo, (int) $u['totp_ultimo_passo']) : null;
        $hashes = json_decode((string) $u['codigos_recuperacao'], true) ?: [];
        $recuperacao = preg_match('/^[0-9A-F]{5}-[0-9A-F]{5}$/', strtoupper($codigo)) && array_filter($hashes, fn($h) => password_verify(strtoupper($codigo), $h));
        if ($passo === null && !$recuperacao) {
            Seguranca::registrarTentativa('reauth:' . $u['id']);
            Registro::acao('2fa_desativar_negado', 'Código do app incorreto', null, 'negado');
            avisar('Código do app incorreto. O 2FA continua ativo.', 'erro');
            redirecionar('conta.php');
        }
        Banco::q('UPDATE usuarios SET totp_segredo = NULL, totp_ativo = 0, totp_ultimo_passo = 0, codigos_recuperacao = NULL WHERE id = ?', [$u['id']]);
        Autenticacao::invalidarOutrasSessoes((int) $u['id']);
        Registro::acao('2fa_desativado');
        Registro::alertar('Verificação em duas etapas DESATIVADA', "A conta \"{$u['usuario']}\" desativou o 2FA. Se não foi você, troque a senha.");
        avisar('Verificação em duas etapas desativada. Recomendamos ativar de novo.', 'alerta');
        redirecionar('conta.php');
    }

    if ($acao === 'novos_codigos' && (int) $u['totp_ativo'] && conferirSenhaAtual($u)) {
        [$textos, $hashes] = Totp::codigosRecuperacao();
        Banco::q('UPDATE usuarios SET codigos_recuperacao = ? WHERE id = ?', [json_encode($hashes), $u['id']]);
        Registro::acao('2fa_novos_codigos');
        $codigosNovos = $textos;
    }

    if (!$codigosNovos) redirecionar('conta.php');
}

$configurando = isset($_GET['configurar']) && !empty($_SESSION['totp_novo']) && !(int) $u['totp_ativo'];
$restantes = count(json_decode((string) $u['codigos_recuperacao'], true) ?: []);

topo('Minha conta', $u, 'conta');
?>
<header class="cabeca"><h1>Minha conta</h1></header>

<?php if ($codigosNovos): ?>
  <section class="cartao cartao--destaque">
    <h2>Guarde seus códigos de recuperação</h2>
    <p>Se perder o celular, cada código abaixo entra <strong>uma única vez</strong> no lugar do código do app. Anote num lugar seguro (fora do computador). Eles não aparecem de novo.</p>
    <ol class="codigos"><?php foreach ($codigosNovos as $c): ?><li><code><?= e($c) ?></code></li><?php endforeach; ?></ol>
    <a class="botao botao--laranja" href="conta.php">Já anotei</a>
  </section>
<?php endif; ?>

<div class="colunas">
  <section class="cartao">
    <h2>Meus dados</h2>
    <form method="post" class="formulario">
      <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="dados">
      <p class="dica">Usuário para entrar: <strong><?= e($u['usuario']) ?></strong> (não muda).</p>
      <label class="campo">Nome<input name="nome" value="<?= e($u['nome']) ?>" required minlength="2" maxlength="80" autocomplete="name"></label>
      <label class="campo">E-mail <small>(opcional)</small><input type="email" name="email" value="<?= e($u['email'] ?? '') ?>" maxlength="190" autocomplete="email" placeholder="voce@exemplo.com.br"></label>
      <label class="campo">Senha atual <small>(para confirmar que é você)</small><input type="password" name="senha_atual" required autocomplete="current-password"></label>
      <button class="botao botao--laranja" type="submit">Salvar meus dados</button>
    </form>
  </section>

  <section class="cartao">
    <h2>Verificação em duas etapas</h2>
    <?php if ((int) $u['totp_ativo']): ?>
      <p class="estado estado--ok">Ativada. Além da senha, o painel pede o código do app no celular.</p>
      <p class="dica">Códigos de recuperação restantes: <strong><?= $restantes ?></strong></p>
      <form method="post" class="formulario">
        <?= Seguranca::campoCsrf() ?>
        <label class="campo">Senha atual<input type="password" name="senha_atual" required autocomplete="current-password"></label>
        <div class="acoes">
          <button class="botao botao--linha" type="submit" name="acao" value="novos_codigos">Gerar novos códigos</button>
        </div>
      </form>
      <details class="desativar-2fa">
        <summary class="link-acao link-acao--perigo">Desativar a verificação em duas etapas</summary>
        <form method="post" class="formulario">
          <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="2fa_desativar">
          <p class="dica">Para desativar, confirme a senha <strong>e</strong> o código atual do app (ou um código de recuperação).</p>
          <label class="campo">Senha atual<input type="password" name="senha_atual" required autocomplete="current-password"></label>
          <label class="campo">Código do app<input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="11" required class="campo--codigo"></label>
          <button class="botao botao--perigo" type="submit" data-confirmar-botao="Desativar a verificação em duas etapas deixa a conta menos protegida. Continuar?">Desativar</button>
        </form>
      </details>
    <?php elseif ($configurando): ?>
      <ol class="passos">
        <li>Instale um app autenticador no celular (Google Authenticator, Microsoft Authenticator ou Authy).</li>
        <li>No app, toque em <em>adicionar</em> e leia o QR code:</li>
      </ol>
      <div class="qr" data-otpauth="<?= e(Totp::uri($_SESSION['totp_novo'], $u['usuario'])) ?>" role="img" aria-label="QR code para o app autenticador"></div>
      <p class="dica">Não consegue ler? Digite a chave: <code class="chave"><?= e(trim(chunk_split($_SESSION['totp_novo'], 4, ' '))) ?></code></p>
      <form method="post" class="formulario">
        <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="2fa_confirmar">
        <label class="campo">3. Digite o código de 6 dígitos que aparece no app<input name="codigo" inputmode="numeric" autocomplete="one-time-code" maxlength="6" required class="campo--codigo"></label>
        <button class="botao botao--laranja" type="submit">Ativar</button>
      </form>
    <?php else: ?>
      <p class="estado estado--alerta">Desativada. Hoje, quem descobrir sua senha consegue entrar.</p>
      <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="2fa_iniciar"><button class="botao botao--laranja" type="submit">Ativar verificação em duas etapas</button></form>
    <?php endif; ?>
  </section>

  <section class="cartao">
    <h2>Trocar senha</h2>
    <form method="post" class="formulario">
      <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="senha">
      <input type="text" name="usuario" value="<?= e($u['usuario']) ?>" autocomplete="username" hidden>
      <label class="campo">Senha atual<input type="password" name="senha_atual" required autocomplete="current-password"></label>
      <label class="campo">Senha nova (mín. 12 caracteres)<input type="password" name="senha_nova" required minlength="12" autocomplete="new-password"></label>
      <label class="campo">Repita a senha nova<input type="password" name="senha_repetir" required minlength="12" autocomplete="new-password"></label>
      <button class="botao botao--laranja" type="submit">Trocar senha</button>
    </form>
    <p class="dica">Dica: uma frase com 4 ou 5 palavras soltas é fácil de lembrar e difícil de adivinhar. Trocar a senha encerra as outras sessões abertas.</p>
  </section>
</div>
<?php fim();
