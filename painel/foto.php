<?php
/* Mostra uma foto da biblioteca PRIVADA, só para quem está logado no painel. */
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
Autenticacao::exigirLogin();

$hex = (string) ($_GET['f'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $hex) || !Banco::valor('SELECT id FROM fotos WHERE arquivo = ?', [$hex])) {
    http_response_code(404);
    exit('Foto não encontrada.');
}
$arquivo = Fotos::arquivoPrivado($hex);
if (!is_file($arquivo)) { http_response_code(404); exit('Foto não encontrada.'); }

header_remove('Content-Security-Policy');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Content-Type: image/webp');
header('Content-Length: ' . filesize($arquivo));
header('Content-Disposition: inline; filename="foto.webp"');
header('Cache-Control: private, max-age=600');
readfile($arquivo);
