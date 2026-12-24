<?php
/* Cabeçalho, menu lateral e rodapé do painel. */
declare(strict_types=1);

function topo(string $titulo, ?array $usuario, string $ativo = ''): void
{
    $menu = [
        'index'     => ['Resumo', 'M3 12l9-8 9 8M5 10v10h14V10'],
        'pedidos'   => ['Pedidos', 'M4 4h16v12H5.2L4 17.2zM8 9h8M8 12h5'],
        'fotos'     => ['Fotos', 'M3 5h18v14H3zM3 16l5-5 4 4 3-3 6 6M15 9.5a1.5 1.5 0 1 0 0-.01'],
        'perguntas' => ['Perguntas', 'M9.1 9a3 3 0 1 1 4.6 2.5c-1 .6-1.7 1.3-1.7 2.5M12 17.5v.01M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z'],
        'textos'    => ['Textos e contatos', 'M4 6h16M4 12h10M4 18h13'],
        'seguranca' => ['Segurança', 'M12 3l8 3v6c0 4.5-3.4 8.3-8 9-4.6-.7-8-4.5-8-9V6zM9 12l2 2 4-4'],
        'conta'     => ['Minha conta', 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21c1.5-4 4.5-6 8-6s6.5 2 8 6'],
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
  <link rel="stylesheet" href="assets/painel.css">
  <script src="../js/humano.js" defer></script>
<?php if ($ativo === 'conta'): ?>
  <script src="assets/vendor/qrcode.js" defer></script>
<?php endif; ?>
<?php if ($ativo === 'fotos'): ?>
  <script src="assets/fotos.js" defer></script>
<?php endif; ?>
  <script src="assets/painel.js" defer></script>
</head>
<body class="<?= $usuario ? 'com-menu' : 'sem-menu' ?>">
<?php if ($usuario): ?>
  <aside class="lateral" id="lateral">
    <a href="index.php" class="lateral__logo"><img src="../assets/logo/logo-branca.svg" alt="Formi Art" width="536" height="175"><span>Painel</span></a>
    <nav aria-label="Painel">
      <?php foreach ($menu as $pag => [$rotulo, $icone]): ?>
        <a href="<?= e($pag) ?>.php" class="<?= $ativo === $pag ? 'ativo' : '' ?>"<?= $ativo === $pag ? ' aria-current="page"' : '' ?>>
          <svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="<?= e($icone) ?>"/></svg>
          <?= e($rotulo) ?>
          <?php if ($pag === 'pedidos' && $novos): ?><span class="contagem" aria-label="<?= $novos ?> novos"><?= $novos ?></span><?php endif; ?>
        </a>
      <?php endforeach; ?>
    </nav>
    <div class="lateral__rodape">
      <span><?= e($usuario['nome']) ?></span>
      <form method="post" action="sair.php"><?= Seguranca::campoCsrf() ?><button type="submit" class="link-botao">Sair</button></form>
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
