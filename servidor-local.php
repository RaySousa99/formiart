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
// Servidor MCP de consulta e o cartão dele (como o .htaccess)
if ($caminho === '/mcp') $caminho = '/api/mcp.php';
if ($caminho === '/mcp/server-card') $caminho = '/.well-known/mcp/server-card.json';
if (preg_match('#(^|/)\.(?!well-known/(security\.txt|tdmrep\.json|ai-catalog\.json|mcp/server-card\.json)$)#', $caminho)) $negar();
if ($caminho === '/.well-known/mcp/server-card.json' || $caminho === '/.well-known/ai-catalog.json') {
    header('Content-Type: ' . (str_ends_with($caminho, 'server-card.json') ? 'application/mcp-server-card+json' : 'application/json'));
    header('Access-Control-Allow-Origin: *');
    header('Cache-Control: public, max-age=3600');
    readfile(__DIR__ . $caminho);
    return true;
}
if (preg_match('#^/(app|painel/_)#i', $caminho)) $negar();

$arquivo = __DIR__ . $caminho;
if (is_dir($arquivo)) {
    foreach (['index.html', 'index.php'] as $indice) {
        if (is_file(rtrim($arquivo, '/') . '/' . $indice)) { $caminho = rtrim($caminho, '/') . '/' . $indice; $arquivo = __DIR__ . $caminho; break; }
    }
}
// Assistente de IA pedindo Markdown (Accept: text/markdown): entrega a versão .md, como o .htaccess
if (stripos((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'text/markdown') !== false && preg_match('#^/([a-z0-9\-]+)\.html$#', $caminho, $m) && is_file(__DIR__ . '/markdown/' . $m[1] . '.md')) {
    header('Content-Type: text/markdown; charset=utf-8');
    header('Vary: Accept');
    header('X-Robots-Tag: noindex, noai, noimageai');
    readfile(__DIR__ . '/markdown/' . $m[1] . '.md');
    return true;
}

// O arquivo pedido precisa estar DENTRO da pasta do projeto (defesa extra contra ../)
$real = realpath($arquivo);
$raiz = realpath(__DIR__);
if ($real !== false && !str_starts_with(str_replace('\\', '/', $real) . '/', str_replace('\\', '/', (string) $raiz) . '/')) $negar();
if (is_file($arquivo)) {
    $php = preg_match('#^/painel/[a-z0-9\-]+\.php$#', $caminho) || preg_match('#^/api/(orcamento|desafio|mcp)\.php$#', $caminho);
    $estatico = preg_match('#\.(html|css|js|woff2|webp|png|jpe?g|svg|ico|webmanifest|mp4)$#i', $caminho)
        || preg_match('#^/markdown/[a-z0-9\-]+\.md$#', $caminho)
        || preg_match('#^/(conteudo\.json|robots\.txt|ai\.txt|llms\.txt|sitemap\.xml|\.well-known/(security\.txt|tdmrep\.json))$#', $caminho);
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
    if ($caminho === '/index.html') {
        // A inicial aponta o llms.txt e a versão em Markdown (como o .htaccess faz na Hostinger)
        header('Content-Type: text/html; charset=utf-8');
        header('Vary: Accept');
        header('Link: </llms.txt>; rel="describedby"; type="text/plain", </markdown/index.md>; rel="alternate"; type="text/markdown"');
        header('X-Content-Type-Options: nosniff');
        readfile($arquivo);
        return true;
    }
    header('X-Content-Type-Options: nosniff');
    return false; // o servidor do PHP entrega o arquivo
}
if (preg_match('#\.php$#i', $caminho)) $negar();
http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Página não encontrada.';
