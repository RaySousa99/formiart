<?php
/* =========================================================
   AUTENTICAÇÃO — sessão, login com bloqueio, 2FA e saída.
   ========================================================= */
declare(strict_types=1);

final class Autenticacao
{
    // Bloqueios contra tentativa e erro
    private const MAX_POR_USUARIO = 5;   // senhas erradas por usuário em 15 min
    private const MAX_POR_IP = 20;       // tentativas por IP em 15 min
    private const JANELA_MIN = 15;

    public static function iniciarSessao(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) return;
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        if (PHP_VERSION_ID < 80400) {
            // No PHP 8.4+ essas opções foram aposentadas: o padrão novo já é forte
            ini_set('session.sid_length', '48');
            ini_set('session.sid_bits_per_character', '6');
        }
        ini_set('session.gc_maxlifetime', (string) (cfg('sessao_horas_max', 8) * 3600));
        session_name('formi_painel');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/painel/',
            'secure'   => Seguranca::https(),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
        session_start();

        // Tempo parado e tempo máximo
        $agora = time();
        $parado = cfg('sessao_minutos_parado', 30) * 60;
        $max = cfg('sessao_horas_max', 8) * 3600;
        if (!empty($_SESSION['usuario_id'])) {
            if (($agora - ($_SESSION['ultimo_uso'] ?? 0)) > $parado || ($agora - ($_SESSION['inicio'] ?? 0)) > $max) {
                self::encerrar();
                session_start();
                $_SESSION['aviso'] = 'Sua sessão expirou. Entre de novo.';
            }
        }
        $_SESSION['ultimo_uso'] = $agora;
    }

    /** Usuário logado (ou null). Confere versão da sessão e navegador. */
    public static function usuario(): ?array
    {
        if (empty($_SESSION['usuario_id'])) return null;
        $u = Banco::um('SELECT * FROM usuarios WHERE id = ?', [(int) $_SESSION['usuario_id']]);
        if (!$u
            || (int) $u['sessao_versao'] !== (int) ($_SESSION['sessao_versao'] ?? -1)
            || !hash_equals((string) ($_SESSION['navegador'] ?? ''), self::marcaNavegador())) {
            self::encerrar();
            return null;
        }
        return $u;
    }

    public static function exigirLogin(): array
    {
        $u = self::usuario();
        if (!$u) {
            header('Location: login.php', true, 302);
            exit;
        }
        return $u;
    }

    /** Pede a senha de novo antes de ações sensíveis (com limite de tentativas). */
    public static function confirmarSenha(array $u, string $senha): bool
    {
        $chave = 'reconfirmar:' . (int) $u['id'];
        if (Seguranca::contarTentativas($chave, 15) >= 5) throw new InvalidArgumentException('Muitas senhas erradas. Espere 15 minutos.');
        $fresco = Banco::um('SELECT senha_hash FROM usuarios WHERE id = ?', [(int) $u['id']]);
        if ($fresco && password_verify($senha, (string) $fresco['senha_hash'])) return true;
        Seguranca::registrarTentativa($chave);
        Registro::acao('senha_reconfirmacao_falhou', '', (int) $u['id']);
        return false;
    }

    private static function marcaNavegador(): string
    {
        return hash('sha256', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''));
    }

    /**
     * Passo 1: usuário e senha.
     * Devolve: 'ok' | '2fa' | 'bloqueado' | 'invalido'
     */
    public static function entrar(string $usuario, string $senha): string
    {
        $usuario = mb_strtolower(trim($usuario));
        $ip = Seguranca::ip();
        $chaveUsuario = 'login_u:' . $usuario;
        $chaveIp = 'login_ip:' . $ip;

        if (Seguranca::contarTentativas($chaveUsuario, self::JANELA_MIN) >= self::MAX_POR_USUARIO
            || Seguranca::contarTentativas($chaveIp, self::JANELA_MIN) >= self::MAX_POR_IP) {
            Registro::acao('login_bloqueado', 'Usuário: ' . $usuario);
            return 'bloqueado';
        }

        $u = Banco::um('SELECT * FROM usuarios WHERE usuario = ?', [$usuario]);
        // Mesmo sem usuário, gasta o mesmo tempo (não revela quais usuários existem)
        $hash = $u['senha_hash'] ?? '$argon2id$v=19$m=65536,t=4,p=1$LlNSbHFsck01VVJXWll2ag$9H8wQ0e6Qn3szXpm4Rj1XR4sV5ZakX1ZLatxPfqlJiw';
        $ok = password_verify($senha, $hash) && $u;

        if (!$ok) {
            Seguranca::registrarTentativa($chaveUsuario);
            Seguranca::registrarTentativa($chaveIp);
            Registro::acao('login_falhou', 'Usuário: ' . $usuario, $u ? (int) $u['id'] : null);
            if ($u && Seguranca::contarTentativas($chaveUsuario, self::JANELA_MIN) >= self::MAX_POR_USUARIO) {
                Registro::alertar('Conta bloqueada por tentativas', "A conta \"{$usuario}\" foi bloqueada por 15 minutos após várias senhas erradas.");
            }
            return 'invalido';
        }

        // Atualiza o hash se o PHP tiver um algoritmo melhor
        if (password_needs_rehash($u['senha_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_BCRYPT)) {
            Banco::q('UPDATE usuarios SET senha_hash = ? WHERE id = ?', [Seguranca::hashSenha($senha), $u['id']]);
        }

        if ((int) $u['totp_ativo'] === 1) {
            session_regenerate_id(true);
            $_SESSION['pendente_2fa'] = ['id' => (int) $u['id'], 'ate' => time() + 300];
            return '2fa';
        }

        self::concluir($u);
        Seguranca::limparTentativas($chaveUsuario);
        return 'ok';
    }

    /** Passo 2: código do app ou código de recuperação. Devolve 'ok' | 'bloqueado' | 'invalido' | 'expirou'. */
    public static function verificar2fa(string $codigo): string
    {
        $p = $_SESSION['pendente_2fa'] ?? null;
        if (!$p || $p['ate'] < time()) {
            unset($_SESSION['pendente_2fa']);
            return 'expirou';
        }
        $chave = '2fa:' . $p['id'];
        if (Seguranca::contarTentativas($chave, self::JANELA_MIN) >= self::MAX_POR_USUARIO) return 'bloqueado';

        $u = Banco::um('SELECT * FROM usuarios WHERE id = ?', [$p['id']]);
        if (!$u) return 'invalido';

        $segredo = Seguranca::decifrar((string) $u['totp_segredo']);
        $passo = $segredo ? Totp::verificar($segredo, $codigo, (int) $u['totp_ultimo_passo']) : null;

        if ($passo !== null) {
            Banco::q('UPDATE usuarios SET totp_ultimo_passo = ? WHERE id = ?', [$passo, $u['id']]);
        } elseif (!self::usarCodigoRecuperacao($u, $codigo)) {
            Seguranca::registrarTentativa($chave);
            Registro::acao('2fa_falhou', '', (int) $u['id']);
            return 'invalido';
        }

        unset($_SESSION['pendente_2fa']);
        Seguranca::limparTentativas($chave);
        Seguranca::limparTentativas('login_u:' . $u['usuario']);
        self::concluir($u);
        return 'ok';
    }

    private static function usarCodigoRecuperacao(array $u, string $codigo): bool
    {
        $codigo = strtoupper(trim($codigo));
        if (!preg_match('/^[0-9A-F]{5}-[0-9A-F]{5}$/', $codigo)) return false;
        $hashes = json_decode((string) $u['codigos_recuperacao'], true) ?: [];
        foreach ($hashes as $i => $h) {
            if (password_verify($codigo, $h)) {
                unset($hashes[$i]);
                Banco::q('UPDATE usuarios SET codigos_recuperacao = ? WHERE id = ?', [json_encode(array_values($hashes)), $u['id']]);
                Registro::acao('2fa_recuperacao', 'Código de recuperação usado. Restam ' . count($hashes), (int) $u['id']);
                Registro::alertar('Código de recuperação usado', "A conta \"{$u['usuario']}\" entrou com um código de recuperação.");
                return true;
            }
        }
        return false;
    }

    private static function concluir(array $u): void
    {
        session_regenerate_id(true);
        $_SESSION['usuario_id'] = (int) $u['id'];
        $_SESSION['sessao_versao'] = (int) $u['sessao_versao'];
        $_SESSION['navegador'] = self::marcaNavegador();
        $_SESSION['inicio'] = time();
        $_SESSION['ultimo_uso'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        Banco::q('UPDATE usuarios SET ultimo_login_em = ?, ultimo_login_ip = ? WHERE id = ?', [Banco::agora(), Seguranca::ip(), $u['id']]);
        Registro::acao('login', 'Entrou no painel', (int) $u['id']);
    }

    /** Derruba todas as sessões abertas desse usuário (troca de senha, 2FA, etc.). */
    public static function invalidarOutrasSessoes(int $usuarioId): void
    {
        Banco::q('UPDATE usuarios SET sessao_versao = sessao_versao + 1 WHERE id = ?', [$usuarioId]);
        $_SESSION['sessao_versao'] = (int) Banco::valor('SELECT sessao_versao FROM usuarios WHERE id = ?', [$usuarioId]);
        session_regenerate_id(true);
    }

    public static function encerrar(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
            session_destroy();
        }
    }
}
