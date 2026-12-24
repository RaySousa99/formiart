<?php
/* Cria ou redefine a senha de um administrador pelo terminal (SSH).
   Uso: php app/bin/criar-admin.php usuario "Nome Completo"
   A senha é pedida sem aparecer na tela. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__) . '/bootstrap.php';

[$_, $usuario, $nome] = $argv + [null, '', ''];
$usuario = mb_strtolower(trim((string) $usuario));
if (!preg_match('/^[a-z0-9._-]{3,40}$/', $usuario) || trim((string) $nome) === '') {
    fwrite(STDERR, "Uso: php app/bin/criar-admin.php usuario \"Nome Completo\"\n");
    exit(1);
}

function lerSenha(string $pergunta): string {
    fwrite(STDOUT, $pergunta);
    if (DIRECTORY_SEPARATOR === '/') system('stty -echo');
    $s = rtrim((string) fgets(STDIN), "\r\n");
    if (DIRECTORY_SEPARATOR === '/') system('stty echo');
    fwrite(STDOUT, "\n");
    return $s;
}

$senha = getenv('FORMI_SENHA') ?: lerSenha('Senha (mín. 12 caracteres): ');
if ($erro = Seguranca::problemaSenha($senha, $usuario)) { fwrite(STDERR, $erro . "\n"); exit(1); }
if (!getenv('FORMI_SENHA') && lerSenha('Repita a senha: ') !== $senha) { fwrite(STDERR, "As senhas não conferem.\n"); exit(1); }

$existe = Banco::um('SELECT id FROM usuarios WHERE usuario = ?', [$usuario]);
if ($existe) {
    Banco::q('UPDATE usuarios SET senha_hash = ?, nome = ?, sessao_versao = sessao_versao + 1 WHERE id = ?', [Seguranca::hashSenha($senha), trim($nome), $existe['id']]);
    Registro::acao('senha_redefinida_cli', 'Usuário: ' . $usuario, (int) $existe['id']);
    echo "Senha de \"$usuario\" redefinida. Sessões abertas foram encerradas.\n";
} else {
    $total = (int) Banco::valor('SELECT COUNT(*) FROM usuarios');
    if ($total >= 2) { fwrite(STDERR, "Já existem 2 administradores. Este painel aceita no máximo 2.\n"); exit(1); }
    Banco::q('INSERT INTO usuarios (nome, usuario, senha_hash, criado_em) VALUES (?, ?, ?, ?)', [trim($nome), $usuario, Seguranca::hashSenha($senha), Banco::agora()]);
    Registro::acao('admin_criado_cli', 'Usuário: ' . $usuario, Banco::idInserido());
    echo "Administrador \"$usuario\" criado.\n";
}
