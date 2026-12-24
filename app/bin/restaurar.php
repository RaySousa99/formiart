<?php
/* Restaura um backup .formi. APAGA o conteúdo atual do banco e põe o do backup.
   Antes, faz automaticamente um backup do estado atual.
   Uso: php app/bin/restaurar.php app/dados/backups/backup-AAAAMMDD-HHMMSS-xxxxxx.formi
   Só funciona no terminal (SSH) e pede para digitar RESTAURAR. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';

$arquivo = (string) ($argv[1] ?? '');
if ($arquivo === '' || !is_file($arquivo)) { fwrite(STDERR, "Uso: php app/bin/restaurar.php CAMINHO_DO_BACKUP.formi\n"); exit(1); }
try {
    $d = Backup::abrir((string) file_get_contents($arquivo));
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
echo "Backup de " . $d['gerado_em'] . " (banco " . $d['banco'] . "):\n";
foreach ($d['tabelas'] as $t => $linhas) echo "  - $t: " . count($linhas) . " linhas\n";
echo "  - fotos: " . count($d['fotos'] ?? []) . " arquivos\n\n";
echo "Isso APAGA o conteúdo atual do painel e coloca o do backup. Todos saem do painel.\n";
if (getenv('FORMI_CONFIRMAR') !== 'RESTAURAR') {
    echo "Digite RESTAURAR para continuar: ";
    if (trim((string) fgets(STDIN)) !== 'RESTAURAR') { echo "Cancelado.\n"; exit(1); }
}
Banco::migrar();
$antes = Backup::salvarNoServidor(true);
echo "Backup do estado atual guardado em: $antes\n";
$r = Backup::restaurar($d);
Banco::migrar();
Conteudo::publicar();
Registro::acao('backup_restaurado', basename($arquivo) . ' — antes: ' . basename($antes));
Registro::alertar('Backup restaurado', 'O painel foi restaurado a partir de ' . basename($arquivo) . '.');
echo "Restaurado: " . json_encode($r) . "\nO site foi publicado de novo com o conteúdo do backup.\n";
