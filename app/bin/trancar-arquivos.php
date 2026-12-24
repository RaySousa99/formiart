<?php
/* =========================================================
   TRANCAR ARQUIVOS — deixa os arquivos do site "somente leitura".
   Mesmo que alguém ache uma falha para gravar arquivos pelo site,
   o servidor recusa editar, trocar ou apagar.
   Ficam liberados só o que o painel precisa:
     - conteudo.json  (textos, obras e perguntas publicados)
     - uploads/obras/ (fotos novas enviadas pelo painel)

   Uso (Terminal SSH da Hostinger):
     php ~/formiart-app/bin/trancar-arquivos.php            → tranca
     php ~/formiart-app/bin/trancar-arquivos.php --destrancar → libera para atualizar o site
   Depois de atualizar, tranque de novo e gere o manifesto.
   ========================================================= */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';

$destrancar = in_array('--destrancar', $argv, true);
$raiz = rtrim((string) cfg('pasta_site'), '/');
if (!is_dir($raiz)) { fwrite(STDERR, "Pasta do site não encontrada: $raiz\n"); exit(2); }

$livres = [$raiz . '/conteudo.json', $raiz . '/uploads/obras', $raiz . '/uploads/instagram'];
$eLivre = static function (string $c) use ($livres): bool {
    foreach ($livres as $l) if ($c === $l || str_starts_with($c, $l . '/')) return true;
    return false;
};

$total = 0;
$it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
foreach ($it as $item) {
    $c = str_replace('\\', '/', $item->getPathname());
    if (str_contains($c, '/.git/') || str_starts_with($c, $raiz . '/app/') || $c === $raiz . '/app') continue; // app/ (dados do painel) nunca é trancado
    if ($item->isDir()) $modo = ($destrancar || $eLivre($c)) ? 0755 : 0555;
    else $modo = ($destrancar || $eLivre($c)) ? 0644 : 0444;
    if (@chmod($c, $modo)) $total++;
}
@chmod($raiz, $destrancar ? 0755 : 0555);

Registro::acao($destrancar ? 'arquivos_destrancados' : 'arquivos_trancados', "$total itens", null);
echo $destrancar
    ? "Destrancado: $total itens. Atualize o site, depois rode de novo sem --destrancar.\n"
    : "Trancado: $total itens agora são somente leitura (menos conteudo.json e uploads/obras).\n";
