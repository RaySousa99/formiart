<?php
/* =========================================================
   DESAFIO — entrega a "prova de trabalho" que o navegador do
   visitante resolve antes de enviar o orçamento.
   Robôs de IA e programas de automação são barrados aqui.
   ========================================================= */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('X-Robots-Tag: noindex, nofollow, noai, noimageai');

(function (): void {
    foreach (array_filter([getenv('FORMI_APP') ?: null, dirname(__DIR__, 2) . '/formiart-app', dirname(__DIR__) . '/app']) as $dir) {
        if (is_file($dir . '/bootstrap.php') && is_file($dir . '/config.php')) { require $dir . '/bootstrap.php'; return; }
    }
    http_response_code(503);
    exit('{"ok":false}');
})();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { http_response_code(405); exit('{"ok":false}'); }
Humano::bloquearRobos();

// Só o próprio site pede desafios (navegadores mandam Sec-Fetch-Site em toda requisição)
$sitio = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
if ($sitio !== '' && $sitio !== 'same-origin') { http_response_code(403); exit('{"ok":false}'); }

$chave = 'desafio:' . Seguranca::hashIp(Seguranca::ip());
if (Seguranca::contarTentativas($chave, 10) >= 30) { http_response_code(429); exit('{"ok":false}'); }
Seguranca::registrarTentativa($chave);

echo json_encode(['ok' => true, 'desafio' => Humano::desafio(16)]);
