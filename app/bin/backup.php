<?php
/* Gera um backup cifrado do banco e das fotos privadas em app/dados/backups/
   (guarda os 14 mais recentes). Feito para a tarefa Cron da Hostinger, 1 vez por dia:
   php /home/SEU_USUARIO/formiart-app/bin/backup.php
   Use --sem-fotos para um backup só do banco (bem menor). */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
Banco::migrar();
$arquivo = Backup::salvarNoServidor(!in_array('--sem-fotos', $argv, true));
Registro::acao('backup_gerado', basename($arquivo) . ' (' . round(filesize($arquivo) / 1024) . ' KB)');
echo "Backup criado: $arquivo\n";
