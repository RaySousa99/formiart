<?php
/* =========================================================
   AJUSTES — configurações guardadas no banco (privadas).
   Valores secretos (como o token do Instagram) ficam cifrados.
   Nada daqui vai para o site público.
   ========================================================= */
declare(strict_types=1);

final class Ajustes
{
    public static function ler(string $chave, string $padrao = ''): string
    {
        $v = Banco::valor('SELECT valor FROM ajustes WHERE chave = ?', [$chave]);
        return $v === null ? $padrao : (string) $v;
    }

    public static function salvar(string $chave, string $valor): void
    {
        Banco::q('DELETE FROM ajustes WHERE chave = ?', [$chave]);
        Banco::q('INSERT INTO ajustes (chave, valor, atualizado_em) VALUES (?, ?, ?)', [$chave, $valor, Banco::agora()]);
    }

    public static function lerSecreto(string $chave): string
    {
        $v = self::ler($chave);
        return $v === '' ? '' : (Seguranca::decifrar($v) ?? '');
    }

    public static function salvarSecreto(string $chave, string $valor): void
    {
        self::salvar($chave, $valor === '' ? '' : Seguranca::cifrar($valor));
    }
}
