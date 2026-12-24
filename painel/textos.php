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

<?php
$grupos = [
    'Contatos' => ['Como o cliente fala com a Formi Art. Os botões de WhatsApp e Instagram do site usam estes dados.', ['whatsapp', 'whatsapp_exibicao', 'mensagem_padrao', 'instagram']],
    'Topo do site' => ['A primeira coisa que o visitante lê.', ['hero_etiqueta', 'hero_descricao']],
    'Atendimento' => ['Aparece na parte de contato.', ['regiao']],
    'Antes e depois' => ['Texto que descreve as fotos do comparador (para quem usa leitor de tela).', ['comparacao_titulo']],
];
$zap = Conteudo::texto('whatsapp');
?>
<form method="post" class="formulario textos">
  <?= Seguranca::campoCsrf() ?>
  <?php foreach ($grupos as $titulo => [$explica, $chaves]): ?>
  <section class="cartao formulario">
    <h2><?= e($titulo) ?></h2>
    <p class="dica"><?= e($explica) ?></p>
    <?php foreach ($chaves as $k): [$rotulo, $max, $tipo] = Conteudo::TEXTOS[$k];
        $valor = $erros ? Seguranca::texto($_POST[$k] ?? '', $max) : Conteudo::texto($k); ?>
      <label class="campo"><?= e($rotulo) ?>
        <?php if ($tipo === 'paragrafo'): ?>
          <textarea name="<?= e($k) ?>" maxlength="<?= (int) $max ?>" rows="3" required><?= e($valor) ?></textarea>
        <?php else: ?>
          <input name="<?= e($k) ?>" maxlength="<?= (int) $max ?>" value="<?= e($valor) ?>" required<?= $tipo === 'telefone' ? ' inputmode="numeric" pattern="55[0-9]{10,11}"' : '' ?>>
        <?php endif; ?>
      </label>
    <?php endforeach; ?>
    <?php if ($titulo === 'Contatos'): ?>
      <p class="acoes"><a class="link-acao" href="https://wa.me/<?= e($zap) ?>?text=<?= e(rawurlencode(Conteudo::texto('mensagem_padrao'))) ?>" target="_blank" rel="noopener noreferrer">Testar o link do WhatsApp</a><a class="link-acao" href="https://www.instagram.com/<?= e(Conteudo::texto('instagram')) ?>/" target="_blank" rel="noopener noreferrer">Abrir o Instagram</a></p>
    <?php endif; ?>
  </section>
  <?php endforeach; ?>
  <div class="barra-salvar"><button class="botao botao--laranja botao--grande" type="submit">Salvar e publicar</button></div>
</form>
<?php fim();
