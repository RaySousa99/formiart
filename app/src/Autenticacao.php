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
    private const MAX_USUARIOS_POR_IP = 4; // usuários diferentes errados pelo mesmo IP em 1 h (credential stuffing)
    private const COOKIE_DISPOSITIVO = 'formi_dispositivo';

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
                self::encerrar('expirou');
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
            || !hash_equals((string) ($_SESSION['navegador'] ?? ''), self::marcaNavegador())
            || !self::sessaoValida((int) $u['id'])) {
            self::encerrar('invalida');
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

    // ---------- Sessões guardadas no servidor ----------
    /** A sessão existe no banco, é deste usuário, não foi encerrada e não passou do tempo. */
    private static function sessaoValida(int $usuarioId): bool
    {
        $id = (int) ($_SESSION['sessao_id'] ?? 0);
        $token = (string) ($_SESSION['sessao_token'] ?? '');
        if (!$id || $token === '') return false;
        $s = Banco::um('SELECT * FROM sessoes WHERE id = ?', [$id]);
        if (!$s || (int) $s['usuario_id'] !== $usuarioId || $s['encerrada_em'] !== null || !hash_equals((string) $s['token_hash'], hash('sha256', $token))) return false;
        $parado = (int) cfg('sessao_minutos_parado', 30) * 60;
        if (time() - (int) strtotime((string) $s['ultimo_uso']) > $parado + 60) {
            Banco::q("UPDATE sessoes SET encerrada_em = ?, motivo = 'expirou' WHERE id = ?", [Banco::agora(), $id]);
            return false;
        }
        // Atualiza o "último uso" no máximo a cada minuto
        if (time() - (int) strtotime((string) $s['ultimo_uso']) >= 60) {
            Banco::q('UPDATE sessoes SET ultimo_uso = ?, ip = ? WHERE id = ?', [Banco::agora(), Seguranca::ip(), $id]);
        }
        return true;
    }

    /** Nome curto do navegador e sistema (para a lista de sessões; nada sensível). */
    public static function descreverDispositivo(?string $ua = null): string
    {
        $ua = (string) ($ua ?? $_SERVER['HTTP_USER_AGENT'] ?? '');
        $nav = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') => 'Firefox', str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => 'Navegador',
        };
        $so = match (true) {
            str_contains($ua, 'Android') => 'Android', str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iPhone/iPad',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'Mac', str_contains($ua, 'Linux') => 'Linux', default => 'sistema desconhecido',
        };
        return "$nav no $so";
    }

    /** Encerra uma sessão (de qualquer um dos dois admins: ambos têm permissão total). */
    public static function encerrarSessao(int $sessaoId, string $motivo): bool
    {
        $n = Banco::q('UPDATE sessoes SET encerrada_em = ?, motivo = ? WHERE id = ? AND encerrada_em IS NULL', [Banco::agora(), mb_substr($motivo, 0, 40), $sessaoId])->rowCount();
        return $n > 0;
    }

    /** Emergência: derruba as sessões dos DOIS administradores, inclusive a atual. */
    public static function encerrarTodasAsSessoes(): int
    {
        $n = Banco::q("UPDATE sessoes SET encerrada_em = ?, motivo = 'emergencia' WHERE encerrada_em IS NULL", [Banco::agora()])->rowCount();
        Banco::q('UPDATE usuarios SET sessao_versao = sessao_versao + 1');
        return $n;
    }

    public static function sessoesAbertas(): array
    {
        $parado = (int) cfg('sessao_minutos_parado', 30) * 60 + 60;
        return Banco::todos(
            'SELECT s.*, u.nome AS usuario_nome FROM sessoes s JOIN usuarios u ON u.id = s.usuario_id WHERE s.encerrada_em IS NULL AND s.ultimo_uso >= ? ORDER BY s.ultimo_uso DESC',
            [date('Y-m-d H:i:s', time() - $parado)]
        );
    }

    // ---------- Dispositivos conhecidos ----------
    /** O mesmo navegador pode entrar nas duas contas: a marca é guardada separada por conta. */
    private static function hashDispositivo(int $usuarioId, string $token): string
    {
        return hash('sha256', $usuarioId . ':' . $token);
    }

    /** Marca o navegador com um cookie próprio; devolve true se é um dispositivo novo para essa conta. */
    private static function conferirDispositivo(array $u): bool
    {
        $token = (string) ($_COOKIE[self::COOKIE_DISPOSITIVO] ?? '');
        if (preg_match('/^[a-f0-9]{64}$/', $token)) {
            $d = Banco::um('SELECT id FROM dispositivos WHERE usuario_id = ? AND token_hash = ?', [(int) $u['id'], self::hashDispositivo((int) $u['id'], $token)]);
            if ($d) {
                Banco::q('UPDATE dispositivos SET ultimo_uso = ? WHERE id = ?', [Banco::agora(), $d['id']]);
                return false;
            }
        } else {
            $token = bin2hex(random_bytes(32));
        }
        Banco::q('INSERT INTO dispositivos (usuario_id, token_hash, descricao, criado_em, ultimo_uso) VALUES (?, ?, ?, ?, ?)',
            [(int) $u['id'], self::hashDispositivo((int) $u['id'], $token), self::descreverDispositivo(), Banco::agora(), Banco::agora()]);
        setcookie(self::COOKIE_DISPOSITIVO, $token, [
            'expires' => time() + 400 * 86400, 'path' => '/painel/', 'secure' => Seguranca::https(), 'httponly' => true, 'samesite' => 'Strict',
        ]);
        return true;
    }

    // ---------- Bloqueio progressivo ----------
    /** Até quando a chave está travada (timestamp), ou 0. */
    private static function travadoAte(string $alvo): int
    {
        $ate = Banco::valor('SELECT MAX(quando) FROM tentativas WHERE chave = ?', ['trava:' . $alvo]);
        $t = $ate ? (int) strtotime((string) $ate) : 0;
        return $t > time() ? $t : 0;
    }

    /** Trava por 15 min, depois 30, 60, 120… (até 24 h) se continuar errando no mesmo dia. */
    private static function travar(string $alvo, string $motivo, ?int $usuarioId = null): int
    {
        $anteriores = (int) Banco::valor('SELECT COUNT(*) FROM tentativas WHERE chave = ? AND quando >= ?', ['trava:' . $alvo, date('Y-m-d H:i:s', time() - 86400)]);
        $minutos = (int) min(1440, self::JANELA_MIN * (2 ** $anteriores));
        Banco::q('INSERT INTO tentativas (chave, quando) VALUES (?, ?)', ['trava:' . $alvo, date('Y-m-d H:i:s', time() + $minutos * 60)]);
        Registro::acao('bloqueio_progressivo', "$motivo — travado por $minutos min", $usuarioId, 'negado');
        return $minutos;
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

        if (self::travadoAte('u:' . $usuario) || self::travadoAte('ip:' . $ip)) {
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
            Seguranca::registrarTentativa('login_ipu:' . $ip . ':' . hash('sha256', $usuario));
            Registro::acao('login_falhou', 'Usuário: ' . $usuario, $u ? (int) $u['id'] : null);
            if (Seguranca::contarTentativas($chaveUsuario, self::JANELA_MIN) >= self::MAX_POR_USUARIO) {
                $min = self::travar('u:' . $usuario, 'Usuário ' . $usuario, $u ? (int) $u['id'] : null);
                Seguranca::limparTentativas($chaveUsuario);
                if ($u) Registro::alertar('Conta bloqueada por tentativas', "A conta \"{$usuario}\" foi bloqueada por {$min} minutos após várias senhas erradas.");
            }
            if (Seguranca::contarTentativas($chaveIp, self::JANELA_MIN) >= self::MAX_POR_IP) {
                self::travar('ip:' . $ip, 'IP com muitas tentativas');
                Seguranca::limparTentativas($chaveIp);
            }
            // Mesmo IP errando vários usuários diferentes = robô testando senhas vazadas
            $distintos = (int) Banco::valor('SELECT COUNT(DISTINCT chave) FROM tentativas WHERE chave LIKE ? AND quando >= ?', ['login_ipu:' . $ip . ':%', date('Y-m-d H:i:s', time() - 3600)]);
            if ($distintos >= self::MAX_USUARIOS_POR_IP && !self::travadoAte('ip:' . $ip)) {
                self::travar('ip:' . $ip, "Mesmo IP tentou $distintos usuários diferentes (credential stuffing)");
                Registro::alertar('Possível ataque de senhas vazadas', "O IP " . $ip . " tentou entrar com $distintos usuários diferentes na última hora e foi bloqueado.");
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
        if (self::travadoAte('2fa:' . $p['id'])) return 'bloqueado';

        $u = Banco::um('SELECT * FROM usuarios WHERE id = ?', [$p['id']]);
        if (!$u) return 'invalido';

        $segredo = Seguranca::decifrar((string) $u['totp_segredo']);
        $passo = $segredo ? Totp::verificar($segredo, $codigo, (int) $u['totp_ultimo_passo']) : null;

        if ($passo !== null) {
            Banco::q('UPDATE usuarios SET totp_ultimo_passo = ? WHERE id = ?', [$passo, $u['id']]);
        } elseif (!self::usarCodigoRecuperacao($u, $codigo)) {
            Seguranca::registrarTentativa($chave);
            Registro::acao('2fa_falhou', '', (int) $u['id']);
            if (Seguranca::contarTentativas($chave, self::JANELA_MIN) >= self::MAX_POR_USUARIO) {
                $min = self::travar('2fa:' . $u['id'], 'Código 2FA errado várias vezes', (int) $u['id']);
                Seguranca::limparTentativas($chave);
                Registro::alertar('Senha certa, código 2FA errado', "Alguém acertou a senha da conta \"{$u['usuario']}\", mas errou o código do app várias vezes. A conta ficou bloqueada por {$min} minutos. Se não foi você, troque a senha agora.");
                return 'bloqueado';
            }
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
        $token = bin2hex(random_bytes(32));
        $disp = self::descreverDispositivo();
        Banco::q('INSERT INTO sessoes (usuario_id, token_hash, dispositivo, ip, criada_em, ultimo_uso) VALUES (?, ?, ?, ?, ?, ?)',
            [(int) $u['id'], hash('sha256', $token), $disp, Seguranca::ip(), Banco::agora(), Banco::agora()]);
        $_SESSION['sessao_id'] = Banco::idInserido();
        $_SESSION['sessao_token'] = $token;
        Banco::q('UPDATE usuarios SET ultimo_login_em = ?, ultimo_login_ip = ? WHERE id = ?', [Banco::agora(), Seguranca::ip(), $u['id']]);
        Registro::acao('login', 'Entrou no painel (' . $disp . ')', (int) $u['id']);
        if (self::conferirDispositivo($u)) {
            Registro::acao('novo_dispositivo', $disp, (int) $u['id']);
            Registro::alertar('Login em dispositivo novo', "A conta \"{$u['usuario']}\" entrou no painel por um dispositivo novo: {$disp}. Se não foi você, entre no painel › Segurança e encerre todas as sessões, depois troque a senha.");
        }
    }

    /** Derruba todas as sessões abertas desse usuário (troca de senha, 2FA, etc.). */
    public static function invalidarOutrasSessoes(int $usuarioId): void
    {
        Banco::q("UPDATE sessoes SET encerrada_em = ?, motivo = 'outras_encerradas' WHERE usuario_id = ? AND encerrada_em IS NULL AND id <> ?", [Banco::agora(), $usuarioId, (int) ($_SESSION['sessao_id'] ?? 0)]);
        Banco::q('UPDATE usuarios SET sessao_versao = sessao_versao + 1 WHERE id = ?', [$usuarioId]);
        $_SESSION['sessao_versao'] = (int) Banco::valor('SELECT sessao_versao FROM usuarios WHERE id = ?', [$usuarioId]);
        session_regenerate_id(true);
    }

    public static function encerrar(string $motivo = 'saiu'): void
    {
        if (!empty($_SESSION['sessao_id'])) {
            try { self::encerrarSessao((int) $_SESSION['sessao_id'], $motivo); } catch (Throwable $e) { error_log('Sessão: ' . $e->getMessage()); }
        }
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', ['expires' => time() - 3600, 'path' => $p['path'], 'secure' => $p['secure'], 'httponly' => true, 'samesite' => 'Strict']);
            session_destroy();
        }
    }
}
