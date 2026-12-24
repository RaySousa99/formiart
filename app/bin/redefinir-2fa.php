<?php
/* Recuperação de acesso quando o administrador perdeu o celular E os códigos de recuperação.
   Desliga o 2FA da conta, encerra todas as sessões dela e registra/avisa.
   Só funciona no terminal (SSH da Hostinger): quem tem o SSH já controla o servidor,
   então isso não abre um atalho pela internet.
   Uso: php app/bin/redefinir-2fa.php usuario
   Depois de entrar, ative o 2FA de novo em Minha conta. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';
Banco::migrar();

$usuario = mb_strtolower(trim((string) ($argv[1] ?? '')));
$u = $usuario !== '' ? Banco::um('SELECT * FROM usuarios WHERE usuario = ?', [$usuario]) : null;
if (!$u) { fwrite(STDERR, "Uso: php app/bin/redefinir-2fa.php usuario (usuário não encontrado)\n"); exit(1); }
if (getenv('FORMI_CONFIRMAR') !== 'DESLIGAR') {
    echo "Desligar a verificação em duas etapas de \"$usuario\" e encerrar as sessões dela? Digite DESLIGAR: ";
    if (trim((string) fgets(STDIN)) !== 'DESLIGAR') { echo "Cancelado.\n"; exit(1); }
}
Banco::q('UPDATE usuarios SET totp_segredo = NULL, totp_ativo = 0, totp_ultimo_passo = 0, codigos_recuperacao = NULL, sessao_versao = sessao_versao + 1 WHERE id = ?', [$u['id']]);
Banco::q("UPDATE sessoes SET encerrada_em = ?, motivo = '2fa_redefinido' WHERE usuario_id = ? AND encerrada_em IS NULL", [Banco::agora(), $u['id']]);
Registro::acao('2fa_redefinido_cli', 'Usuário: ' . $usuario . ' (pelo terminal)', (int) $u['id']);
Registro::alertar('Verificação em duas etapas redefinida pelo terminal', "O 2FA da conta \"$usuario\" foi desligado pelo terminal do servidor. Se não foi você, o servidor foi invadido: troque as senhas da Hostinger.");
echo "2FA de \"$usuario\" desligado. Entre com a senha e ative de novo em Minha conta.\n";
