<?php
/* =========================================================
   INÍCIO DO APP — carregado por todas as páginas do painel e
   pela API.
   Código (src/, sql/, bin/): esta pasta, atualizada pelo deploy do
   GitHub e bloqueada pelo .htaccess.
   Parte privada (config.php e dados/): na Hostinger fica em
   formiart-app, FORA da public_html; no computador, aqui mesmo.
   ========================================================= */
declare(strict_types=1);

define('FORMI_CODIGO', __DIR__);
(function (): void {
    foreach ([getenv('FORMI_PRIVADO') ?: null, dirname(__DIR__, 2) . '/formiart-app', __DIR__] as $dir) {
        if ($dir && is_file($dir . '/config.php')) { define('FORMI_APP', $dir); return; }
    }
    define('FORMI_APP', __DIR__);
})();

if (!is_file(FORMI_APP . '/config.php')) {
    http_response_code(503);
    exit('Painel ainda não configurado.');
}

$GLOBALS['FORMI_CFG'] = require FORMI_APP . '/config.php';

function cfg(string $chave, $padrao = null)
{
    $valor = $GLOBALS['FORMI_CFG'];
    foreach (explode('.', $chave) as $parte) {
        if (!is_array($valor) || !array_key_exists($parte, $valor)) return $padrao;
        $valor = $valor[$parte];
    }
    return $valor;
}

date_default_timezone_set('America/Sao_Paulo');
mb_internal_encoding('UTF-8');

// Erros: nunca aparecem para o visitante em produção, vão para o log privado
$producao = cfg('ambiente') !== 'desenvolvimento';
ini_set('display_errors', $producao ? '0' : '1');
ini_set('log_errors', '1');
ini_set('error_log', FORMI_APP . '/dados/erros.log');
error_reporting(E_ALL);

// Não anunciar a versão do PHP
header_remove('X-Powered-By');

spl_autoload_register(function (string $classe): void {
    $arquivo = FORMI_CODIGO . '/src/' . basename(str_replace('\\', '/', $classe)) . '.php';
    if (is_file($arquivo)) require $arquivo;
});

require FORMI_CODIGO . '/src/Seguranca.php';

set_exception_handler(function (Throwable $e) use ($producao): void {
    error_log('[' . date('c') . '] ' . get_class($e) . ': ' . $e->getMessage() . ' em ' . $e->getFile() . ':' . $e->getLine());
    if (!headers_sent()) http_response_code(500);
    echo $producao ? 'Algo deu errado. Tente de novo em instantes.' : '<pre>' . htmlspecialchars((string) $e, ENT_QUOTES) . '</pre>';
});
