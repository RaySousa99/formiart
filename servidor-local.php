<?php
/* =========================================================
   SERVIDOR LOCAL SEGURO — para testar no seu computador.
   O "php -S" comum entrega QUALQUER arquivo da pasta (inclusive
   o banco e as fotos privadas em app/). Este roteador faz no
   computador o mesmo que o .htaccess faz na Hostinger:
   só abre o que o site usa.

   Use (na pasta do projeto):
     php -S localhost:8000 servidor-local.php
   ========================================================= */
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }

$caminho = rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH));
$negar = static function (int $codigo = 403): never {
    http_response_code($codigo);
    header('Content-Type: text/plain; charset=utf-8');
    exit($codigo === 405 ? 'Método não permitido.' : 'Acesso negado.');
};

if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) $negar(405);
if (str_contains($caminho, '..') || str_contains($caminho, "\0")) $negar();
if (preg_match('#(^|/)\.(?!well-known/(security\.txt|tdmrep\.json)$)#', $caminho)) $negar();
if (preg_match('#^/(app|painel/_)#i', $caminho)) $negar();

$arquivo = __DIR__ . $caminho;
if (is_dir($arquivo)) {
    foreach (['index.html', 'index.php'] as $indice) {
        if (is_file(rtrim($arquivo, '/') . '/' . $indice)) { $caminho = rtrim($caminho, '/') . '/' . $indice; $arquivo = __DIR__ . $caminho; break; }
    }
}
// O arquivo pedido precisa estar DENTRO da pasta do projeto (defesa extra contra ../)
$real = realpath($arquivo);
$raiz = realpath(__DIR__);
if ($real !== false && !str_starts_with(str_replace('\\', '/', $real) . '/', str_replace('\\', '/', (string) $raiz) . '/')) $negar();
if (is_file($arquivo)) {
    $php = preg_match('#^/painel/[a-z0-9\-]+\.php$#', $caminho) || preg_match('#^/api/(orcamento|desafio)\.php$#', $caminho);
    $estatico = preg_match('#\.(html|css|js|woff2|webp|png|jpe?g|svg|ico|webmanifest|mp4)$#i', $caminho)
        || preg_match('#^/(conteudo\.json|robots\.txt|ai\.txt|sitemap\.xml|\.well-known/(security\.txt|tdmrep\.json))$#', $caminho);
    if (str_starts_with($caminho, '/uploads/obras/') && !preg_match('#^/uploads/obras/[a-f0-9]{32}\.webp$#', $caminho)) $negar();
    if (str_starts_with($caminho, '/uploads/instagram/') && !preg_match('#^/uploads/instagram/[a-f0-9]{32}\.jpg$#', $caminho)) $negar();
    if ($php) {
        $_SERVER['SCRIPT_NAME'] = $caminho;
        $_SERVER['SCRIPT_FILENAME'] = $arquivo;
        chdir(dirname($arquivo));
        require $arquivo;
        return true;
    }
    if (!$estatico) $negar();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') $negar(405);
    header('X-Content-Type-Options: nosniff');
    return false; // o servidor do PHP entrega o arquivo
}
if (preg_match('#\.php$#i', $caminho)) $negar();
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Página não encontrada.';
