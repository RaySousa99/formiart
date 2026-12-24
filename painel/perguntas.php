<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    $pergunta = Seguranca::texto($_POST['pergunta'] ?? '', 200);
    $resposta = Seguranca::texto($_POST['resposta'] ?? '', 1500);
    $ordem = max(0, min(999, (int) ($_POST['ordem'] ?? 0)));
    $ativo = !empty($_POST['ativo']) ? 1 : 0;

    if (in_array($acao, ['nova', 'editar'], true) && ($pergunta === '' || $resposta === '')) {
        avisar('Preencha a pergunta e a resposta.', 'erro');
        redirecionar('perguntas.php');
    }
    if ($acao === 'nova') {
        Banco::q('INSERT INTO perguntas (pergunta, resposta, ordem, ativo) VALUES (?, ?, ?, 1)', [$pergunta, $resposta, $ordem]);
        Registro::acao('pergunta_criada', $pergunta);
        avisar('Pergunta adicionada ao site.');
    } elseif ($acao === 'editar') {
        Banco::q('UPDATE perguntas SET pergunta = ?, resposta = ?, ordem = ?, ativo = ? WHERE id = ?', [$pergunta, $resposta, $ordem, $ativo, $id]);
        Registro::acao('pergunta_editada', "#$id $pergunta");
        avisar('Pergunta atualizada.');
    } elseif ($acao === 'excluir') {
        Banco::q('DELETE FROM perguntas WHERE id = ?', [$id]);
        Registro::acao('pergunta_excluida', "#$id");
        avisar('Pergunta excluída.');
    }
    Conteudo::publicar();
    redirecionar('perguntas.php');
}

$perguntas = Banco::todos('SELECT * FROM perguntas ORDER BY ordem, id');
topo('Perguntas', $u, 'perguntas');
?>
<header class="cabeca"><h1>Perguntas frequentes</h1></header>
<p class="introducao">Responda as dúvidas que mais chegam no WhatsApp. A primeira da lista aparece aberta no site.</p>

<section class="cartao">
  <h2>Nova pergunta</h2>
  <form method="post" class="formulario">
    <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="nova">
    <label class="campo">Pergunta<input name="pergunta" maxlength="200" required placeholder="Ex.: A visita para medir é cobrada?"></label>
    <label class="campo">Resposta<textarea name="resposta" maxlength="1500" required rows="4"></textarea></label>
    <label class="campo campo--curto">Ordem<input type="number" name="ordem" min="0" max="999" value="<?= count($perguntas) ?>"></label>
    <button class="botao botao--laranja" type="submit">Adicionar ao site</button>
  </form>
</section>

<section class="cartao">
  <h2>No site (<?= count($perguntas) ?>)</h2>
  <?php if (!$perguntas): ?><p class="vazio">Nenhuma pergunta ainda. O site mostra as de exemplo até você adicionar a primeira.</p><?php endif; ?>
  <?php foreach ($perguntas as $p): ?>
    <details class="item-editavel<?= $p['ativo'] ? '' : ' item-editavel--oculto' ?>">
      <summary><strong><?= e($p['pergunta']) ?></strong><?= $p['ativo'] ? '' : '<small>oculta</small>' ?></summary>
      <form method="post" class="formulario">
        <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="editar"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
        <label class="campo">Pergunta<input name="pergunta" maxlength="200" required value="<?= e($p['pergunta']) ?>"></label>
        <label class="campo">Resposta<textarea name="resposta" maxlength="1500" required rows="4"><?= e($p['resposta']) ?></textarea></label>
        <label class="campo campo--curto">Ordem<input type="number" name="ordem" min="0" max="999" value="<?= (int) $p['ordem'] ?>"></label>
        <label class="marcar"><input type="checkbox" name="ativo" value="1"<?= $p['ativo'] ? ' checked' : '' ?>> Mostrar no site</label>
        <button class="botao botao--laranja" type="submit">Salvar</button>
      </form>
      <form method="post" data-confirmar="Excluir esta pergunta?">
        <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
        <button class="botao botao--perigo" type="submit">Excluir</button>
      </form>
    </details>
  <?php endforeach; ?>
</section>
<?php fim();
