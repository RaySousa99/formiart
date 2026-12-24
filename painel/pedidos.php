<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

const STATUS = ['novo' => 'Novo', 'respondido' => 'Respondido', 'fechado' => 'Fechado', 'perdido' => 'Não fechou'];

/** Pedido com os dados do cliente decifrados (no banco eles ficam cifrados). */
function abrirPedido(array $p): array
{
    foreach (['nome', 'telefone', 'local', 'mensagem', 'nota'] as $c) $p[$c] = Seguranca::decifrarDado($p[$c] ?? '');
    return $p;
}

// ---------- Ações ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    try {
        if ($acao === 'status' && isset(STATUS[$_POST['status'] ?? ''])) {
            Banco::q('UPDATE pedidos SET status = ?, atualizado_em = ? WHERE id = ?', [$_POST['status'], Banco::agora(), $id]);
            Registro::acao('pedido_status', "Pedido #$id → " . $_POST['status']);
            avisar('Status atualizado.');
            redirecionar('pedidos.php?ver=' . $id);
        }
        if ($acao === 'nota') {
            $nota = Seguranca::texto($_POST['nota'] ?? '', 2000);
            Banco::q('UPDATE pedidos SET nota = ?, atualizado_em = ? WHERE id = ?', [Seguranca::cifrarDado($nota), Banco::agora(), $id]);
            avisar('Anotação salva (só a equipe vê).');
            redirecionar('pedidos.php?ver=' . $id);
        }
        if ($acao === 'excluir') {
            Banco::q('DELETE FROM pedidos WHERE id = ?', [$id]);
            Registro::acao('pedido_excluido', "Pedido #$id");
            avisar('Pedido excluído.');
            redirecionar('pedidos.php');
        }
        if ($acao === 'limpar_antigos') {
            $n = Banco::q('DELETE FROM pedidos WHERE criado_em < ?', [date('Y-m-d H:i:s', strtotime('-12 months'))])->rowCount();
            Registro::acao('pedidos_limpos', "$n pedidos com mais de 12 meses");
            avisar("$n pedidos antigos excluídos.");
            redirecionar('pedidos.php');
        }
        if ($acao === 'exportar') {
            // Planilha com dados pessoais de clientes: pede a senha de novo
            if (!Autenticacao::confirmarSenha($u, (string) ($_POST['senha_atual'] ?? ''))) throw new InvalidArgumentException('Senha incorreta. A planilha não foi gerada.');
            Registro::acao('pedidos_exportados', 'CSV');
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="pedidos-formi-art-' . date('Y-m-d') . '.csv"');
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");
            // Evita "injeção de fórmula" ao abrir no Excel
            $seguro = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
            fputcsv($saida, ['Data', 'Nome', 'WhatsApp', 'Local', 'Serviços', 'Mensagem', 'Status', 'Anotação'], ';');
            foreach (Banco::todos('SELECT * FROM pedidos ORDER BY id DESC') as $p) {
                $p = abrirPedido($p);
                fputcsv($saida, array_map($seguro, [formatarData($p['criado_em']), $p['nome'], $p['telefone'], $p['local'], $p['servicos'], $p['mensagem'], STATUS[$p['status']] ?? $p['status'], $p['nota']]), ';');
            }
            exit;
        }
    } catch (InvalidArgumentException $e) {
        avisar($e->getMessage(), 'erro');
    }
    redirecionar('pedidos.php');
}

// ---------- Visualização ----------
$filtro = isset(STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '';
$busca = mb_strtolower(Seguranca::texto($_GET['q'] ?? '', 60));
$contagem = ['' => 0];
foreach (Banco::todos('SELECT status, COUNT(*) n FROM pedidos GROUP BY status') as $c) { $contagem[$c['status']] = (int) $c['n']; $contagem[''] += (int) $c['n']; }

const POR_PAGINA_PEDIDOS = 15;
if ($busca === '') {
    // Sem busca: o banco já entrega só a página pedida
    $totalPedidos = $filtro ? ($contagem[$filtro] ?? 0) : $contagem[''];
    [$pagina, $paginas, $inicio] = paginaAtual($totalPedidos, POR_PAGINA_PEDIDOS);
    $sql = 'SELECT * FROM pedidos' . ($filtro ? ' WHERE status = ?' : '') . ' ORDER BY id DESC LIMIT ' . POR_PAGINA_PEDIDOS . ' OFFSET ' . $inicio;
    $pedidos = array_map('abrirPedido', Banco::todos($sql, $filtro ? [$filtro] : []));
} else {
    // Com busca: os dados dos clientes ficam cifrados no banco, então a busca é feita aqui, depois de abrir
    $pedidos = array_map('abrirPedido', $filtro
        ? Banco::todos('SELECT * FROM pedidos WHERE status = ? ORDER BY id DESC LIMIT 3000', [$filtro])
        : Banco::todos('SELECT * FROM pedidos ORDER BY id DESC LIMIT 3000'));
    $digitos = preg_replace('/\D/', '', $busca) ?? '';
    $pedidos = array_values(array_filter($pedidos, fn($p) =>
        str_contains(mb_strtolower($p['nome'] . ' ' . $p['telefone'] . ' ' . $p['local'] . ' ' . $p['servicos'] . ' ' . $p['mensagem'] . ' ' . $p['nota']), $busca)
        || (strlen($digitos) >= 4 && str_contains((string) preg_replace('/\D/', '', $p['telefone']), $digitos))));
    $totalPedidos = count($pedidos);
    [$pagina, $paginas, $inicio] = paginaAtual($totalPedidos, POR_PAGINA_PEDIDOS);
    $pedidos = array_slice($pedidos, $inicio, POR_PAGINA_PEDIDOS);
}
$verLinha = isset($_GET['ver']) ? Banco::um('SELECT * FROM pedidos WHERE id = ?', [(int) $_GET['ver']]) : null;
$ver = $verLinha ? abrirPedido($verLinha) : null;
$sufixo = ($filtro ? '&status=' . rawurlencode($filtro) : '') . ($busca !== '' ? '&q=' . rawurlencode($busca) : '') . ($pagina > 1 ? '&pagina=' . $pagina : '');

function haQuanto(string $data): string
{
    $s = time() - (int) strtotime($data);
    if ($s < 3600) return 'há ' . max(1, intdiv($s, 60)) . ' min';
    if ($s < 86400) return 'há ' . intdiv($s, 3600) . ' h';
    if ($s < 86400 * 7) return 'há ' . intdiv($s, 86400) . ' dia' . ($s >= 172800 ? 's' : '');
    return formatarData($data);
}

topo('Pedidos', $u, 'pedidos');
?>
<header class="cabeca">
  <h1>Pedidos de orçamento</h1>
  <details class="exportar">
    <summary class="botao botao--linha">Exportar planilha</summary>
    <form method="post" class="exportar__form formulario" data-baixar>
      <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="exportar">
      <p class="dica">A planilha tem dados pessoais de clientes. Confirme sua senha e guarde o arquivo em local seguro.</p>
      <label class="campo">Sua senha<input type="password" name="senha_atual" required autocomplete="current-password"></label>
      <button class="botao botao--laranja" type="submit">Baixar planilha</button>
    </form>
  </details>
</header>

<div class="barra-filtros">
  <nav class="abas" aria-label="Filtrar por status">
    <a href="pedidos.php<?= $busca !== '' ? '?q=' . e(rawurlencode($busca)) : '' ?>" class="<?= $filtro === '' ? 'ativo' : '' ?>">Todos <small><?= $contagem[''] ?></small></a>
    <?php foreach (STATUS as $k => $r): ?><a href="pedidos.php?status=<?= e($k) ?><?= $busca !== '' ? '&amp;q=' . e(rawurlencode($busca)) : '' ?>" class="<?= $filtro === $k ? 'ativo' : '' ?>"><?= e($r) ?> <small><?= $contagem[$k] ?? 0 ?></small></a><?php endforeach; ?>
  </nav>
  <form method="get" class="busca" role="search">
    <?php if ($filtro): ?><input type="hidden" name="status" value="<?= e($filtro) ?>"><?php endif; ?>
    <label class="sr" for="busca">Buscar pedidos</label>
    <input id="busca" type="search" name="q" value="<?= e($busca) ?>" maxlength="60" placeholder="Nome, telefone, bairro, serviço…">
    <button class="botao botao--linha" type="submit">Buscar</button>
  </form>
</div>

<div class="colunas colunas--pedidos">
  <section class="cartao">
    <?php if (!$pedidos): ?>
      <p class="vazio"><?= $busca !== '' ? 'Nenhum pedido encontrado para "' . e($busca) . '".' : 'Nenhum pedido aqui. Quando alguém enviar o formulário do site, ele aparece nesta lista.' ?></p>
    <?php else: ?>
      <ul class="lista">
        <?php foreach ($pedidos as $p): ?>
          <li class="<?= $ver && (int) $ver['id'] === (int) $p['id'] ? 'selecionado' : '' ?><?= $p['status'] === 'novo' ? ' pedido--novo' : '' ?>">
            <a href="pedidos.php?ver=<?= (int) $p['id'] ?><?= e($sufixo) ?>"><strong><?= e($p['nome']) ?></strong><span><?= e(haQuanto($p['criado_em'])) ?> · <?= e($p['servicos'] ?: 'sem serviço marcado') ?><?= $p['local'] ? ' · ' . e($p['local']) : '' ?></span></a>
            <span class="etiqueta etiqueta--<?= e($p['status']) ?>"><?= e(STATUS[$p['status']] ?? $p['status']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
    <?= navPaginas($pagina, $paginas, $totalPedidos, POR_PAGINA_PEDIDOS, 'pedidos.php', ['status' => $filtro, 'q' => $busca]) ?>
  </section>

  <section class="cartao pedido">
    <?php if (!$ver): ?>
      <p class="vazio">Escolha um pedido para ver os detalhes.</p>
    <?php else:
      $tel = preg_replace('/\D/', '', $ver['telefone']);
      if (strlen($tel) <= 11) $tel = '55' . $tel;
      $primeiro = explode(' ', trim($ver['nome']))[0];
      $msg = 'Olá, ' . $primeiro . '! Aqui é da Formi Art. Recebemos seu pedido de orçamento' . ($ver['servicos'] ? ' de ' . mb_strtolower($ver['servicos']) : '') . ' pelo site.';
    ?>
      <div class="cartao__topo"><h2><?= e($ver['nome']) ?></h2><span class="etiqueta etiqueta--<?= e($ver['status']) ?>"><?= e(STATUS[$ver['status']] ?? '') ?></span></div>
      <dl class="detalhes">
        <dt>WhatsApp</dt><dd><a href="tel:+<?= e($tel) ?>"><?= e($ver['telefone']) ?></a></dd>
        <dt>Local</dt><dd><?= e($ver['local'] ?: '—') ?></dd>
        <dt>Serviços</dt><dd><?= e($ver['servicos'] ?: '—') ?></dd>
        <dt>Recebido</dt><dd><?= e(formatarData($ver['criado_em'])) ?> (<?= e(haQuanto($ver['criado_em'])) ?>)</dd>
      </dl>
      <p class="mensagem"><?= nl2br(e($ver['mensagem'] ?: 'Sem mensagem.')) ?></p>
      <div class="acoes">
        <a class="botao botao--laranja" href="https://wa.me/<?= e($tel) ?>?text=<?= e(rawurlencode($msg)) ?>" target="_blank" rel="noopener noreferrer">Responder no WhatsApp</a>
        <form method="post" class="em-linha">
          <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="status"><input type="hidden" name="id" value="<?= (int) $ver['id'] ?>">
          <select name="status" aria-label="Status"><?php foreach (STATUS as $k => $r): ?><option value="<?= e($k) ?>"<?= $ver['status'] === $k ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select>
          <button class="botao botao--linha" type="submit">Salvar status</button>
        </form>
      </div>
      <form method="post" class="formulario nota">
        <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="nota"><input type="hidden" name="id" value="<?= (int) $ver['id'] ?>">
        <label class="campo">Anotação da equipe <small>(o cliente não vê; fica cifrada)</small><textarea name="nota" maxlength="2000" rows="3" placeholder="Ex.: visita marcada para sexta às 14h; quer rodapé de 15 cm."><?= e($ver['nota']) ?></textarea></label>
        <button class="botao botao--linha" type="submit">Salvar anotação</button>
      </form>
      <form method="post" data-confirmar="Excluir este pedido para sempre?">
        <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int) $ver['id'] ?>">
        <button class="link-acao link-acao--perigo" type="submit">Excluir pedido</button>
      </form>
    <?php endif; ?>
  </section>
</div>

<section class="cartao cartao--discreto">
  <h2>Privacidade dos clientes (LGPD)</h2>
  <p>Nome, telefone, endereço, mensagem e anotações ficam <strong>cifrados</strong> no banco: quem copiar o banco não consegue ler. O IP do visitante nunca é guardado, só um código. Guarde só o necessário: exclua pedidos com mais de 12 meses.</p>
  <form method="post" data-confirmar="Excluir todos os pedidos com mais de 12 meses?"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="limpar_antigos"><button class="botao botao--linha" type="submit">Excluir pedidos antigos</button></form>
</section>
<?php fim();
