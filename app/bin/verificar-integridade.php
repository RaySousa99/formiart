<?php
/* Confere se algum arquivo do site foi alterado. Feito para a
   tarefa agendada (Cron) da Hostinger, por exemplo a cada hora:
   php /home/SEU_USUARIO/formiart-app/bin/verificar-integridade.php
   Se encontrar mudança, registra e manda e-mail (email_alertas). */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';

$r = Integridade::verificar();
if ($r['erro']) {
    Registro::acao('integridade_erro', $r['erro']);
    Registro::alertar('Verificação de arquivos com erro', $r['erro']);
    echo $r['erro'] . "\n";
    exit(2);
}
if ($r['ok']) { echo "Tudo certo: nenhum arquivo foi alterado.\n"; exit(0); }

$texto = "Arquivos do site mudaram desde " . $r['gerado_em'] . ":\n\n";
foreach (['alterados' => 'Alterados', 'novos' => 'Novos', 'removidos' => 'Removidos'] as $k => $rotulo) {
    if ($r[$k]) $texto .= $rotulo . ":\n - " . implode("\n - ", $r[$k]) . "\n\n";
}
$texto .= "Se não foi você quem publicou, entre no painel > Segurança e veja o registro.";
Registro::acao('integridade_alerta', mb_substr(implode(', ', array_merge($r['alterados'], $r['novos'], $r['removidos'])), 0, 480));
Registro::alertar('ALERTA: arquivos do site mudaram', $texto);
echo $texto . "\n";
exit(1);
