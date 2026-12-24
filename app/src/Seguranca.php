<?php
/* =========================================================
   SEGURANÇA — cabeçalhos, CSRF, origem, limites de tentativa,
   criptografia e escape de saída.
   ========================================================= */
declare(strict_types=1);

final class Seguranca
{
    /** Escapa qualquer texto antes de ir para o HTML (protege contra XSS). */
    public static function e($valor): string
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }

    public static function https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['SERVER_PORT'] ?? '') === '443')
            || (strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    }

    /** Cabeçalhos de proteção para todas as páginas do painel. */
    public static function cabecalhosPainel(): void
    {
        if (cfg('https_obrigatorio', true) && !self::https() && PHP_SAPI !== 'cli') {
            $host = preg_replace('/[^a-z0-9.\-:]/i', '', $_SERVER['HTTP_HOST'] ?? '');
            header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
            exit;
        }
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: blob:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        header('Cross-Origin-Resource-Policy: same-origin');
        header('X-Robots-Tag: noindex, nofollow');
        header('Cache-Control: no-store, max-age=0');
        if (self::https()) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }

    // ---------- CSRF ----------
    public static function tokenCsrf(): string
    {
        if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
        return $_SESSION['csrf'];
    }

    public static function campoCsrf(): string
    {
        return '<input type="hidden" name="csrf" value="' . self::e(self::tokenCsrf()) . '">' . Humano::campos(14);
    }

    /**
     * Confere um POST sem encerrar a página. Devolve null se está tudo certo, ou o motivo:
     * 'metodo', 'origem' (veio de outro site), 'csrf' (formulário vencido ou enviado 2 vezes)
     * ou 'humano' (prova de pessoa vencida, repetida ou rápida demais).
     */
    public static function conferirPost(bool $exigirHumano = true): ?string
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return 'metodo';
        if (!self::origemConfiavel()) {
            Registro::acao('bloqueio_origem', 'POST de origem desconhecida');
            return 'origem';
        }
        $enviado = (string) ($_POST['csrf'] ?? '');
        if ($enviado === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $enviado)) {
            Registro::acao('bloqueio_csrf', 'Token de formulário inválido');
            return 'csrf';
        }
        // Só pessoas: prova de trabalho + sinais do navegador
        if ($exigirHumano && Humano::conferir(14) !== null) return 'humano';
        return null;
    }

    /** Bloqueia qualquer POST sem token válido ou vindo de outro site. */
    public static function exigirPostSeguro(): void
    {
        $motivo = self::conferirPost();
        if ($motivo === null) return;
        http_response_code($motivo === 'metodo' ? 405 : 403);
        exit(match ($motivo) {
            'metodo' => 'Método não permitido.',
            'origem' => 'Origem não permitida.',
            'csrf'   => 'Sessão do formulário expirou. Volte e tente de novo.',
            default  => 'Não conseguimos confirmar que é uma pessoa usando o navegador. Recarregue a página e tente de novo.',
        });
    }

    /** O pedido veio deste mesmo site? (cabeçalho Origin ou Referer) */
    public static function origemConfiavel(): bool
    {
        $host = strtolower($_SERVER['HTTP_HOST'] ?? '');
        $origem = $_SERVER['HTTP_ORIGIN'] ?? ($_SERVER['HTTP_REFERER'] ?? '');
        if ($origem === '' || $origem === 'null') return false;
        $hostOrigem = strtolower((string) parse_url($origem, PHP_URL_HOST));
        $porta = parse_url($origem, PHP_URL_PORT);
        if ($porta) $hostOrigem .= ':' . $porta;
        return $hostOrigem !== '' && hash_equals($host, $hostOrigem);
    }

    // ---------- Visitante ----------
    public static function ip(): string
    {
        // Na Hostinger o IP real vem em REMOTE_ADDR. Não confiamos em X-Forwarded-For (pode ser falsificado).
        $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        if (!filter_var($ip, FILTER_VALIDATE_IP)) return '0.0.0.0';
        // Mostra o formato comum: ::1 é o 127.0.0.1 do IPv6; ::ffff:1.2.3.4 é um IPv4 escrito em IPv6
        if ($ip === '::1') return '127.0.0.1';
        if (preg_match('/^::ffff:(\d{1,3}(?:\.\d{1,3}){3})$/i', $ip, $m)) return $m[1];
        return $ip;
    }

    /** IP transformado em código irreversível (guardamos isso, não o IP, nos pedidos). */
    public static function hashIp(string $ip): string
    {
        return hash_hmac('sha256', $ip, self::chave());
    }

    // ---------- Limites de tentativa ----------
    /** Quantas tentativas com essa chave nos últimos $minutos. */
    public static function contarTentativas(string $chave, int $minutos): int
    {
        $desde = date('Y-m-d H:i:s', time() - $minutos * 60);
        return (int) Banco::valor('SELECT COUNT(*) FROM tentativas WHERE chave = ? AND quando >= ?', [$chave, $desde]);
    }

    public static function registrarTentativa(string $chave): void
    {
        Banco::q('INSERT INTO tentativas (chave, quando) VALUES (?, ?)', [$chave, Banco::agora()]);
        // limpeza ocasional
        if (random_int(1, 50) === 1) {
            Banco::q('DELETE FROM tentativas WHERE quando < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        }
    }

    public static function limparTentativas(string $chave): void
    {
        Banco::q('DELETE FROM tentativas WHERE chave = ?', [$chave]);
    }

    // ---------- Criptografia ----------
    // Usa o melhor que o PHP tiver: sodium → OpenSSL (AES-256-GCM) → HMAC-SHA256 (sempre disponível).
    // Cada texto cifrado leva um prefixo com o método, então trocar de servidor não quebra nada.
    private static function chave(): string
    {
        $chave = base64_decode((string) cfg('chave_app'), true);
        if ($chave === false || strlen($chave) !== 32) {
            throw new RuntimeException('chave_app inválida no config.php (precisa ter 32 bytes em base64).');
        }
        return $chave;
    }

    private static function subchave(string $uso): string
    {
        return hash_hmac('sha256', 'formiart|' . $uso, self::chave(), true);
    }

    /** Só para testes: força um método de cifra. */
    public static ?string $forcarMetodo = null;

    public static function metodoCifra(): string
    {
        if (self::$forcarMetodo) return self::$forcarMetodo;
        if (function_exists('sodium_crypto_secretbox')) return 'sodium';
        if (function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) return 'openssl';
        return 'hmac';
    }

    public static function cifrar(string $texto): string
    {
        switch (self::metodoCifra()) {
            case 'sodium':
                $nonce = random_bytes(24);
                return 's1:' . base64_encode($nonce . sodium_crypto_secretbox($texto, $nonce, self::subchave('cifra')));
            case 'openssl':
                $iv = random_bytes(12);
                $tag = '';
                $c = openssl_encrypt($texto, 'aes-256-gcm', self::subchave('cifra'), OPENSSL_RAW_DATA, $iv, $tag, 'formiart', 16);
                return 'o1:' . base64_encode($iv . $tag . $c);
            default:
                $iv = random_bytes(16);
                $c = $texto ^ self::fluxo($iv, strlen($texto));
                $mac = hash_hmac('sha256', $iv . $c, self::subchave('mac'), true);
                return 'h1:' . base64_encode($iv . $mac . $c);
        }
    }

    public static function decifrar(string $cifrado): ?string
    {
        $prefixo = substr($cifrado, 0, 3);
        $bruto = base64_decode(in_array($prefixo, ['s1:', 'o1:', 'h1:'], true) ? substr($cifrado, 3) : $cifrado, true);
        if ($bruto === false) return null;
        try {
            if ($prefixo === 'h1:') {
                if (strlen($bruto) < 48) return null;
                [$iv, $mac, $c] = [substr($bruto, 0, 16), substr($bruto, 16, 32), substr($bruto, 48)];
                if (!hash_equals(hash_hmac('sha256', $iv . $c, self::subchave('mac'), true), $mac)) return null;
                return $c ^ self::fluxo($iv, strlen($c));
            }
            if ($prefixo === 'o1:') {
                if (!function_exists('openssl_decrypt') || strlen($bruto) < 28) return null;
                $t = openssl_decrypt(substr($bruto, 28), 'aes-256-gcm', self::subchave('cifra'), OPENSSL_RAW_DATA, substr($bruto, 0, 12), substr($bruto, 12, 16), 'formiart');
                return $t === false ? null : $t;
            }
            if (!function_exists('sodium_crypto_secretbox_open') || strlen($bruto) <= 24) return null;
            // s1: usa a subchave; sem prefixo = formato antigo (chave direta)
            $chave = $prefixo === 's1:' ? self::subchave('cifra') : self::chave();
            $t = sodium_crypto_secretbox_open(substr($bruto, 24), substr($bruto, 0, 24), $chave);
            return $t === false ? null : $t;
        } catch (Throwable $e) {
            return null;
        }
    }

    /** Fluxo pseudoaleatório HMAC-SHA256 em modo contador (só para o método de reserva). */
    private static function fluxo(string $iv, int $tamanho): string
    {
        $saida = '';
        $k = self::subchave('fluxo');
        for ($i = 0; strlen($saida) < $tamanho; $i++) $saida .= hash_hmac('sha256', $iv . pack('N', $i), $k, true);
        return substr($saida, 0, $tamanho);
    }

    /** Cifra dados de clientes. Texto vazio continua vazio. */
    public static function cifrarDado(string $texto): string
    {
        return $texto === '' ? '' : 'c:' . self::cifrar($texto);
    }

    /** Decifra o que cifrarDado() gerou; texto antigo (sem cifra) volta como está. */
    public static function decifrarDado(?string $valor): string
    {
        $valor = (string) $valor;
        if (!str_starts_with($valor, 'c:')) return $valor;
        return self::decifrar(substr($valor, 2)) ?? '[não foi possível ler]';
    }

    // ---------- Senhas ----------
    public static function hashSenha(string $senha): string
    {
        return defined('PASSWORD_ARGON2ID')
            ? password_hash($senha, PASSWORD_ARGON2ID)
            : password_hash($senha, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /** Devolve o problema da senha, ou null se estiver boa. */
    public static function problemaSenha(string $senha, string $usuario = ''): ?string
    {
        if (mb_strlen($senha) < 12) return 'Use pelo menos 12 caracteres.';
        if (mb_strlen($senha) > 200) return 'Senha longa demais.';
        $baixa = mb_strtolower($senha);
        if ($usuario !== '' && str_contains($baixa, mb_strtolower($usuario))) return 'A senha não pode conter o nome de usuário.';
        foreach (['123456', 'senha', 'password', 'qwerty', 'formi', 'abcdef', '111111', 'admin'] as $fraca) {
            if (str_contains($baixa, $fraca)) return 'Essa senha é fácil de adivinhar. Evite sequências e palavras óbvias.';
        }
        if (count(array_unique(mb_str_split($senha))) < 6) return 'Use mais variedade de letras, números e símbolos.';
        return null;
    }

    /** Texto aleatório seguro em hexadecimal. */
    public static function aleatorio(int $bytes = 16): string
    {
        return bin2hex(random_bytes($bytes));
    }

    /** Limpa e limita um texto vindo de formulário. */
    public static function texto($valor, int $max): string
    {
        $t = is_string($valor) ? $valor : '';
        $t = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $t) ?? '';
        $t = trim($t);
        return mb_substr($t, 0, $max);
    }
}

/** Atalho para escapar no HTML. */
function e($valor): string
{
    return Seguranca::e($valor);
}
