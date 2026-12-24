<?php
/* =========================================================
   BANCO — conexão PDO com consultas sempre preparadas
   (protege contra injeção de SQL).
   ========================================================= */
declare(strict_types=1);

final class Banco
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo) return self::$pdo;

        $opcoes = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        if (cfg('banco.driver') === 'sqlite') {
            self::$pdo = new PDO('sqlite:' . cfg('banco.sqlite'), null, null, $opcoes);
            self::$pdo->exec('PRAGMA foreign_keys = ON');
        } else {
            $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', cfg('banco.host'), cfg('banco.nome'));
            self::$pdo = new PDO($dsn, cfg('banco.usuario'), cfg('banco.senha'), $opcoes);
            self::$pdo->exec("SET time_zone = '-03:00', sql_mode = 'STRICT_ALL_TABLES'");
        }
        return self::$pdo;
    }

    public static function driver(): string
    {
        return cfg('banco.driver') === 'sqlite' ? 'sqlite' : 'mysql';
    }

    /** Executa com parâmetros e devolve o statement. */
    public static function q(string $sql, array $params = []): PDOStatement
    {
        $st = self::pdo()->prepare($sql);
        $st->execute($params);
        return $st;
    }

    public static function um(string $sql, array $params = []): ?array
    {
        $linha = self::q($sql, $params)->fetch();
        return $linha === false ? null : $linha;
    }

    public static function todos(string $sql, array $params = []): array
    {
        return self::q($sql, $params)->fetchAll();
    }

    public static function valor(string $sql, array $params = [])
    {
        $v = self::q($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public static function idInserido(): int
    {
        return (int) self::pdo()->lastInsertId();
    }

    public static function agora(): string
    {
        return date('Y-m-d H:i:s');
    }

    /** Cria as tabelas (usado só na instalação). */
    public static function instalarEsquema(): void
    {
        $sql = file_get_contents(FORMI_APP . '/sql/' . self::driver() . '.sql');
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $comando) {
            self::pdo()->exec($comando);
        }
    }
}
