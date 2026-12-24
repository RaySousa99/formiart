<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

$erros = [];
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    $novos = [];
    foreach (array_keys(Conteudo::TEXTOS) as $k) {
        [$v, $erro] = Conteudo::validarTexto($k, $_POST[$k] ?? '');
        if ($erro) $erros[] = $erro;
        $novos[$k] = $v;
    }
    if (!$erros) {
        $mudou = [];
        foreach ($novos as $k => $v) {
            if ($v !== Conteudo::texto($k)) $mudou[] = $k;
            Conteudo::salvarTexto($k, $v);
        }
        Conteudo::publicar();
        Registro::acao('textos_editados', $mudou ? implode(', ', $mudou) : 'sem mudanças');
        avisar('Textos salvos e publicados no site.');
        redirecionar('textos.php');
    }
}

topo('Textos e contatos', $u, 'textos');
?>
<header class="cabeca"><h1>Textos e contatos</h1></header>
<p class="introducao">Mude o WhatsApp, o Instagram, a região e os textos do topo do site. Tudo é publicado ao salvar.</p>
<?php foreach ($erros as $er): ?><div class="aviso aviso--erro" role="alert"><?= e($er) ?></div><?php endforeach; ?>

<form method="post" class="cartao formulario">
  <?= Seguranca::campoCsrf() ?>
  <?php foreach (Conteudo::TEXTOS as $k => [$rotulo, $max, $tipo]):
      $valor = $erros ? Seguranca::texto($_POST[$k] ?? '', $max) : Conteudo::texto($k); ?>
    <label class="campo"><?= e($rotulo) ?>
      <?php if ($tipo === 'paragrafo'): ?>
        <textarea name="<?= e($k) ?>" maxlength="<?= (int) $max ?>" rows="3" required><?= e($valor) ?></textarea>
      <?php else: ?>
        <input name="<?= e($k) ?>" maxlength="<?= (int) $max ?>" value="<?= e($valor) ?>" required<?= $tipo === 'telefone' ? ' inputmode="numeric" pattern="55[0-9]{10,11}"' : '' ?>>
      <?php endif; ?>
    </label>
  <?php endforeach; ?>
  <button class="botao botao--laranja" type="submit">Salvar e publicar</button>
</form>
<?php fim();
