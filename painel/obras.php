<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

function dadosObra(): array
{
    $cat = $_POST['categoria'] ?? '';
    if (!isset(Conteudo::CATEGORIAS[$cat])) throw new InvalidArgumentException('Escolha uma categoria.');
    $titulo = Seguranca::texto($_POST['titulo'] ?? '', 120);
    $rotulo = Seguranca::texto($_POST['rotulo'] ?? '', 40) ?: Conteudo::CATEGORIAS[$cat];
    if ($titulo === '') throw new InvalidArgumentException('Dê um título para a obra.');
    return [$titulo, $cat, $rotulo, !empty($_POST['alta']) ? 1 : 0, max(0, min(999, (int) ($_POST['ordem'] ?? 0))), !empty($_POST['ativo']) ? 1 : 0];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);
    try {
        if ($acao === 'nova') {
            [$t, $c, $r, $alta, $ordem] = dadosObra();
            $foto = Imagens::receber('foto');
            Banco::q('INSERT INTO obras (titulo, categoria, rotulo, foto, alta, ordem, ativo, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?)', [$t, $c, $r, $foto, $alta, $ordem, Banco::agora(), Banco::agora()]);
            Registro::acao('obra_criada', $t);
            avisar('Obra adicionada e publicada no site.');
        } elseif ($acao === 'editar') {
            [$t, $c, $r, $alta, $ordem, $ativo] = dadosObra();
            $atual = Banco::um('SELECT * FROM obras WHERE id = ?', [$id]) ?? throw new InvalidArgumentException('Obra não encontrada.');
            $foto = $atual['foto'];
            if (!empty($_FILES['foto']['name'])) {
                $foto = Imagens::receber('foto');
                Imagens::apagar($atual['foto']);
            }
            Banco::q('UPDATE obras SET titulo = ?, categoria = ?, rotulo = ?, foto = ?, alta = ?, ordem = ?, ativo = ?, atualizado_em = ? WHERE id = ?', [$t, $c, $r, $foto, $alta, $ordem, $ativo, Banco::agora(), $id]);
            Registro::acao('obra_editada', "#$id $t");
            avisar('Obra atualizada.');
        } elseif ($acao === 'excluir') {
            $atual = Banco::um('SELECT * FROM obras WHERE id = ?', [$id]);
            if ($atual) {
                Banco::q('DELETE FROM obras WHERE id = ?', [$id]);
                Imagens::apagar($atual['foto']);
                Registro::acao('obra_excluida', "#$id " . $atual['titulo']);
                avisar('Obra excluída.');
            }
        } elseif ($acao === 'comparacao_nova') {
            $titulo = Seguranca::texto($_POST['titulo'] ?? '', 120) ?: 'Antes e depois';
            $antes = Imagens::receber('antes');
            try { $depois = Imagens::receber('depois'); } catch (Throwable $e) { Imagens::apagar($antes); throw $e; }
            Banco::q('UPDATE comparacoes SET ativo = 0');
            Banco::q('INSERT INTO comparacoes (titulo, foto_antes, foto_depois, ativo, criado_em) VALUES (?, ?, ?, 1, ?)', [$titulo, $antes, $depois, Banco::agora()]);
            Registro::acao('comparacao_criada', $titulo);
            avisar('Antes e depois atualizado no site.');
        } elseif ($acao === 'comparacao_ativar') {
            Banco::q('UPDATE comparacoes SET ativo = 0');
            Banco::q('UPDATE comparacoes SET ativo = 1 WHERE id = ?', [$id]);
            Registro::acao('comparacao_ativada', "#$id");
            avisar('Esse antes e depois agora aparece no site.');
        } elseif ($acao === 'comparacao_excluir') {
            $c = Banco::um('SELECT * FROM comparacoes WHERE id = ?', [$id]);
            if ($c) {
                Banco::q('DELETE FROM comparacoes WHERE id = ?', [$id]);
                Imagens::apagar($c['foto_antes']);
                Imagens::apagar($c['foto_depois']);
                Registro::acao('comparacao_excluida', "#$id");
                avisar('Antes e depois excluído.');
            }
        }
        Conteudo::publicar();
    } catch (InvalidArgumentException $e) {
        avisar($e->getMessage(), 'erro');
    }
    redirecionar('obras.php');
}

$obras = Banco::todos('SELECT * FROM obras ORDER BY ordem, id');
$comparacoes = Banco::todos('SELECT * FROM comparacoes ORDER BY id DESC');

function seletorCategoria(string $atual = ''): string
{
    $h = '<select name="categoria" required>';
    foreach (Conteudo::CATEGORIAS as $k => $r) $h .= '<option value="' . e($k) . '"' . ($k === $atual ? ' selected' : '') . '>' . e($r) . '</option>';
    return $h . '</select>';
}

topo('Obras e fotos', $u, 'obras');
?>
<header class="cabeca"><h1>Obras e fotos</h1></header>
<p class="introducao">Tudo o que você salvar aqui aparece no site na hora. As fotos são reduzidas e convertidas automaticamente (pode mandar direto do celular).</p>

<section class="cartao">
  <h2>Adicionar obra</h2>
  <form method="post" enctype="multipart/form-data" class="formulario formulario--grade">
    <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="nova">
    <label class="campo campo--inteiro">Foto (JPG, PNG ou WebP, até 10 MB)
      <input type="file" name="foto" accept="image/jpeg,image/png,image/webp" required data-previa>
    </label>
    <label class="campo">Título<input name="titulo" maxlength="120" required placeholder="Ex.: Rodapé alto na sala"></label>
    <label class="campo">Categoria<?= seletorCategoria() ?></label>
    <label class="campo">Etiqueta (opcional)<input name="rotulo" maxlength="40" placeholder="Ex.: Roda-teto"></label>
    <label class="campo">Ordem<input type="number" name="ordem" min="0" max="999" value="0"></label>
    <label class="marcar"><input type="checkbox" name="alta" value="1"> Foto em destaque (ocupa 2 linhas)</label>
    <button class="botao botao--laranja" type="submit">Adicionar e publicar</button>
  </form>
</section>

<section class="cartao">
  <h2>Obras no site (<?= count($obras) ?>)</h2>
  <?php if (!$obras): ?><p class="vazio">Nenhuma obra cadastrada. O site mostra os exemplos até você adicionar a primeira.</p><?php endif; ?>
  <div class="obras">
    <?php foreach ($obras as $o): ?>
      <details class="obra<?= $o['ativo'] ? '' : ' obra--oculta' ?>">
        <summary>
          <?php if ($o['foto']): ?><img src="../<?= e($o['foto']) ?>" alt="" loading="lazy"><?php else: ?><span class="obra__sem-foto">Sem foto</span><?php endif; ?>
          <span><strong><?= e($o['titulo']) ?></strong><small><?= e(Conteudo::CATEGORIAS[$o['categoria']] ?? $o['categoria']) ?><?= $o['ativo'] ? '' : ' · oculta' ?></small></span>
        </summary>
        <form method="post" enctype="multipart/form-data" class="formulario">
          <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="editar"><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
          <label class="campo">Título<input name="titulo" maxlength="120" required value="<?= e($o['titulo']) ?>"></label>
          <label class="campo">Categoria<?= seletorCategoria($o['categoria']) ?></label>
          <label class="campo">Etiqueta<input name="rotulo" maxlength="40" value="<?= e($o['rotulo']) ?>"></label>
          <label class="campo">Ordem<input type="number" name="ordem" min="0" max="999" value="<?= (int) $o['ordem'] ?>"></label>
          <label class="campo">Trocar foto<input type="file" name="foto" accept="image/jpeg,image/png,image/webp" data-previa></label>
          <label class="marcar"><input type="checkbox" name="alta" value="1"<?= $o['alta'] ? ' checked' : '' ?>> Destaque</label>
          <label class="marcar"><input type="checkbox" name="ativo" value="1"<?= $o['ativo'] ? ' checked' : '' ?>> Mostrar no site</label>
          <button class="botao botao--laranja" type="submit">Salvar</button>
        </form>
        <form method="post" data-confirmar="Excluir esta obra e a foto?">
          <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int) $o['id'] ?>">
          <button class="botao botao--perigo" type="submit">Excluir obra</button>
        </form>
      </details>
    <?php endforeach; ?>
  </div>
</section>

<section class="cartao">
  <h2>Antes e depois</h2>
  <p class="dica">Use duas fotos do mesmo ambiente, tiradas do mesmo ângulo. Só um par aparece no site por vez.</p>
  <form method="post" enctype="multipart/form-data" class="formulario formulario--grade">
    <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="comparacao_nova">
    <label class="campo">Foto de antes<input type="file" name="antes" accept="image/jpeg,image/png,image/webp" required data-previa></label>
    <label class="campo">Foto de depois<input type="file" name="depois" accept="image/jpeg,image/png,image/webp" required data-previa></label>
    <label class="campo campo--inteiro">Descrição<input name="titulo" maxlength="120" placeholder="Ex.: Sala com rodapé e boiserie"></label>
    <button class="botao botao--laranja" type="submit">Publicar antes e depois</button>
  </form>
  <?php if ($comparacoes): ?>
    <ul class="comparacoes">
      <?php foreach ($comparacoes as $c): ?>
        <li class="<?= $c['ativo'] ? 'ativo' : '' ?>">
          <span class="par"><img src="../<?= e($c['foto_antes']) ?>" alt="Antes" loading="lazy"><img src="../<?= e($c['foto_depois']) ?>" alt="Depois" loading="lazy"></span>
          <span><strong><?= e($c['titulo']) ?></strong><?= $c['ativo'] ? '<small>No site agora</small>' : '' ?></span>
          <?php if (!$c['ativo']): ?>
            <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="comparacao_ativar"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="botao botao--linha" type="submit">Mostrar no site</button></form>
          <?php endif; ?>
          <form method="post" data-confirmar="Excluir este antes e depois?"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="comparacao_excluir"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="botao botao--perigo" type="submit">Excluir</button></form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<?php fim();
