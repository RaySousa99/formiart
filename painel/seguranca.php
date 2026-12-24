<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    if (($_POST['acao'] ?? '') === 'aprovar_arquivos') {
        // Aprovar a versão atual dos arquivos exige a senha (um invasor com a sessão roubada não consegue "esconder" a mudança)
        $chave = 'reauth:' . $u['id'];
        if (Seguranca::contarTentativas($chave, 15) >= 5) avisar('Muitas tentativas. Espere 15 minutos.', 'erro');
        elseif (!password_verify((string) ($_POST['senha_atual'] ?? ''), $u['senha_hash'])) {
            Seguranca::registrarTentativa($chave);
            avisar('Senha incorreta.', 'erro');
        } else {
            $n = Integridade::gerarManifesto();
            Registro::acao('manifesto_gerado', "$n arquivos aprovados pelo painel");
            avisar("Versão atual dos arquivos aprovada ($n arquivos).");
        }
    }
    redirecionar('seguranca.php');
}

$r = Integridade::verificar();
$eventos = Registro::recentes(150);
$nomes = [
    'login' => 'Entrou', 'logout' => 'Saiu', 'login_falhou' => 'Senha errada', 'login_bloqueado' => 'Login bloqueado',
    '2fa_falhou' => 'Código 2FA errado', '2fa_ativado' => '2FA ativado', '2fa_desativado' => '2FA desativado',
    '2fa_recuperacao' => 'Usou código de recuperação', 'senha_trocada' => 'Trocou a senha', 'bloqueio_csrf' => 'Formulário falso bloqueado',
    'bloqueio_origem' => 'Envio de outro site bloqueado', 'manifesto_gerado' => 'Arquivos aprovados', 'integridade_alerta' => 'Arquivos alterados',
];
$perigosos = ['login_falhou', 'login_bloqueado', '2fa_falhou', '2fa_desativado', 'bloqueio_csrf', 'bloqueio_origem', 'integridade_alerta', 'integridade_erro', 'reauth_falhou', 'spam_bloqueado'];

topo('Segurança', $u, 'seguranca');
?>
<header class="cabeca"><h1>Segurança</h1></header>

<section class="cartao">
  <h2>Arquivos do site</h2>
  <?php if ($r['ok']): ?>
    <p class="estado estado--ok">Nenhum arquivo do site foi alterado desde <?= e(formatarData($r['gerado_em'])) ?>.</p>
  <?php else: ?>
    <p class="estado estado--erro"><?= $r['erro'] ? e($r['erro']) : 'Arquivos mudaram desde ' . e(formatarData($r['gerado_em'])) . '.' ?></p>
    <?php foreach (['alterados' => 'Alterados', 'novos' => 'Novos (atenção a arquivos .php que você não colocou)', 'removidos' => 'Removidos'] as $k => $rot): if (!$r[$k]) continue; ?>
      <h3><?= e($rot) ?></h3>
      <ul class="arquivos"><?php foreach ($r[$k] as $arq): ?><li><code><?= e($arq) ?></code></li><?php endforeach; ?></ul>
    <?php endforeach; ?>
    <p class="dica">Se foi você (ou o Ray) que publicou uma versão nova do site, aprove abaixo. Se ninguém publicou nada, <strong>não aprove</strong>: troque as senhas da Hostinger e do painel e chame o suporte.</p>
    <form method="post" class="formulario em-linha" data-confirmar="Confirma que essas mudanças foram feitas por vocês?">
      <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="aprovar_arquivos">
      <label class="campo">Sua senha<input type="password" name="senha_atual" required autocomplete="current-password"></label>
      <button class="botao botao--linha" type="submit">Aprovar versão atual</button>
    </form>
  <?php endif; ?>
</section>

<section class="cartao">
  <h2>Registro de atividades</h2>
  <div class="tabela-rolagem">
    <table class="tabela">
      <thead><tr><th scope="col">Quando</th><th scope="col">Quem</th><th scope="col">O que</th><th scope="col">Detalhe</th><th scope="col">IP</th></tr></thead>
      <tbody>
        <?php foreach ($eventos as $ev): ?>
          <tr class="<?= in_array($ev['acao'], $perigosos, true) ? 'linha--alerta' : '' ?>">
            <td><?= e(formatarData($ev['quando'])) ?></td>
            <td><?= e($ev['usuario_nome'] ?? '—') ?></td>
            <td><?= e($nomes[$ev['acao']] ?? str_replace('_', ' ', $ev['acao'])) ?></td>
            <td><?= e($ev['detalhe']) ?></td>
            <td><code><?= e($ev['ip']) ?></code></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php fim();
