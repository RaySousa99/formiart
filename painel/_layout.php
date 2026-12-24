<?php
/* Cabeçalho, menu lateral e rodapé do painel. */
declare(strict_types=1);

function topo(string $titulo, ?array $usuario, string $ativo = ''): void
{
    $menu = [
        'Geral' => [
            'index'     => ['Resumo', 'M4 13h6V4H4zM14 20h6v-9h-6zM14 4v4h6V4zM4 20h6v-4H4z'],
            'pedidos'   => ['Pedidos', 'M4 5h16v11H8l-4 4zM8 9h8M8 12h5'],
        ],
        'Site' => [
            'fotos'     => ['Fotos', 'M3 6h18v13H3zM3 16l5-5 4 4 3-3 6 6M15.5 10a1.5 1.5 0 1 0 0-.01'],
            'perguntas' => ['Perguntas', 'M9.1 9a3 3 0 1 1 4.6 2.5c-1 .6-1.7 1.3-1.7 2.5M12 17.5v.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z'],
            'textos'    => ['Textos e contatos', 'M5 6h14M5 12h9M5 18h12'],
        ],
        'Conta' => [
            'seguranca' => ['Segurança', 'M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6zM9 12l2 2 4-4'],
            'conta'     => ['Minha conta', 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c1.5-4 4.5-6 8-6s6.5 2 8 6'],
        ],
    ];

    $novos = 0;
    if ($usuario) { try { $novos = (int) Banco::valor("SELECT COUNT(*) FROM pedidos WHERE status = 'novo'"); } catch (Throwable $e) {} }
    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title><?= e($titulo) ?> · Painel Formi Art</title>
  <link rel="icon" href="../assets/icons/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="<?= e(versao('assets/painel.css')) ?>">
  <script src="<?= e(versao('../js/humano.js')) ?>" defer></script>
<?php if ($ativo === 'conta'): ?>
  <script src="<?= e(versao('assets/vendor/qrcode.js')) ?>" defer></script>
<?php endif; ?>
<?php if ($ativo === 'fotos'): ?>
  <script src="<?= e(versao('assets/fotos.js')) ?>" defer></script>
<?php endif; ?>
  <script src="<?= e(versao('assets/painel.js')) ?>" defer></script>
</head>
<body class="<?= $usuario ? 'com-menu' : 'sem-menu' ?>">
<?php if ($usuario): ?>
  <aside class="lateral" id="lateral">
    <a href="index.php" class="lateral__logo"><img src="../assets/logo/logo-branca.svg" alt="Formi Art" width="536" height="175"><span>Painel</span></a>
    <nav aria-label="Painel">
      <?php foreach ($menu as $grupo => $itens): ?>
        <p class="lateral__grupo"><?= e($grupo) ?></p>
        <?php foreach ($itens as $pag => [$rotulo, $icone]): ?>
          <a href="<?= e($pag) ?>.php" class="<?= $ativo === $pag ? 'ativo' : '' ?>"<?= $ativo === $pag ? ' aria-current="page"' : '' ?>>
            <svg aria-hidden="true" width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?= e($icone) ?>"/></svg>
            <span><?= e($rotulo) ?></span>
            <?php if ($pag === 'pedidos' && $novos): ?><span class="contagem" aria-label="<?= $novos ?> novos"><?= $novos ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>
    </nav>
    <a class="lateral__site" href="../" target="_blank" rel="noopener">
      <svg aria-hidden="true" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 4h6v6M20 4l-9 9M18 14v5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h5"/></svg>
      Ver o site
    </a>
    <div class="lateral__rodape">
      <span class="avatar" aria-hidden="true"><?= e(mb_strtoupper(mb_substr(trim($usuario['nome']), 0, 1))) ?></span>
      <span class="lateral__quem"><strong><?= e(explode(' ', trim($usuario['nome']))[0]) ?></strong><small><?= (int) $usuario['totp_ativo'] ? 'Duas etapas ativas' : 'Sem duas etapas' ?></small></span>
      <form method="post" action="sair.php"><?= Seguranca::campoCsrf() ?><button type="submit" class="sair" aria-label="Sair do painel" title="Sair"><svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 17l5-5-5-5M15 12H4"/></svg></button></form>
    </div>
  </aside>
  <header class="barra-mobile">
    <img src="../assets/logo/logo.svg" alt="Formi Art" width="536" height="175">
    <button type="button" class="botao-menu" aria-controls="lateral" aria-expanded="false" aria-label="Abrir menu"><i></i><i></i></button>
  </header>
<?php endif; ?>
  <main class="conteudo" id="conteudo">
    <?php if ($flash): ?>
      <div class="aviso aviso--<?= e($flash['tipo']) ?>" role="status"><?= e($flash['texto']) ?></div>
    <?php endif; ?>
<?php
}

function fim(): void
{
    ?>
  </main>
</body>
</html>
<?php
}

function formatarData(?string $data): string
{
    if (!$data) return '—';
    $t = strtotime($data);
    return $t ? date('d/m/Y H:i', $t) : '—';
}

/**
 * Página atual de uma lista: devolve [página, total de páginas, a partir de qual item].
 * Lê ?pagina= da URL e nunca passa do limite.
 */
function paginaAtual(int $total, int $porPagina): array
{
    $paginas = max(1, (int) ceil($total / max(1, $porPagina)));
    $pagina = min($paginas, max(1, (int) ($_GET['pagina'] ?? 1)));
    return [$pagina, $paginas, ($pagina - 1) * $porPagina];
}

/** Navegação "Anterior 1 … 4 5 6 … 20 Próxima" que mantém os filtros da página. */
function navPaginas(int $pagina, int $paginas, int $total, int $porPagina, string $arquivo, array $params = [], string $ancora = ''): string
{
    if ($total === 0) return '';
    $de = ($pagina - 1) * $porPagina + 1;
    $ate = min($total, $pagina * $porPagina);
    $html = '<nav class="paginacao" aria-label="Páginas"><span class="paginacao__info">' . $de . '–' . $ate . ' de ' . $total . '</span>';
    if ($paginas <= 1) return $html . '</nav>';
    $link = function (int $n) use ($arquivo, $params, $ancora): string {
        $q = array_filter($params, fn($v) => $v !== '' && $v !== null && $v !== 0);
        if ($n > 1) $q['pagina'] = $n;
        return e($arquivo . ($q ? '?' . http_build_query($q) : '') . ($ancora ? '#' . $ancora : ''));
    };
    $html .= '<div class="paginacao__links">';
    $html .= $pagina > 1 ? '<a href="' . $link($pagina - 1) . '" rel="prev">‹ Anterior</a>' : '<span class="paginacao__off">‹ Anterior</span>';
    $mostrar = array_unique([1, $pagina - 1, $pagina, $pagina + 1, $paginas]);
    sort($mostrar);
    $antes = 0;
    foreach ($mostrar as $n) {
        if ($n < 1 || $n > $paginas) continue;
        if ($antes && $n > $antes + 1) $html .= '<span class="paginacao__pulo">…</span>';
        $html .= $n === $pagina ? '<span class="paginacao__atual" aria-current="page">' . $n . '</span>' : '<a href="' . $link($n) . '">' . $n . '</a>';
        $antes = $n;
    }
    $html .= $pagina < $paginas ? '<a href="' . $link($pagina + 1) . '" rel="next">Próxima ›</a>' : '<span class="paginacao__off">Próxima ›</span>';
    return $html . '</div></nav>';
}
