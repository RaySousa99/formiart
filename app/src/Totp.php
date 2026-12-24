<?php
/* =========================================================
   TOTP — códigos de 6 dígitos do app autenticador (RFC 6238),
   compatível com Google Authenticator, Microsoft Authenticator,
   Authy e similares. Sem serviço externo.
   ========================================================= */
declare(strict_types=1);

final class Totp
{
    private const ALFABETO = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    private const PERIODO = 30;

    public static function novoSegredo(): string
    {
        $bytes = random_bytes(20);
        $bits = '';
        foreach (str_split($bytes) as $b) $bits .= str_pad(decbin(ord($b)), 8, '0', STR_PAD_LEFT);
        $saida = '';
        foreach (str_split($bits, 5) as $grupo) $saida .= self::ALFABETO[bindec(str_pad($grupo, 5, '0'))];
        return $saida;
    }

    private static function decodificar(string $base32): string
    {
        $base32 = strtoupper(preg_replace('/[^A-Z2-7]/i', '', $base32) ?? '');
        $bits = '';
        foreach (str_split($base32) as $c) $bits .= str_pad(decbin(strpos(self::ALFABETO, $c)), 5, '0', STR_PAD_LEFT);
        $saida = '';
        foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $saida .= chr(bindec($byte));
        return $saida;
    }

    public static function codigo(string $segredo, int $passo): string
    {
        $hash = hash_hmac('sha1', pack('N*', 0) . pack('N*', $passo), self::decodificar($segredo), true);
        $offset = ord($hash[19]) & 0x0F;
        $numero = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);
        return str_pad((string) ($numero % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Confere o código aceitando 30 s de diferença no relógio.
     * Devolve o passo usado (para impedir reuso do mesmo código) ou null.
     */
    public static function verificar(string $segredo, string $codigo, int $ultimoPassoUsado = 0): ?int
    {
        $codigo = preg_replace('/\D/', '', $codigo) ?? '';
        if (strlen($codigo) !== 6) return null;
        $agora = intdiv(time(), self::PERIODO);
        foreach ([0, -1, 1] as $desvio) {
            $passo = $agora + $desvio;
            if ($passo <= $ultimoPassoUsado) continue;
            if (hash_equals(self::codigo($segredo, $passo), $codigo)) return $passo;
        }
        return null;
    }

    public static function uri(string $segredo, string $usuario): string
    {
        return 'otpauth://totp/' . rawurlencode('Formi Art:' . $usuario)
            . '?secret=' . $segredo . '&issuer=' . rawurlencode('Formi Art') . '&period=30&digits=6&algorithm=SHA1';
    }

    /** 8 códigos de recuperação de uso único. Devolve [textos, hashes]. */
    public static function codigosRecuperacao(): array
    {
        $textos = [];
        $hashes = [];
        for ($i = 0; $i < 8; $i++) {
            $c = strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
            $c = substr($c, 0, 5) . '-' . substr($c, 5);
            $textos[] = $c;
            $hashes[] = password_hash($c, PASSWORD_DEFAULT);
        }
        return [$textos, $hashes];
    }
}
