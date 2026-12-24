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

    /** Nomes das colunas de uma tabela (só tabelas conhecidas). */
    public static function colunas(string $tabela): array
    {
        if (!preg_match('/^[a-z_]+$/', $tabela)) throw new InvalidArgumentException('Tabela inválida.');
        if (self::driver() === 'sqlite') return array_column(self::todos('PRAGMA table_info(' . $tabela . ')'), 'name');
        return array_column(self::todos('SHOW COLUMNS FROM `' . $tabela . '`'), 'Field');
    }

    private static function temColuna(string $tabela, string $coluna): bool
    {
        if (self::driver() === 'sqlite') {
            foreach (self::todos('PRAGMA table_info(' . $tabela . ')') as $c) if ($c['name'] === $coluna) return true;
            return false;
        }
        // MySQL/MariaDB não aceitam parâmetro (?) em SHOW: consulta o information_schema
        return (bool) self::valor('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?', [$tabela, $coluna]);
    }

    /**
     * Atualiza o banco de versões antigas do painel (roda sozinho, uma vez por versão).
     * v2: biblioteca de fotos privada, lugares do site, pedidos cifrados, perguntas do site.
     * v3: registro de atividades assinado, sessões e dispositivos guardados no servidor.
     */
    public static function migrar(): void
    {
        try {
            $versao = (int) (self::valor("SELECT valor FROM ajustes WHERE chave = 'esquema'") ?? 0);
        } catch (PDOException $e) {
            $versao = 0; // tabela de ajustes ainda não existe
        }
        if ($versao >= 6) return;
        self::instalarEsquema();
        if ($versao < 2) self::migrarV2();
        if ($versao < 3) self::migrarV3();
        if ($versao < 4) self::migrarV4();
        // v5: perguntas que ainda estavam com a resposta de exemplo [ ... ] recebem a resposta pronta
        if ($versao < 5) {
            foreach (Conteudo::PERGUNTAS_SITE as [$pg, $resp]) {
                self::q("UPDATE perguntas SET resposta = ? WHERE pergunta = ? AND resposta LIKE '%[%'", [$resp, $pg]);
            }
        }
        // v6: e-mail de cada administrador (Minha conta)
        if (!self::temColuna('usuarios', 'email')) self::pdo()->exec('ALTER TABLE usuarios ADD COLUMN email ' . (self::driver() === 'sqlite' ? 'TEXT' : 'VARCHAR(190)') . ' NULL');
        self::q('DELETE FROM ajustes WHERE chave = ?', ['esquema']);
        self::q('INSERT INTO ajustes (chave, valor, atualizado_em) VALUES (?, ?, ?)', ['esquema', '6', self::agora()]);
    }

    private static function migrarV4(): void
    {
        // v4: vários pares de antes e depois (antes eram dois "lugares" do site)
        $antes = self::valor("SELECT foto_id FROM lugares WHERE chave = 'antes'");
        $depois = self::valor("SELECT foto_id FROM lugares WHERE chave = 'depois'");
        if ($antes && $depois && !(int) self::valor('SELECT COUNT(*) FROM pares')) {
            $titulo = (string) (self::valor("SELECT valor FROM textos WHERE chave = 'comparacao_titulo'") ?? 'Antes e depois');
            self::q('INSERT INTO pares (titulo, antes_id, depois_id, ordem, ativo, criado_em) VALUES (?, ?, ?, 10, 1, ?)', [$titulo, (int) $antes, (int) $depois, self::agora()]);
        }
        self::q("DELETE FROM lugares WHERE chave IN ('antes', 'depois')");
    }

    private static function migrarV3(): void
    {
        // v3: registro assinado (com sessão e resultado), sessões e dispositivos no servidor
        foreach (['sessao' => "TEXT NOT NULL DEFAULT ''", 'resultado' => "TEXT NOT NULL DEFAULT 'ok'", 'assinatura' => "TEXT NOT NULL DEFAULT ''"] as $col => $def) {
            if (!self::temColuna('registro', $col)) {
                $mysql = ['sessao' => "VARCHAR(20) NOT NULL DEFAULT ''", 'resultado' => "VARCHAR(12) NOT NULL DEFAULT 'ok'", 'assinatura' => "CHAR(64) NOT NULL DEFAULT ''"][$col];
                self::pdo()->exec('ALTER TABLE registro ADD COLUMN ' . $col . ' ' . (self::driver() === 'sqlite' ? $def : $mysql));
            }
        }
        Registro::assinarAntigos();
    }

    private static function migrarV2(): void
    {
        if (!self::temColuna('pedidos', 'nota')) {
            self::pdo()->exec(self::driver() === 'sqlite' ? "ALTER TABLE pedidos ADD COLUMN nota TEXT NOT NULL DEFAULT ''" : 'ALTER TABLE pedidos ADD COLUMN nota TEXT NULL');
        }
        if (self::driver() === 'mysql') {
            self::pdo()->exec('ALTER TABLE pedidos MODIFY nome VARCHAR(400) NOT NULL, MODIFY telefone VARCHAR(300) NOT NULL, MODIFY local VARCHAR(500) NOT NULL DEFAULT \'\'');
        }
        self::pdo()->beginTransaction();
        try {
            // Pedidos antigos passam a ser guardados cifrados
            foreach (self::todos('SELECT id, nome, telefone, local, mensagem, nota FROM pedidos') as $p) {
                $c = fn($v) => str_starts_with((string) $v, 'c:') ? (string) $v : Seguranca::cifrarDado((string) $v);
                self::q('UPDATE pedidos SET nome = ?, telefone = ?, local = ?, mensagem = ?, nota = ? WHERE id = ?', [$c($p['nome']), $c($p['telefone']), $c($p['local']), $c($p['mensagem']), $c($p['nota'] ?? ''), $p['id']]);
            }
            // Obras e antes/depois antigos viram fotos da biblioteca
            if (!(int) self::valor('SELECT COUNT(*) FROM fotos')) {
                foreach (self::todos('SELECT * FROM obras ORDER BY ordem, id') as $o) {
                    $id = Fotos::importarAntiga((string) $o['foto'], ['titulo' => $o['titulo'], 'categoria' => $o['categoria'], 'rotulo' => $o['rotulo'], 'na_galeria' => (int) $o['ativo'], 'destaque' => (int) $o['alta'], 'ordem' => (int) $o['ordem']]);
                }
                $cmp = self::um('SELECT * FROM comparacoes WHERE ativo = 1 ORDER BY id DESC LIMIT 1');
                if ($cmp) {
                    foreach (['antes' => $cmp['foto_antes'], 'depois' => $cmp['foto_depois']] as $lugar => $arq) {
                        $id = Fotos::importarAntiga((string) $arq, ['titulo' => $cmp['titulo'] . ' (' . $lugar . ')', 'na_galeria' => 0]);
                        if ($id) Fotos::definirLugar($lugar, $id);
                    }
                    Conteudo::salvarTexto('comparacao_titulo', (string) $cmp['titulo']);
                }
            }
            // Perguntas: começa com as que já aparecem no site
            if (!(int) self::valor('SELECT COUNT(*) FROM perguntas')) {
                foreach (Conteudo::PERGUNTAS_SITE as $i => [$pg, $resp]) {
                    self::q('INSERT INTO perguntas (pergunta, resposta, ordem, ativo) VALUES (?, ?, ?, 1)', [$pg, $resp, ($i + 1) * 10]);
                }
            }
            self::pdo()->commit();
        } catch (Throwable $e) {
            self::pdo()->rollBack();
            throw $e;
        }
    }

    /** Cria as tabelas (usado só na instalação). */
    public static function instalarEsquema(): void
    {
        $sql = file_get_contents(FORMI_CODIGO . '/sql/' . self::driver() . '.sql');
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $comando) {
            self::pdo()->exec($comando);
        }
    }
}
