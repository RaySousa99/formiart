<?php
/* Base de todas as páginas do painel: acha o app privado,
   liga os cabeçalhos de segurança e a sessão. */
declare(strict_types=1);

(function (): void {
    $candidatos = array_filter([
        getenv('FORMI_APP') ?: null,
        dirname(__DIR__) . '/app',               // código (atualizado pelo deploy); a parte privada fica em formiart-app
        dirname(__DIR__, 2) . '/formiart-app',   // instalações antigas, com o código junto da parte privada
    ]);
    foreach ($candidatos as $dir) {
        if (is_file($dir . '/bootstrap.php')) { require $dir . '/bootstrap.php'; return; }
    }
    http_response_code(503);
    exit('Painel ainda não instalado.');
})();

Humano::bloquearRobos();
// Pela internet só se lê (GET) e envia formulário (POST). PUT, DELETE etc. nunca.
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD', 'POST'], true)) {
    http_response_code(405);
    header('Allow: GET, POST');
    exit('Método não permitido.');
}
Seguranca::cabecalhosPainel();
// Atualiza o banco de versões antigas do painel (só faz algo uma vez por versão)
if (is_file(FORMI_APP . '/dados/instalado.lock')) Banco::migrar();
Autenticacao::iniciarSessao();

/** Endereço de um CSS/JS com a versão do arquivo: mudou o arquivo, o navegador busca de novo. */
function versao(string $caminho): string
{
    $arquivo = realpath(__DIR__ . '/' . $caminho);
    $raiz = realpath(dirname(__DIR__));
    if ($arquivo === false || $raiz === false || !str_starts_with($arquivo, $raiz) || !preg_match('/\.(css|js)$/', $arquivo)) return $caminho;
    return $caminho . '?v=' . substr((string) hash_file('sha256', $arquivo), 0, 8);
}

/** Mensagem que aparece uma vez na próxima tela. */
function avisar(string $texto, string $tipo = 'ok'): void
{
    $_SESSION['flash'] = ['texto' => $texto, 'tipo' => $tipo];
}

function redirecionar(string $pagina): never
{
    // Só páginas internas do painel
    if (!preg_match('/^[a-z0-9\-]+\.php(\?[a-z0-9=&_\-]*)?(#[a-z0-9\-]+)?$/i', $pagina)) $pagina = 'index.php';
    header('Location: ' . $pagina, true, 303);
    exit;
}
