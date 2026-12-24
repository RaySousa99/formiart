<?php
/* Gera a impressão digital dos arquivos do site.
   Rode SEMPRE depois de publicar uma versão nova do site.
   Uso: php app/bin/gerar-manifesto.php */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';

$n = Integridade::gerarManifesto();
Registro::acao('manifesto_gerado', "$n arquivos (terminal)");
echo "Manifesto gerado com $n arquivos.\n";
