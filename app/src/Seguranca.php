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

    /** Bloqueia qualquer POST sem token válido ou vindo de outro site. */
    public static function exigirPostSeguro(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            http_response_code(405);
            exit('Método não permitido.');
        }
        if (!self::origemConfiavel()) {
            Registro::acao('bloqueio_origem', 'POST de origem desconhecida');
            http_response_code(403);
            exit('Origem não permitida.');
        }
        $enviado = (string) ($_POST['csrf'] ?? '');
        if ($enviado === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $enviado)) {
            Registro::acao('bloqueio_csrf', 'Token de formulário inválido');
            http_response_code(403);
            exit('Sessão do formulário expirou. Volte e tente de novo.');
        }
        // Só pessoas: prova de trabalho + sinais do navegador
        Humano::exigir(14);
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
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '0.0.0.0';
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
    private static function chave(): string
    {
        $chave = base64_decode((string) cfg('chave_app'), true);
        if ($chave === false || strlen($chave) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('chave_app inválida no config.php (precisa ter 32 bytes em base64).');
        }
        return $chave;
    }

    public static function cifrar(string $texto): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($texto, $nonce, self::chave()));
    }

    public static function decifrar(string $cifrado): ?string
    {
        $bruto = base64_decode($cifrado, true);
        if ($bruto === false || strlen($bruto) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) return null;
        $nonce = substr($bruto, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $texto = sodium_crypto_secretbox_open(substr($bruto, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, self::chave());
        return $texto === false ? null : $texto;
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
