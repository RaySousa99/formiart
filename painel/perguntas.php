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
    $ativo = !empty($_POST['ativo']) ? 1 : 0;
    $ancora = $id ? '#pergunta-' . $id : '';

    if (in_array($acao, ['nova', 'editar'], true) && ($pergunta === '' || $resposta === '')) {
        avisar('Preencha a pergunta e a resposta.', 'erro');
        redirecionar('perguntas.php');
    }
    if ($acao === 'nova') {
        $ordem = (int) Banco::valor('SELECT COALESCE(MAX(ordem), 0) FROM perguntas') + 10;
        Banco::q('INSERT INTO perguntas (pergunta, resposta, ordem, ativo) VALUES (?, ?, ?, 1)', [$pergunta, $resposta, $ordem]);
        Registro::acao('pergunta_criada', $pergunta);
        avisar('Pergunta adicionada ao site.');
    } elseif ($acao === 'editar') {
        Banco::q('UPDATE perguntas SET pergunta = ?, resposta = ?, ativo = ? WHERE id = ?', [$pergunta, $resposta, $ativo, $id]);
        Registro::acao('pergunta_editada', "#$id $pergunta");
        avisar('Resposta salva e publicada no site.');
    } elseif ($acao === 'mover') {
        $lista = array_map('intval', array_column(Banco::todos('SELECT id FROM perguntas ORDER BY ordem, id'), 'id'));
        $pos = array_search($id, $lista, true);
        $para = $pos === false ? false : $pos + (($_POST['direcao'] ?? '') === 'cima' ? -1 : 1);
        if ($pos !== false && isset($lista[$para])) {
            [$lista[$pos], $lista[$para]] = [$lista[$para], $lista[$pos]];
            foreach ($lista as $i => $pid) Banco::q('UPDATE perguntas SET ordem = ? WHERE id = ?', [($i + 1) * 10, $pid]);
        }
    } elseif ($acao === 'excluir') {
        Banco::q('DELETE FROM perguntas WHERE id = ?', [$id]);
        Registro::acao('pergunta_excluida', "#$id");
        avisar('Pergunta excluída.');
        $ancora = '';
    } elseif ($acao === 'restaurar') {
        $tem = array_map(fn($p) => mb_strtolower($p['pergunta']), Banco::todos('SELECT pergunta FROM perguntas'));
        $n = 0;
        $ordem = (int) Banco::valor('SELECT COALESCE(MAX(ordem), 0) FROM perguntas');
        foreach (Conteudo::PERGUNTAS_SITE as [$pg, $resp]) {
            if (in_array(mb_strtolower($pg), $tem, true)) continue;
            Banco::q('INSERT INTO perguntas (pergunta, resposta, ordem, ativo) VALUES (?, ?, ?, 1)', [$pg, $resp, $ordem += 10]);
            $n++;
        }
        avisar($n ? "$n perguntas de exemplo trazidas de volta." : 'Todas as perguntas de exemplo já estão na lista.');
    }
    Conteudo::publicar();
    redirecionar('perguntas.php' . $ancora);
}

$perguntas = Banco::todos('SELECT * FROM perguntas ORDER BY ordem, id');
$pendentes = count(array_filter($perguntas, fn($p) => preg_match('/\[[^\]]+\]/', $p['resposta'])));
topo('Perguntas', $u, 'perguntas');
?>
<header class="cabeca">
  <h1>Perguntas frequentes</h1>
  <a class="botao botao--linha" href="../#faq" target="_blank" rel="noopener">Ver no site</a>
</header>
<p class="introducao">Estas são as perguntas que aparecem no site, na mesma ordem. Edite a resposta e salve: muda no site na hora. A primeira da lista aparece aberta.</p>

<?php if ($pendentes): ?>
  <div class="aviso aviso--alerta"><?= $pendentes ?> <?= $pendentes > 1 ? 'respostas ainda têm' : 'resposta ainda tem' ?> trechos entre [ colchetes ] para completar. Elas aparecem no site assim mesmo, então troque pelo texto certo.</div>
<?php endif; ?>

<ol class="faq-painel">
  <?php foreach ($perguntas as $i => $p): $pid = (int) $p['id']; $falta = preg_match('/\[[^\]]+\]/', $p['resposta']); ?>
  <li class="cartao faq-item<?= $p['ativo'] ? '' : ' faq-item--oculto' ?><?= $falta ? ' faq-item--falta' : '' ?>" id="pergunta-<?= $pid ?>">
    <div class="faq-item__ordem">
      <span class="faq-item__n"><?= $i + 1 ?></span>
      <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="mover"><input type="hidden" name="direcao" value="cima"><input type="hidden" name="id" value="<?= $pid ?>"><button class="seta" type="submit" aria-label="Subir pergunta"<?= $i === 0 ? ' disabled' : '' ?>>↑</button></form>
      <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="mover"><input type="hidden" name="direcao" value="baixo"><input type="hidden" name="id" value="<?= $pid ?>"><button class="seta" type="submit" aria-label="Descer pergunta"<?= $i === count($perguntas) - 1 ? ' disabled' : '' ?>>↓</button></form>
    </div>
    <form method="post" class="formulario faq-item__form">
      <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="editar"><input type="hidden" name="id" value="<?= $pid ?>">
      <label class="campo">Pergunta<input name="pergunta" maxlength="200" required value="<?= e($p['pergunta']) ?>"></label>
      <label class="campo">Resposta<?= $falta ? ' <span class="etiqueta etiqueta--falta">Completar</span>' : '' ?><textarea name="resposta" maxlength="1500" required rows="3"><?= e($p['resposta']) ?></textarea></label>
      <div class="faq-item__rodape">
        <label class="marcar"><input type="checkbox" name="ativo" value="1"<?= $p['ativo'] ? ' checked' : '' ?>> Mostrar no site</label>
        <button class="botao botao--laranja" type="submit">Salvar</button>
      </div>
    </form>
    <form method="post" class="faq-item__excluir" data-confirmar="Excluir esta pergunta do site?"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= $pid ?>"><button class="link-acao link-acao--perigo" type="submit">Excluir</button></form>
  </li>
  <?php endforeach; ?>
</ol>
<?php if (!$perguntas): ?><p class="vazio">Nenhuma pergunta. O site mostra as de exemplo até você salvar a primeira.</p><?php endif; ?>

<section class="cartao" id="nova">
  <h2>Adicionar pergunta</h2>
  <form method="post" class="formulario">
    <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="nova">
    <label class="campo">Pergunta<input name="pergunta" maxlength="200" required placeholder="Ex.: Vocês emitem nota fiscal?"></label>
    <label class="campo">Resposta<textarea name="resposta" maxlength="1500" required rows="3"></textarea></label>
    <button class="botao botao--laranja" type="submit">Adicionar ao site</button>
  </form>
  <form method="post" class="restaurar"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="restaurar"><button class="link-acao" type="submit">Trazer de volta as perguntas de exemplo que faltam</button></form>
</section>
<?php fim();
