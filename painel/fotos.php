<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

const ABAS = ['enviar' => 'Enviar foto', 'postadas' => 'Fotos postadas', 'antes-depois' => 'Antes e depois', 'lugares' => 'Lugares do site', 'instagram' => 'Instagram'];
$aba = isset(ABAS[$_GET['aba'] ?? '']) ? $_GET['aba'] : 'postadas';

function dadosFoto(): array
{
    $cat = (string) ($_POST['categoria'] ?? '');
    if (!isset(Conteudo::CATEGORIAS[$cat])) throw new InvalidArgumentException('Escolha uma categoria.');
    return [
        'titulo'     => Seguranca::texto($_POST['titulo'] ?? '', 120),
        'legenda'    => Seguranca::texto($_POST['legenda'] ?? '', 2200),
        'categoria'  => $cat,
        'rotulo'     => Seguranca::texto($_POST['rotulo'] ?? '', 40),
        'na_galeria' => !empty($_POST['na_galeria']) ? 1 : 0,
        'destaque'   => !empty($_POST['destaque']) ? 1 : 0,
        'ordem'      => max(0, min(9999, (int) ($_POST['ordem'] ?? 0))),
    ];
}

// ---------- Ações ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    $acao = (string) ($_POST['acao'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $volta = 'fotos.php?aba=postadas';
    try {
        switch ($acao) {
            case 'enviar':
                $d = dadosFoto();
                if ($d['titulo'] === '') throw new InvalidArgumentException('Dê um título para a foto (ele também descreve a foto para quem usa leitor de tela).');
                $arq = Fotos::receber('foto');
                $novo = Fotos::criar($arq, $d);
                $lugar = (string) ($_POST['lugar'] ?? '');
                if ($lugar !== '' && isset(Conteudo::LUGARES[$lugar])) Fotos::definirLugar($lugar, $novo);
                Registro::acao('foto_enviada', $d['titulo'] . ' (' . round($arq['bytes'] / 1024) . ' KB)');
                avisar('Foto enviada' . ($d['na_galeria'] || $lugar ? ' e publicada no site.' : '. Ela está guardada só no painel (fora do site).'));
                $volta = !empty($_POST['depois_instagram']) ? 'fotos.php?aba=postadas&instagram=' . $novo : 'fotos.php?aba=postadas';
                break;

            case 'editar':
                Fotos::uma($id) ?? throw new InvalidArgumentException('Foto não encontrada.');
                $d = dadosFoto();
                if ($d['titulo'] === '') throw new InvalidArgumentException('O título não pode ficar vazio.');
                Fotos::atualizar($id, $d);
                Registro::acao('foto_editada', "#$id " . $d['titulo']);
                avisar('Foto atualizada.');
                break;

            case 'trocar_arquivo':
                $f = Fotos::uma($id) ?? throw new InvalidArgumentException('Foto não encontrada.');
                Fotos::trocarArquivo($id, Fotos::receber('foto'));
                Registro::acao('foto_reeditada', "#$id " . $f['titulo']);
                avisar('Edição salva. A foto nova já está no site onde a antiga aparecia.');
                break;

            case 'galeria':
                $f = Fotos::uma($id) ?? throw new InvalidArgumentException('Foto não encontrada.');
                Banco::q('UPDATE fotos SET na_galeria = ?, atualizado_em = ? WHERE id = ?', [$f['na_galeria'] ? 0 : 1, Banco::agora(), $id]);
                Registro::acao('foto_galeria', "#$id " . ($f['na_galeria'] ? 'tirada da galeria' : 'na galeria'));
                avisar($f['na_galeria'] ? 'A foto saiu da galeria do site.' : 'A foto agora aparece na galeria do site.');
                break;

            case 'destaque':
                $f = Fotos::uma($id) ?? throw new InvalidArgumentException('Foto não encontrada.');
                Banco::q('UPDATE fotos SET destaque = ?, na_galeria = 1, atualizado_em = ? WHERE id = ?', [$f['destaque'] ? 0 : 1, Banco::agora(), $id]);
                avisar($f['destaque'] ? 'Destaque removido.' : 'Foto em destaque na galeria (fica maior).');
                break;

            case 'mover':
                $lista = array_column(Banco::todos('SELECT id FROM fotos ORDER BY ordem, id DESC'), 'id');
                $pos = array_search($id, array_map('intval', $lista), true);
                $para = $pos === false ? false : $pos + (($_POST['direcao'] ?? '') === 'cima' ? -1 : 1);
                if ($pos !== false && isset($lista[$para])) {
                    [$lista[$pos], $lista[$para]] = [$lista[$para], $lista[$pos]];
                    foreach ($lista as $i => $fid) Banco::q('UPDATE fotos SET ordem = ? WHERE id = ?', [($i + 1) * 10, $fid]);
                }
                break;

            case 'lugar':
                $chave = (string) ($_POST['lugar'] ?? '');
                Fotos::definirLugar($chave, (int) ($_POST['foto_id'] ?? 0));
                Registro::acao('lugar_definido', Conteudo::LUGARES[$chave][0] . ' → foto #' . (int) $_POST['foto_id']);
                avisar('Pronto: a foto agora aparece em "' . Conteudo::LUGARES[$chave][0] . '".');
                $volta = ($_POST['voltar'] ?? '') === 'lugares' ? 'fotos.php?aba=lugares' : $volta;
                break;

            case 'lugar_remover':
                $chave = (string) ($_POST['lugar'] ?? '');
                if (isset(Conteudo::LUGARES[$chave])) {
                    Fotos::removerLugar($chave);
                    Registro::acao('lugar_removido', Conteudo::LUGARES[$chave][0]);
                    avisar('Foto removida de "' . Conteudo::LUGARES[$chave][0] . '". O site volta a mostrar o desenho padrão ali.');
                }
                $volta = 'fotos.php?aba=lugares';
                break;

            case 'par_novo':
                $titulo = Seguranca::texto($_POST['titulo'] ?? '', 120);
                if ($titulo === '') throw new InvalidArgumentException('Dê um nome para o antes e depois (ex.: Sala com rodapé e boiserie).');
                $cat = isset(Conteudo::CATEGORIAS[$_POST['categoria'] ?? '']) ? $_POST['categoria'] : 'rodape';
                $a = Fotos::receber('antes');
                try { $d = Fotos::receber('depois'); } catch (Throwable $e) { @unlink(Fotos::arquivoPrivado($a['arquivo'])); throw $e; }
                $idA = Fotos::criar($a, ['titulo' => $titulo . ' (antes)', 'categoria' => $cat, 'na_galeria' => 0]);
                $idD = Fotos::criar($d, ['titulo' => $titulo . ' (depois)', 'categoria' => $cat, 'na_galeria' => !empty($_POST['depois_galeria']) ? 1 : 0]);
                $ordem = (int) Banco::valor('SELECT COALESCE(MAX(ordem), 0) FROM pares') + 10;
                Banco::q('INSERT INTO pares (titulo, antes_id, depois_id, ordem, ativo, criado_em) VALUES (?, ?, ?, ?, 1, ?)', [$titulo, $idA, $idD, $ordem, Banco::agora()]);
                Registro::acao('par_criado', $titulo);
                avisar('Antes e depois publicado no site.');
                $volta = 'fotos.php?aba=antes-depois';
                break;

            case 'par_escolher':
                $idA = (int) ($_POST['antes_id'] ?? 0);
                $idD = (int) ($_POST['depois_id'] ?? 0);
                $titulo = Seguranca::texto($_POST['titulo'] ?? '', 120);
                if (!Fotos::uma($idA) || !Fotos::uma($idD)) throw new InvalidArgumentException('Escolha uma foto de antes e uma de depois.');
                if ($idA === $idD) throw new InvalidArgumentException('O antes e o depois precisam ser fotos diferentes.');
                if ($titulo === '') throw new InvalidArgumentException('Dê um nome para o antes e depois.');
                $ordem = (int) Banco::valor('SELECT COALESCE(MAX(ordem), 0) FROM pares') + 10;
                Banco::q('INSERT INTO pares (titulo, antes_id, depois_id, ordem, ativo, criado_em) VALUES (?, ?, ?, ?, 1, ?)', [$titulo, $idA, $idD, $ordem, Banco::agora()]);
                Registro::acao('par_criado', $titulo . ' (fotos já enviadas)');
                avisar('Antes e depois publicado no site.');
                $volta = 'fotos.php?aba=antes-depois';
                break;

            case 'par_editar':
                $titulo = Seguranca::texto($_POST['titulo'] ?? '', 120);
                if ($titulo === '') throw new InvalidArgumentException('O nome não pode ficar vazio.');
                Banco::q('UPDATE pares SET titulo = ?, ativo = ? WHERE id = ?', [$titulo, !empty($_POST['ativo']) ? 1 : 0, (int) ($_POST['par'] ?? 0)]);
                avisar('Antes e depois atualizado.');
                $volta = 'fotos.php?aba=antes-depois';
                break;

            case 'par_mover':
                $lista = array_map('intval', array_column(Banco::todos('SELECT id FROM pares ORDER BY ordem, id'), 'id'));
                $pid = (int) ($_POST['par'] ?? 0);
                $pos = array_search($pid, $lista, true);
                $para = $pos === false ? false : $pos + (($_POST['direcao'] ?? '') === 'cima' ? -1 : 1);
                if ($pos !== false && isset($lista[$para])) {
                    [$lista[$pos], $lista[$para]] = [$lista[$para], $lista[$pos]];
                    foreach ($lista as $i => $x) Banco::q('UPDATE pares SET ordem = ? WHERE id = ?', [($i + 1) * 10, $x]);
                }
                $volta = 'fotos.php?aba=antes-depois';
                break;

            case 'par_excluir':
                $par = Banco::um('SELECT * FROM pares WHERE id = ?', [(int) ($_POST['par'] ?? 0)]);
                if ($par) {
                    Banco::q('DELETE FROM pares WHERE id = ?', [$par['id']]);
                    if (!empty($_POST['apagar_fotos'])) { Fotos::excluir((int) $par['antes_id']); Fotos::excluir((int) $par['depois_id']); }
                    Registro::acao('par_excluido', $par['titulo']);
                    avisar('Antes e depois excluído' . (!empty($_POST['apagar_fotos']) ? ', com as duas fotos.' : '. As fotos continuam em Fotos postadas.'));
                }
                $volta = 'fotos.php?aba=antes-depois';
                break;

            case 'importar_site':
                $n = Fotos::importarDoSite();
                Registro::acao('fotos_importadas', "$n fotos do site");
                avisar($n ? "$n fotos do site agora estão no painel. Edite, destaque ou tire da galeria quando quiser." : 'As fotos do site já estão no painel.');
                break;

            case 'excluir':
                $f = Fotos::excluir($id);
                if ($f) {
                    Registro::acao('foto_excluida', "#$id " . $f['titulo']);
                    avisar('Foto excluída do painel e do site.');
                }
                break;

            case 'instagram_postar':
                $f = Fotos::uma($id) ?? throw new InvalidArgumentException('Foto não encontrada.');
                $legenda = Seguranca::texto($_POST['legenda'] ?? '', 2200);
                $jpeg = Fotos::receberJpegInstagram('ig');
                try {
                    $link = Instagram::publicar($jpeg, $legenda);
                } finally {
                    Fotos::apagarInstagram($jpeg);
                }
                Banco::q('UPDATE fotos SET legenda = ?, instagram_em = ?, instagram_link = ?, atualizado_em = ? WHERE id = ?', [$legenda, Banco::agora(), $link, Banco::agora(), $id]);
                Registro::acao('instagram_postado', "#$id " . $f['titulo']);
                avisar('Publicado no Instagram!');
                break;

            case 'instagram_marcar':
                $f = Fotos::uma($id) ?? throw new InvalidArgumentException('Foto não encontrada.');
                $legenda = Seguranca::texto($_POST['legenda'] ?? $f['legenda'], 2200);
                Banco::q('UPDATE fotos SET legenda = ?, instagram_em = ?, atualizado_em = ? WHERE id = ?', [$legenda, Banco::agora(), Banco::agora(), $id]);
                Registro::acao('instagram_manual', "#$id " . $f['titulo']);
                avisar('Marcada como postada no Instagram.');
                break;

            case 'instagram_config':
                $volta = 'fotos.php?aba=instagram';
                if (!Autenticacao::confirmarSenha($u, (string) ($_POST['senha_atual'] ?? ''))) throw new InvalidArgumentException('Senha incorreta.');
                $conta = preg_replace('/\D/', '', (string) ($_POST['conta'] ?? '')) ?? '';
                $token = trim((string) ($_POST['token'] ?? ''));
                $site = rtrim(trim((string) ($_POST['endereco_site'] ?? '')), '/');
                if (!preg_match('/^\d{5,25}$/', $conta)) throw new InvalidArgumentException('O ID da conta do Instagram tem só números (ex.: 17841400000000000).');
                if ($site !== '' && !preg_match('#^https://[a-z0-9.\-]+(:\d+)?$#i', $site)) throw new InvalidArgumentException('Endereço do site: use só o domínio com https, ex.: https://formiart.com.br');
                if ($token === '' && Ajustes::lerSecreto('instagram_token') === '') throw new InvalidArgumentException('Cole o token de acesso.');
                if ($token !== '' && !preg_match('/^[A-Za-z0-9_\-|.]{40,600}$/', $token)) throw new InvalidArgumentException('O token parece incompleto. Copie de novo, inteiro.');
                Ajustes::salvar('instagram_conta', $conta);
                Ajustes::salvar('endereco_site', $site);
                if ($token !== '') Ajustes::salvarSecreto('instagram_token', $token);
                Registro::acao('instagram_configurado', 'Conta ' . $conta);
                try {
                    $nome = Instagram::testar($conta, Ajustes::lerSecreto('instagram_token'));
                    Ajustes::salvar('instagram_usuario', $nome);
                    avisar('Instagram conectado' . ($nome ? ' como @' . $nome : '') . '.');
                } catch (Throwable $e) {
                    Ajustes::salvar('instagram_usuario', '');
                    avisar('Dados salvos, mas o teste falhou: ' . $e->getMessage(), 'alerta');
                }
                break;

            case 'instagram_desconectar':
                $volta = 'fotos.php?aba=instagram';
                foreach (['instagram_conta', 'instagram_token', 'instagram_usuario'] as $k) Ajustes::salvar($k, '');
                Registro::acao('instagram_desconectado');
                avisar('Instagram desconectado. O token foi apagado do painel.');
                break;
        }
        Conteudo::publicar();
    } catch (InvalidArgumentException $e) {
        avisar($e->getMessage(), 'erro');
        if ($acao === 'enviar') $volta = 'fotos.php?aba=enviar';
    } catch (RuntimeException $e) {
        error_log('Fotos: ' . $e->getMessage());
        avisar($e->getMessage(), 'erro');
    }
    redirecionar($volta);
}

// ---------- Dados para a tela ----------
$fotos = Fotos::todas();
$usos = Fotos::usos();
$lugares = Fotos::lugares();
$porId = array_column($fotos, null, 'id');
$filtro = (string) ($_GET['filtro'] ?? '');
$FILTROS = ['' => 'Todas', 'galeria' => 'Na galeria', 'lugares' => 'Em lugares do site', 'fora' => 'Fora do site', 'sem_instagram' => 'Não postadas no Instagram'];
$emLugar = array_flip(array_values($lugares));
$visiveis = array_values(array_filter($fotos, function ($f) use ($filtro, $emLugar) {
    return match ($filtro) {
        'galeria' => (bool) $f['na_galeria'],
        'lugares' => isset($emLugar[$f['id']]),
        'fora' => !$f['na_galeria'] && !isset($emLugar[$f['id']]),
        'sem_instagram' => !$f['instagram_em'],
        default => true,
    };
}));
$igPronto = Instagram::configurado();
$abrirInstagram = (int) ($_GET['instagram'] ?? 0);
$lugarInicial = isset(Conteudo::LUGARES[$_GET['lugar'] ?? '']) ? $_GET['lugar'] : '';

function seletorCategoria(string $atual = ''): string
{
    $h = '<select name="categoria" required>';
    foreach (Conteudo::CATEGORIAS as $k => $r) $h .= '<option value="' . e($k) . '"' . ($k === $atual ? ' selected' : '') . '>' . e($r) . '</option>';
    return $h . '</select>';
}

/** Área de enviar foto com prévia, conversão e editor (usa assets/fotos.js). */
function campoFoto(string $nome, string $lado = '', bool $obrigatorio = true): void
{ ?>
  <label class="soltar" data-soltar>
    <input type="file" name="<?= e($nome) ?>" accept="image/jpeg,image/png,image/webp"<?= $obrigatorio ? ' required' : '' ?> data-arquivo>
    <span class="soltar__vazio">
      <svg aria-hidden="true" width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 6"/><circle cx="15.5" cy="9" r="1.5"/></svg>
      <strong>Escolha ou arraste uma foto</strong>
      <small>JPG, PNG ou WebP, até 12 MB. Pode mandar direto do celular.</small>
    </span>
    <img class="soltar__previa" alt="Prévia da foto escolhida" hidden data-previa>
  </label>
  <div class="envio__info" hidden data-info>
    <p class="envio__peso" data-peso></p>
    <div class="acoes">
      <button type="button" class="botao botao--linha" data-abrir-editor>Editar foto</button>
      <button type="button" class="botao botao--linha" data-trocar>Escolher outra</button>
      <span class="selo-estado" data-estado>Usando como está</span>
    </div>
  </div>
<?php }

function tamanho(int $bytes): string
{
    return $bytes >= 1048576 ? number_format($bytes / 1048576, 1, ',', '.') . ' MB' : max(1, (int) round($bytes / 1024)) . ' KB';
}

topo('Fotos', $u, 'fotos');
?>
<header class="cabeca">
  <h1>Fotos</h1>
  <a class="botao botao--laranja" href="fotos.php?aba=enviar">Enviar foto</a>
</header>
<p class="introducao">As fotos ficam guardadas no painel, fora do site. Só vão para o site as que você colocar na galeria ou em algum lugar da página. Tirou do site, a cópia pública é apagada na hora.</p>

<nav class="abas" aria-label="Seções de fotos">
  <?php foreach (ABAS as $k => $r): ?>
    <a href="fotos.php?aba=<?= e($k) ?>" class="<?= $aba === $k ? 'ativo' : '' ?>"<?= $aba === $k ? ' aria-current="page"' : '' ?>><?= e($r) ?><?= $k === 'postadas' ? ' (' . count($fotos) . ')' : '' ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($aba === 'enviar'): ?>
<!-- =================== ENVIAR =================== -->
<form method="post" enctype="multipart/form-data" class="envio" data-envio>
  <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="enviar">
  <section class="cartao envio__foto" data-envio-foto>
    <?php campoFoto('foto'); ?>
  </section>

  <section class="cartao formulario">
    <label class="campo">Título<input name="titulo" maxlength="120" required placeholder="Ex.: Rodapé alto na sala"></label>
    <div class="formulario--grade">
      <label class="campo">Categoria<?= seletorCategoria() ?></label>
      <label class="campo">Etiqueta (opcional)<input name="rotulo" maxlength="40" placeholder="Ex.: Roda-teto"></label>
    </div>
    <label class="campo">Legenda para o Instagram (opcional)
      <textarea name="legenda" maxlength="2200" rows="4" placeholder="Ex.: Rodapé de 15 cm da Santa Luzia instalado na sala. Orçamento pelo link da bio." data-contador></textarea>
    </label>
    <fieldset class="grupo">
      <legend>Onde mostrar no site</legend>
      <label class="marcar"><input type="checkbox" name="na_galeria" value="1" checked> Na galeria de obras</label>
      <label class="marcar"><input type="checkbox" name="destaque" value="1"> Em destaque na galeria (fica maior)</label>
      <label class="campo">Usar também em
        <select name="lugar">
          <option value="">Nenhum outro lugar</option>
          <?php foreach (Conteudo::LUGARES as $k => [$nome]): ?><option value="<?= e($k) ?>"<?= $k === $lugarInicial ? ' selected' : '' ?>><?= e($nome) ?><?= isset($lugares[$k]) ? ' (troca a atual)' : '' ?></option><?php endforeach; ?>
        </select>
      </label>
      <p class="dica">Desmarque tudo para guardar a foto só no painel, sem aparecer no site.</p>
    </fieldset>
    <label class="marcar"><input type="checkbox" name="depois_instagram" value="1"> Preparar para o Instagram depois de enviar</label>
    <button class="botao botao--laranja botao--grande" type="submit" data-enviar>Enviar e publicar</button>
  </section>
</form>

<?php elseif ($aba === 'postadas'): ?>
<!-- =================== POSTADAS =================== -->
<nav class="filtros" aria-label="Filtrar fotos">
  <?php foreach ($FILTROS as $k => $r): ?><a href="fotos.php?aba=postadas<?= $k ? '&filtro=' . e($k) : '' ?>" class="<?= $filtro === $k ? 'ativo' : '' ?>"><?= e($r) ?></a><?php endforeach; ?>
</nav>
<?php if (!$fotos): ?>
  <section class="cartao vazio-grande">
    <p><strong>O site já tem <?= count(Conteudo::FOTOS_SITE) ?> fotos de obras.</strong> Traga elas para o painel para editar, destacar, mudar a ordem ou postar no Instagram.</p>
    <div class="acoes acoes--centro">
      <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="importar_site"><button class="botao botao--laranja" type="submit">Trazer as fotos do site</button></form>
      <a class="botao botao--linha" href="fotos.php?aba=enviar">Enviar foto nova</a>
    </div>
  </section>
<?php elseif (!$visiveis): ?>
  <p class="vazio">Nenhuma foto neste filtro.</p>
<?php endif; ?>
<div class="galeria-painel">
  <?php foreach ($visiveis as $f): $fid = (int) $f['id']; $src = Fotos::urlPainel($f); $onde = $usos[$fid] ?? []; ?>
  <article class="foto-cartao<?= $onde ? '' : ' foto-cartao--fora' ?>" id="foto-<?= $fid ?>">
    <div class="foto-cartao__img"><img src="<?= e($src) ?>" alt="<?= e($f['titulo']) ?>" loading="lazy" width="<?= (int) $f['largura'] ?>" height="<?= (int) $f['altura'] ?>"></div>
    <div class="foto-cartao__corpo">
      <h3><?= e($f['titulo'] ?: 'Sem título') ?></h3>
      <p class="foto-cartao__meta"><?= e(Conteudo::CATEGORIAS[$f['categoria']] ?? '') ?> · <?= (int) $f['largura'] ?>×<?= (int) $f['altura'] ?> · <?= e(tamanho((int) $f['bytes'])) ?></p>
      <ul class="usos">
        <?php if (!$onde): ?><li class="uso uso--fora">Só no painel</li><?php endif; ?>
        <?php foreach ($onde as $o): ?><li class="uso"><?= e($o) ?></li><?php endforeach; ?>
        <?php if ($f['instagram_em']): ?><li class="uso uso--ig"><?= $f['instagram_link'] ? '<a href="' . e($f['instagram_link']) . '" target="_blank" rel="noopener noreferrer">' : '' ?>Instagram · <?= e(date('d/m', strtotime($f['instagram_em']))) ?><?= $f['instagram_link'] ? '</a>' : '' ?></li><?php endif; ?>
      </ul>
      <div class="foto-cartao__acoes">
        <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="galeria"><input type="hidden" name="id" value="<?= $fid ?>"><button class="botao botao--mini" type="submit"><?= $f['na_galeria'] ? 'Tirar da galeria' : 'Pôr na galeria' ?></button></form>
        <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="destaque"><input type="hidden" name="id" value="<?= $fid ?>"><button class="botao botao--mini" type="submit" aria-pressed="<?= $f['destaque'] ? 'true' : 'false' ?>"><?= $f['destaque'] ? 'Tirar destaque' : 'Destacar' ?></button></form>
        <button type="button" class="botao botao--mini" data-editar-foto="<?= $fid ?>" data-src="<?= e($src) ?>">Editar foto</button>
        <button type="button" class="botao botao--mini botao--ig" data-instagram="<?= $fid ?>" data-src="<?= e($src) ?>" data-legenda="<?= e($f['legenda']) ?>"<?= $abrirInstagram === $fid ? ' data-abrir-agora' : '' ?>>Instagram</button>
      </div>
      <details class="foto-cartao__mais">
        <summary>Editar dados, lugar no site, ordem ou excluir</summary>
        <form method="post" class="formulario">
          <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="editar"><input type="hidden" name="id" value="<?= $fid ?>">
          <label class="campo">Título<input name="titulo" maxlength="120" required value="<?= e($f['titulo']) ?>"></label>
          <div class="formulario--grade">
            <label class="campo">Categoria<?= seletorCategoria($f['categoria']) ?></label>
            <label class="campo">Etiqueta<input name="rotulo" maxlength="40" value="<?= e($f['rotulo']) ?>"></label>
          </div>
          <label class="campo">Legenda do Instagram<textarea name="legenda" maxlength="2200" rows="3" data-contador><?= e($f['legenda']) ?></textarea></label>
          <input type="hidden" name="ordem" value="<?= (int) $f['ordem'] ?>">
          <label class="marcar"><input type="checkbox" name="na_galeria" value="1"<?= $f['na_galeria'] ? ' checked' : '' ?>> Na galeria</label>
          <label class="marcar"><input type="checkbox" name="destaque" value="1"<?= $f['destaque'] ? ' checked' : '' ?>> Destaque na galeria</label>
          <button class="botao botao--laranja" type="submit">Salvar</button>
        </form>
        <form method="post" class="em-linha">
          <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="lugar"><input type="hidden" name="foto_id" value="<?= $fid ?>">
          <label class="campo">Mostrar também em
            <select name="lugar" required>
              <?php foreach (Conteudo::LUGARES as $k => [$nome]): ?><option value="<?= e($k) ?>"><?= e($nome) ?><?= ($lugares[$k] ?? 0) === $fid ? ' (já está)' : '' ?></option><?php endforeach; ?>
            </select>
          </label>
          <button class="botao botao--linha" type="submit">Usar aqui</button>
        </form>
        <div class="em-linha">
          <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="mover"><input type="hidden" name="direcao" value="cima"><input type="hidden" name="id" value="<?= $fid ?>"><button class="botao botao--mini" type="submit">Mover para antes</button></form>
          <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="mover"><input type="hidden" name="direcao" value="baixo"><input type="hidden" name="id" value="<?= $fid ?>"><button class="botao botao--mini" type="submit">Mover para depois</button></form>
          <form method="post" data-confirmar="Excluir esta foto do painel e do site? Não dá para desfazer."><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= $fid ?>"><button class="botao botao--mini botao--perigo" type="submit">Excluir foto</button></form>
        </div>
      </details>
    </div>
  </article>
  <?php endforeach; ?>
</div>

<!-- Formulários escondidos usados pelo editor e pelo Instagram -->
<form method="post" enctype="multipart/form-data" hidden data-form-trocar>
  <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="trocar_arquivo"><input type="hidden" name="id" value=""><input type="file" name="foto">
</form>
<form method="post" enctype="multipart/form-data" hidden data-form-instagram>
  <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="instagram_postar"><input type="hidden" name="id" value=""><input type="hidden" name="legenda" value=""><input type="file" name="ig">
</form>
<form method="post" hidden data-form-instagram-marcar>
  <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="instagram_marcar"><input type="hidden" name="id" value=""><input type="hidden" name="legenda" value="">
</form>

<dialog class="janela janela--ig" data-janela-ig aria-labelledby="ig-titulo">
  <div class="janela__topo"><h2 id="ig-titulo">Postar no Instagram</h2><button type="button" class="fechar" data-fechar aria-label="Fechar">×</button></div>
  <div class="ig">
    <div class="ig__previa"><canvas data-ig-canvas aria-label="Como a foto vai ficar no Instagram"></canvas><p class="dica" data-ig-peso></p></div>
    <div class="ig__lado formulario">
      <fieldset class="grupo">
        <legend>Formato</legend>
        <div class="opcoes" role="radiogroup">
          <label><input type="radio" name="ig_formato" value="4:5" checked> Em pé 4:5</label>
          <label><input type="radio" name="ig_formato" value="1:1"> Quadrado</label>
          <label><input type="radio" name="ig_formato" value="1.91:1"> Deitado</label>
        </div>
        <div class="opcoes" role="radiogroup">
          <label><input type="radio" name="ig_encaixe" value="cortar" checked> Cortar para caber</label>
          <label><input type="radio" name="ig_encaixe" value="bordas"> Foto inteira com bordas</label>
        </div>
      </fieldset>
      <label class="campo">Legenda<textarea maxlength="2200" rows="6" data-ig-legenda data-contador></textarea></label>
      <?php if ($igPronto): ?>
        <button type="button" class="botao botao--laranja" data-ig-postar>Postar agora no Instagram</button>
      <?php else: ?>
        <p class="aviso aviso--info">Para postar direto daqui, conecte o Instagram na aba <a href="fotos.php?aba=instagram">Instagram</a>. Por enquanto, use os botões abaixo.</p>
      <?php endif; ?>
      <div class="acoes">
        <button type="button" class="botao botao--linha" data-ig-compartilhar hidden>Abrir no app (celular)</button>
        <button type="button" class="botao botao--linha" data-ig-baixar>Baixar foto</button>
        <button type="button" class="botao botao--linha" data-ig-copiar>Copiar legenda</button>
      </div>
      <button type="button" class="link-acao" data-ig-marcar>Já postei: marcar como postada</button>
    </div>
  </div>
</dialog>

<?php elseif ($aba === 'antes-depois'): $pares = Banco::todos('SELECT * FROM pares ORDER BY ordem, id'); ?>
<!-- =================== ANTES E DEPOIS =================== -->
<div class="colunas colunas--resumo">
  <form method="post" enctype="multipart/form-data" class="cartao formulario">
    <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="par_novo">
    <h2>Novo antes e depois</h2>
    <label class="campo">Nome da obra<input name="titulo" maxlength="120" required placeholder="Ex.: Sala com rodapé alto e boiserie"></label>
    <div class="pares-envio">
      <div class="par-lado" data-envio-foto="antes"><strong><span>ANTES</span> Como estava</strong><?php campoFoto('antes', 'antes'); ?></div>
      <div class="par-lado par-lado--depois" data-envio-foto="depois"><strong><span>DEPOIS</span> Como ficou</strong><?php campoFoto('depois', 'depois'); ?></div>
    </div>
    <div class="comparar" data-comparar data-previa-par hidden>
      <img class="comparar__depois" alt="Depois">
      <img class="comparar__antes" alt="Antes">
      <span class="comparar__barra" aria-hidden="true"></span>
      <span class="comparar__rotulo comparar__rotulo--antes">Antes</span><span class="comparar__rotulo comparar__rotulo--depois">Depois</span>
      <input type="range" min="0" max="100" value="50" aria-label="Arraste para comparar">
    </div>
    <div class="formulario--grade">
      <label class="campo">Serviço<?= seletorCategoria() ?></label>
      <label class="marcar"><input type="checkbox" name="depois_galeria" value="1" checked> Pôr a foto de depois também na galeria</label>
    </div>
    <button class="botao botao--laranja botao--grande" type="submit" data-enviar>Publicar antes e depois</button>
  </form>

  <section class="cartao">
    <h2>Como fotografar</h2>
    <ol class="dicas-foto">
      <li><strong>Antes de começar a obra</strong>, tire a foto do ambiente vazio ou como está.</li>
      <li>Marque onde ficou: fique no <strong>mesmo lugar</strong>, na mesma altura (de pé, celular na altura do peito).</li>
      <li>Use o <strong>mesmo zoom</strong> e a câmera deitada nas duas fotos.</li>
      <li>Depois de pronto, tire a foto de novo <strong>do mesmo ponto</strong>, com a mesma luz (de dia, cortinas abertas).</li>
      <li>Se ficaram um pouco diferentes, use <em>Editar foto › Corte</em> com o mesmo formato (ex.: Deitado 4:3) nas duas.</li>
    </ol>
    <p class="dica">O site mostra um comparador com barra para arrastar. Com mais de um antes e depois, aparecem botões para o visitante trocar de obra.</p>
    <?php if (count($fotos) >= 2): ?>
    <details class="escolher">
      <summary class="botao botao--linha">Montar com fotos já enviadas</summary>
      <form method="post" class="escolher__form">
        <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="par_escolher">
        <label class="campo">Nome da obra<input name="titulo" maxlength="120" required></label>
        <strong>Antes</strong>
        <div class="miniaturas" role="radiogroup" aria-label="Foto de antes"><?php foreach ($fotos as $f): ?><label class="miniatura"><input type="radio" name="antes_id" value="<?= (int) $f['id'] ?>" required><img src="<?= e(Fotos::urlPainel($f)) ?>" alt="<?= e($f['titulo']) ?>" loading="lazy"></label><?php endforeach; ?></div>
        <strong>Depois</strong>
        <div class="miniaturas" role="radiogroup" aria-label="Foto de depois"><?php foreach ($fotos as $f): ?><label class="miniatura"><input type="radio" name="depois_id" value="<?= (int) $f['id'] ?>" required><img src="<?= e(Fotos::urlPainel($f)) ?>" alt="<?= e($f['titulo']) ?>" loading="lazy"></label><?php endforeach; ?></div>
        <button class="botao botao--laranja" type="submit">Publicar</button>
      </form>
    </details>
    <?php endif; ?>
  </section>
</div>

<h2 class="titulo-secao">No site (<?= count($pares) ?>)</h2>
<?php if (!$pares): ?>
  <section class="cartao vazio-grande"><p><strong>Nenhum antes e depois ainda.</strong> Enquanto não houver, a seção fica escondida no site (nada de foto de exemplo).</p></section>
<?php else: ?>
<div class="lista-pares">
  <?php foreach ($pares as $i => $par): $fa = $porId[$par['antes_id']] ?? null; $fd = $porId[$par['depois_id']] ?? null; if (!$fa || !$fd) continue; ?>
  <article class="cartao par-cartao<?= $par['ativo'] ? '' : ' par-cartao--oculto' ?>">
    <div class="comparar" data-comparar>
      <img class="comparar__depois" src="<?= e(Fotos::urlPainel($fd)) ?>" alt="Depois" loading="lazy">
      <img class="comparar__antes" src="<?= e(Fotos::urlPainel($fa)) ?>" alt="Antes" loading="lazy">
      <span class="comparar__barra" aria-hidden="true"></span>
      <span class="comparar__rotulo comparar__rotulo--antes">Antes</span><span class="comparar__rotulo comparar__rotulo--depois">Depois</span>
      <input type="range" min="0" max="100" value="50" aria-label="Arraste para comparar">
    </div>
    <div class="par-cartao__corpo">
      <form method="post" class="formulario">
        <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="par_editar"><input type="hidden" name="par" value="<?= (int) $par['id'] ?>">
        <label class="campo">Nome<input name="titulo" maxlength="120" required value="<?= e($par['titulo']) ?>"></label>
        <div class="faq-item__rodape">
          <label class="marcar"><input type="checkbox" name="ativo" value="1"<?= $par['ativo'] ? ' checked' : '' ?>> Mostrar no site</label>
          <button class="botao botao--linha" type="submit">Salvar</button>
        </div>
      </form>
      <div class="em-linha">
        <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="par_mover"><input type="hidden" name="direcao" value="cima"><input type="hidden" name="par" value="<?= (int) $par['id'] ?>"><button class="seta" type="submit" aria-label="Mostrar antes"<?= $i === 0 ? ' disabled' : '' ?>>↑</button></form>
        <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="par_mover"><input type="hidden" name="direcao" value="baixo"><input type="hidden" name="par" value="<?= (int) $par['id'] ?>"><button class="seta" type="submit" aria-label="Mostrar depois"<?= $i === count($pares) - 1 ? ' disabled' : '' ?>>↓</button></form>
        <form method="post" data-confirmar="Excluir este antes e depois do site?"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="par_excluir"><input type="hidden" name="par" value="<?= (int) $par['id'] ?>"><label class="marcar"><input type="checkbox" name="apagar_fotos" value="1"> apagar as fotos</label><button class="link-acao link-acao--perigo" type="submit">Excluir</button></form>
      </div>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php elseif ($aba === 'lugares'): ?>
<!-- =================== LUGARES =================== -->
<p class="dica">Estas são as fotos que aparecem agora em cada parte do site. Para trocar, escolha uma foto da sua biblioteca ou envie uma nova.</p>
<div class="lugares">
  <?php foreach (Conteudo::LUGARES as $k => [$nome, $onde, $formato]):
    $atual = isset($lugares[$k]) ? ($porId[$lugares[$k]] ?? null) : null;
    $padrao = !$atual && isset(Conteudo::LUGARES_PADRAO[$k]) && is_file(rtrim((string) cfg('pasta_site'), '/') . '/assets/img/' . Conteudo::LUGARES_PADRAO[$k])
        ? '../assets/img/' . preg_replace('/\.webp$/', '-480.webp', Conteudo::LUGARES_PADRAO[$k]) : null; ?>
  <section class="cartao lugar" id="lugar-<?= e($k) ?>">
    <div class="lugar__img">
      <?php if ($atual): ?><img src="<?= e(Fotos::urlPainel($atual)) ?>" alt="<?= e($atual['titulo']) ?>" loading="lazy"><span class="lugar__selo">Escolhida no painel</span>
      <?php elseif ($padrao): ?><img src="<?= e($padrao) ?>" alt="Foto que já vem no site" loading="lazy"><span class="lugar__selo lugar__selo--padrao">Foto do site</span>
      <?php else: ?><span>Sem foto: mostra só a cor do bloco</span><?php endif; ?>
    </div>
    <div class="lugar__corpo">
      <h2><?= e($nome) ?></h2>
      <p class="dica"><?= e($onde) ?> Formato ideal: <?= e($formato) ?>.</p>
      <?php if ($fotos): ?>
      <details class="escolher">
        <summary class="botao botao--linha"><?= $atual ? 'Trocar foto' : 'Escolher foto' ?></summary>
        <form method="post" class="escolher__form">
          <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="lugar"><input type="hidden" name="lugar" value="<?= e($k) ?>"><input type="hidden" name="voltar" value="lugares">
          <div class="miniaturas" role="radiogroup" aria-label="Fotos">
            <?php foreach ($fotos as $f): ?>
              <label class="miniatura"><input type="radio" name="foto_id" value="<?= (int) $f['id'] ?>" required<?= $atual && (int) $atual['id'] === (int) $f['id'] ? ' checked' : '' ?>><img src="<?= e(Fotos::urlPainel($f)) ?>" alt="<?= e($f['titulo']) ?>" loading="lazy"></label>
            <?php endforeach; ?>
          </div>
          <button class="botao botao--laranja" type="submit">Usar a foto escolhida</button>
        </form>
      </details>
      <?php endif; ?>
      <div class="acoes">
        <a class="link-acao" href="fotos.php?aba=enviar&amp;lugar=<?= e($k) ?>">Enviar foto nova para cá</a>
        <?php if ($atual): ?>
          <form method="post"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="lugar_remover"><input type="hidden" name="lugar" value="<?= e($k) ?>"><button class="link-acao link-acao--perigo" type="submit">Remover daqui</button></form>
        <?php endif; ?>
      </div>
    </div>
  </section>
  <?php endforeach; ?>
</div>

<?php else: ?>
<!-- =================== INSTAGRAM =================== -->
<?php $igUsuario = Ajustes::ler('instagram_usuario'); ?>
<div class="colunas">
  <section class="cartao">
    <h2>Conexão</h2>
    <?php if ($igPronto): ?>
      <p class="estado estado--ok">Conectado<?= $igUsuario ? ' como @' . e($igUsuario) : '' ?>. As fotos podem ser postadas direto do painel.</p>
    <?php else: ?>
      <p class="estado estado--alerta">Não conectado. Ainda dá para postar pelo celular: o painel prepara a foto no tamanho certo e copia a legenda.</p>
    <?php endif; ?>
    <form method="post" class="formulario" autocomplete="off">
      <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="instagram_config">
      <label class="campo">ID da conta do Instagram (só números)<input name="conta" inputmode="numeric" maxlength="25" value="<?= e(Instagram::conta()) ?>" placeholder="17841400000000000"></label>
      <label class="campo">Token de acesso <?= Ajustes::lerSecreto('instagram_token') !== '' ? '<small>(guardado e cifrado; deixe vazio para manter)</small>' : '' ?><input type="password" name="token" maxlength="600" autocomplete="new-password" spellcheck="false"></label>
      <label class="campo">Endereço do site (com https)<input name="endereco_site" maxlength="120" value="<?= e(Instagram::enderecoSite()) ?>" placeholder="https://formiart.com.br"></label>
      <label class="campo">Sua senha do painel<input type="password" name="senha_atual" required autocomplete="current-password"></label>
      <button class="botao botao--laranja" type="submit">Salvar e testar</button>
    </form>
    <?php if (Instagram::conta() !== ''): ?>
      <form method="post" data-confirmar="Desconectar o Instagram e apagar o token do painel?"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="instagram_desconectar"><button class="link-acao link-acao--perigo" type="submit">Desconectar e apagar o token</button></form>
    <?php endif; ?>
  </section>
  <section class="cartao">
    <h2>Como conectar</h2>
    <ol class="passos">
      <li>No app do Instagram da Formi Art: <strong>Configurações › Tipo de conta › Mudar para conta profissional</strong> (Empresa).</li>
      <li>Ligue a conta a uma <strong>Página do Facebook</strong> da Formi Art (Central de Contas).</li>
      <li>Em <strong>developers.facebook.com</strong>, crie um app do tipo <em>Empresa</em> e adicione o produto <em>Instagram</em> (API com login do Facebook).</li>
      <li>Gere um <strong>token de longa duração</strong> com as permissões <code>instagram_basic</code>, <code>instagram_content_publish</code> e <code>pages_show_list</code>, e copie o <strong>ID da conta do Instagram</strong>.</li>
      <li>Cole aqui, junto com o endereço do site já publicado (o Instagram baixa a foto por esse endereço, por isso não funciona no computador local).</li>
    </ol>
    <p class="dica">O token fica cifrado no banco, nunca vai para o site e só pode ser trocado com a sua senha. O token de longa duração vale cerca de 60 dias: quando vencer, gere outro e cole aqui.</p>
  </section>
</div>
<?php endif; ?>

<!-- Editor de fotos (usado no envio e em "Editar foto") -->
<dialog class="janela janela--editor" data-editor aria-labelledby="editor-titulo">
  <div class="janela__topo"><h2 id="editor-titulo">Editar foto</h2><button type="button" class="fechar" data-fechar aria-label="Fechar">×</button></div>
  <div class="editor">
    <div class="editor__palco" data-palco><canvas data-tela aria-label="Foto em edição. Arraste para escolher o corte."></canvas></div>
    <div class="editor__ferramentas">
      <fieldset class="grupo">
        <legend>Corte</legend>
        <div class="chips" data-proporcoes>
          <button type="button" class="chip" data-proporcao="0" aria-pressed="true">Livre</button>
          <button type="button" class="chip" data-proporcao="1">Quadrado</button>
          <button type="button" class="chip" data-proporcao="0.8">Em pé 4:5</button>
          <button type="button" class="chip" data-proporcao="1.3333">Deitado 4:3</button>
          <button type="button" class="chip" data-proporcao="1.7778">Largo 16:9</button>
          <button type="button" class="chip" data-proporcao="2">Faixa 2:1</button>
        </div>
        <p class="dica">Arraste na foto para escolher o corte. Puxe os cantos para ajustar.</p>
      </fieldset>
      <fieldset class="grupo">
        <legend>Girar</legend>
        <div class="chips">
          <button type="button" class="chip" data-girar="-90">↺ Esquerda</button>
          <button type="button" class="chip" data-girar="90">↻ Direita</button>
          <button type="button" class="chip" data-espelhar>⇋ Espelhar</button>
        </div>
      </fieldset>
      <fieldset class="grupo">
        <legend>Luz e cor</legend>
        <label class="deslizar">Brilho <output data-saida="brilho">0</output><input type="range" min="-100" max="100" value="0" data-ajuste="brilho"></label>
        <label class="deslizar">Contraste <output data-saida="contraste">0</output><input type="range" min="-100" max="100" value="0" data-ajuste="contraste"></label>
        <label class="deslizar">Saturação <output data-saida="saturacao">0</output><input type="range" min="-100" max="100" value="0" data-ajuste="saturacao"></label>
        <label class="deslizar">Temperatura <output data-saida="temperatura">0</output><input type="range" min="-100" max="100" value="0" data-ajuste="temperatura"></label>
        <label class="deslizar">Sombras <output data-saida="sombras">0</output><input type="range" min="-100" max="100" value="0" data-ajuste="sombras"></label>
      </fieldset>
      <div class="acoes">
        <button type="button" class="botao botao--linha" data-desfazer>Desfazer tudo</button>
        <button type="button" class="botao botao--laranja" data-aplicar>Aplicar edição</button>
      </div>
    </div>
  </div>
</dialog>
<?php fim();
