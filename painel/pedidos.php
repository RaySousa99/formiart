<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

const STATUS = ['novo' => 'Novo', 'respondido' => 'Respondido', 'fechado' => 'Fechado', 'perdido' => 'Não fechou'];

// ---------- Ações ----------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    $acao = $_POST['acao'] ?? '';
    $id = (int) ($_POST['id'] ?? 0);

    if ($acao === 'status' && isset(STATUS[$_POST['status'] ?? ''])) {
        Banco::q('UPDATE pedidos SET status = ?, atualizado_em = ? WHERE id = ?', [$_POST['status'], Banco::agora(), $id]);
        Registro::acao('pedido_status', "Pedido #$id → " . $_POST['status']);
        avisar('Status atualizado.');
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
        Registro::acao('pedidos_exportados', 'CSV');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="pedidos-formi-art-' . date('Y-m-d') . '.csv"');
        $saida = fopen('php://output', 'w');
        fwrite($saida, "\xEF\xBB\xBF");
        // Evita "injeção de fórmula" ao abrir no Excel
        $seguro = fn($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'" . $v : (string) $v;
        fputcsv($saida, ['Data', 'Nome', 'WhatsApp', 'Local', 'Serviços', 'Mensagem', 'Status'], ';');
        foreach (Banco::todos('SELECT * FROM pedidos ORDER BY id DESC') as $p) {
            fputcsv($saida, array_map($seguro, [formatarData($p['criado_em']), $p['nome'], $p['telefone'], $p['local'], $p['servicos'], $p['mensagem'], STATUS[$p['status']] ?? $p['status']]), ';');
        }
        exit;
    }
    redirecionar('pedidos.php');
}

// ---------- Visualização ----------
$ver = isset($_GET['ver']) ? Banco::um('SELECT * FROM pedidos WHERE id = ?', [(int) $_GET['ver']]) : null;
$filtro = isset(STATUS[$_GET['status'] ?? '']) ? $_GET['status'] : '';
$pedidos = $filtro
    ? Banco::todos('SELECT * FROM pedidos WHERE status = ? ORDER BY id DESC LIMIT 300', [$filtro])
    : Banco::todos('SELECT * FROM pedidos ORDER BY id DESC LIMIT 300');

topo('Pedidos', $u, 'pedidos');
?>
<header class="cabeca">
  <h1>Pedidos de orçamento</h1>
  <form method="post" data-baixar><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="exportar"><button class="botao botao--linha" type="submit">Exportar planilha</button></form>
</header>

<nav class="abas" aria-label="Filtrar">
  <a href="pedidos.php" class="<?= $filtro === '' ? 'ativo' : '' ?>">Todos</a>
  <?php foreach (STATUS as $k => $r): ?><a href="pedidos.php?status=<?= e($k) ?>" class="<?= $filtro === $k ? 'ativo' : '' ?>"><?= e($r) ?></a><?php endforeach; ?>
</nav>

<div class="colunas colunas--pedidos">
  <section class="cartao">
    <?php if (!$pedidos): ?>
      <p class="vazio">Nenhum pedido aqui.</p>
    <?php else: ?>
      <ul class="lista">
        <?php foreach ($pedidos as $p): ?>
          <li class="<?= $ver && (int) $ver['id'] === (int) $p['id'] ? 'selecionado' : '' ?>">
            <a href="pedidos.php?ver=<?= (int) $p['id'] ?><?= $filtro ? '&status=' . e($filtro) : '' ?>"><strong><?= e($p['nome']) ?></strong><span><?= e(formatarData($p['criado_em'])) ?> · <?= e($p['servicos']) ?></span></a>
            <span class="etiqueta etiqueta--<?= e($p['status']) ?>"><?= e(STATUS[$p['status']] ?? $p['status']) ?></span>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="cartao">
    <?php if (!$ver): ?>
      <p class="vazio">Escolha um pedido para ver os detalhes.</p>
    <?php else:
      $tel = preg_replace('/\D/', '', $ver['telefone']);
      if (strlen($tel) <= 11) $tel = '55' . $tel;
      $msg = 'Olá, ' . explode(' ', $ver['nome'])[0] . '! Aqui é da Formi Art, recebemos seu pedido de orçamento pelo site.';
    ?>
      <h2><?= e($ver['nome']) ?></h2>
      <dl class="detalhes">
        <dt>WhatsApp</dt><dd><?= e($ver['telefone']) ?></dd>
        <dt>Local</dt><dd><?= e($ver['local'] ?: '—') ?></dd>
        <dt>Serviços</dt><dd><?= e($ver['servicos']) ?></dd>
        <dt>Recebido</dt><dd><?= e(formatarData($ver['criado_em'])) ?></dd>
      </dl>
      <p class="mensagem"><?= nl2br(e($ver['mensagem'] ?: 'Sem mensagem.')) ?></p>
      <div class="acoes">
        <a class="botao botao--laranja" href="https://wa.me/<?= e($tel) ?>?text=<?= e(rawurlencode($msg)) ?>" target="_blank" rel="noopener noreferrer">Responder no WhatsApp</a>
        <form method="post" class="em-linha">
          <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="status"><input type="hidden" name="id" value="<?= (int) $ver['id'] ?>">
          <select name="status" aria-label="Status"><?php foreach (STATUS as $k => $r): ?><option value="<?= e($k) ?>"<?= $ver['status'] === $k ? ' selected' : '' ?>><?= e($r) ?></option><?php endforeach; ?></select>
          <button class="botao botao--linha" type="submit">Salvar status</button>
        </form>
        <form method="post" data-confirmar="Excluir este pedido para sempre?">
          <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="excluir"><input type="hidden" name="id" value="<?= (int) $ver['id'] ?>">
          <button class="botao botao--perigo" type="submit">Excluir</button>
        </form>
      </div>
    <?php endif; ?>
  </section>
</div>

<section class="cartao cartao--discreto">
  <h2>Privacidade (LGPD)</h2>
  <p>Os pedidos guardam nome e telefone de clientes. Guarde só o necessário: exclua os pedidos com mais de 12 meses.</p>
  <form method="post" data-confirmar="Excluir todos os pedidos com mais de 12 meses?"><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="limpar_antigos"><button class="botao botao--linha" type="submit">Excluir pedidos antigos</button></form>
</section>
<?php fim();
