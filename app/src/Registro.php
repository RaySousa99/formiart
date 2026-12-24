<?php
/* =========================================================
   REGISTRO — quem fez o quê, quando, de onde, em qual sessão
   e com qual resultado.

   À prova de adulteração: cada linha é assinada (HMAC-SHA256
   com a chave do app) junto com a assinatura da linha anterior,
   formando uma corrente. Se alguém mudar, apagar ou inserir uma
   linha direto no banco, a corrente quebra e o painel mostra
   onde. Um "selo" guarda a última linha e o total, então apagar
   as linhas do fim também é detectado.

   Nunca registre senhas, tokens, códigos ou segredos aqui.
   ========================================================= */
declare(strict_types=1);

final class Registro
{
    /** Ações que significam algo negado ou bloqueado. */
    private const NEGADAS = '/(falhou|bloque|robo|negad|invalid)/';

    private static function chave(): string
    {
        return hash_hmac('sha256', 'formiart|registro', (string) base64_decode((string) cfg('chave_app'), true), true);
    }

    private static function assinar(string $anterior, array $l): string
    {
        $dados = implode("\x1F", [$anterior, (string) ($l['usuario_id'] ?? ''), $l['acao'], $l['detalhe'], $l['ip'], $l['sessao'], $l['resultado'], $l['quando']]);
        return hash_hmac('sha256', $dados, self::chave());
    }

    public static function acao(string $acao, string $detalhe = '', ?int $usuarioId = null, ?string $resultado = null): void
    {
        try {
            $usuarioId ??= isset($_SESSION['usuario_id']) ? (int) $_SESSION['usuario_id'] : null;
            $l = [
                'usuario_id' => $usuarioId,
                'acao'       => mb_substr($acao, 0, 60),
                'detalhe'    => mb_substr($detalhe, 0, 500),
                'ip'         => Seguranca::ip(),
                'sessao'     => isset($_SESSION['sessao_id']) ? 'S' . (int) $_SESSION['sessao_id'] : '',
                'resultado'  => $resultado ?? (preg_match(self::NEGADAS, $acao) ? 'negado' : 'ok'),
                'quando'     => Banco::agora(),
            ];
            $pdo = Banco::pdo();
            $propria = !$pdo->inTransaction();
            if ($propria) $pdo->beginTransaction();
            try {
                $sufixo = Banco::driver() === 'mysql' ? ' FOR UPDATE' : '';
                $anterior = (string) (Banco::valor('SELECT assinatura FROM registro ORDER BY id DESC LIMIT 1' . $sufixo) ?? '');
                $l['assinatura'] = self::assinar($anterior, $l);
                Banco::q('INSERT INTO registro (usuario_id, acao, detalhe, ip, sessao, resultado, assinatura, quando) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                    [$l['usuario_id'], $l['acao'], $l['detalhe'], $l['ip'], $l['sessao'], $l['resultado'], $l['assinatura'], $l['quando']]);
                self::selar(Banco::idInserido(), $l['assinatura']);
                if ($propria) $pdo->commit();
            } catch (Throwable $e) {
                if ($propria && $pdo->inTransaction()) $pdo->rollBack();
                throw $e;
            }
        } catch (Throwable $e) {
            error_log('Falha ao registrar ação: ' . $e->getMessage());
        }
    }

    private static function selar(int $ultimoId, string $assinatura): void
    {
        $total = (int) Banco::valor('SELECT COUNT(*) FROM registro');
        $selo = $ultimoId . '|' . $total . '|' . hash_hmac('sha256', "selo|$ultimoId|$total|$assinatura", self::chave());
        Banco::q('DELETE FROM ajustes WHERE chave = ?', ['registro_selo']);
        Banco::q('INSERT INTO ajustes (chave, valor, atualizado_em) VALUES (?, ?, ?)', ['registro_selo', $selo, Banco::agora()]);
    }

    /** Migração: assina as linhas antigas (feitas antes da corrente existir). */
    public static function assinarAntigos(): void
    {
        $anterior = '';
        $ultimo = 0;
        foreach (Banco::todos('SELECT * FROM registro ORDER BY id') as $l) {
            $l['sessao'] = (string) ($l['sessao'] ?? '');
            $l['resultado'] = (string) ($l['resultado'] ?? 'ok');
            if ((string) $l['assinatura'] === '') {
                $nova = self::assinar($anterior, $l);
                Banco::q('UPDATE registro SET assinatura = ? WHERE id = ?', [$nova, $l['id']]);
                $l['assinatura'] = $nova;
            }
            $anterior = (string) $l['assinatura'];
            $ultimo = (int) $l['id'];
        }
        if ($ultimo) self::selar($ultimo, $anterior);
    }

    /**
     * Confere a corrente inteira.
     * Devolve ['ok' => bool, 'total' => int, 'problema' => string|null, 'linha' => id|null]
     */
    public static function verificar(): array
    {
        $anterior = '';
        $total = 0;
        $ultimo = 0;
        foreach (Banco::q('SELECT * FROM registro ORDER BY id')->fetchAll() as $l) {
            $total++;
            if (!hash_equals(self::assinar($anterior, $l), (string) $l['assinatura'])) {
                return ['ok' => false, 'total' => $total, 'problema' => 'A linha #' . $l['id'] . ' foi alterada, ou uma linha antes dela foi apagada ou inserida direto no banco.', 'linha' => (int) $l['id']];
            }
            $anterior = (string) $l['assinatura'];
            $ultimo = (int) $l['id'];
        }
        $selo = Ajustes::ler('registro_selo');
        if ($total && $selo === '') return ['ok' => false, 'total' => $total, 'problema' => 'O selo do registro sumiu.', 'linha' => null];
        if ($selo !== '') {
            [$sid, $stotal, $smac] = array_pad(explode('|', $selo, 3), 3, '');
            $esperado = hash_hmac('sha256', "selo|$sid|$stotal|" . (string) Banco::valor('SELECT assinatura FROM registro WHERE id = ?', [(int) $sid]), self::chave());
            if (!hash_equals($esperado, $smac) || (int) $sid !== $ultimo || (int) $stotal !== $total) {
                return ['ok' => false, 'total' => $total, 'problema' => 'Linhas do fim do registro foram apagadas ou o selo foi adulterado.', 'linha' => null];
            }
        }
        return ['ok' => true, 'total' => $total, 'problema' => null, 'linha' => null];
    }

    /** Consulta com filtros: usuario (id), tipo ('seguranca'|'negado'|''), busca (texto). */
    public static function recentes(int $limite = 100, array $filtro = [], int $inicio = 0): array
    {
        [$sqlOnde, $p] = self::onde($filtro);
        return Banco::todos(
            'SELECT r.*, u.nome AS usuario_nome FROM registro r LEFT JOIN usuarios u ON u.id = r.usuario_id'
            . $sqlOnde
            . ' ORDER BY r.id DESC LIMIT ' . max(1, min(1000, $limite)) . ' OFFSET ' . max(0, $inicio),
            $p
        );
    }

    /** Quantas linhas o filtro encontra (para a paginação). */
    public static function contar(array $filtro = []): int
    {
        [$sqlOnde, $p] = self::onde($filtro);
        return (int) Banco::valor('SELECT COUNT(*) FROM registro r' . $sqlOnde, $p);
    }

    /** Monta o WHERE dos filtros do registro: [sql, parâmetros]. */
    private static function onde(array $filtro): array
    {
        $onde = [];
        $p = [];
        if (!empty($filtro['usuario'])) { $onde[] = 'r.usuario_id = ?'; $p[] = (int) $filtro['usuario']; }
        if (($filtro['tipo'] ?? '') === 'negado') $onde[] = "r.resultado = 'negado'";
        if (($filtro['tipo'] ?? '') === 'seguranca') {
            $prefixos = ['login', '2fa', 'senha', 'sessao', 'sessoes', 'novo_dispositivo', 'bloqueio', 'robo', 'manifesto', 'integridade', 'backup', 'instagram_config', 'logout', 'reauth', 'pedidos_export'];
            $onde[] = '(' . implode(' OR ', array_fill(0, count($prefixos), 'r.acao LIKE ?')) . ')';
            foreach ($prefixos as $px) $p[] = $px . '%';
        }
        if (!empty($filtro['busca'])) {
            $onde[] = "(r.acao LIKE ? ESCAPE '!' OR r.detalhe LIKE ? ESCAPE '!' OR r.ip LIKE ? ESCAPE '!')";
            $b = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], (string) $filtro['busca']) . '%';
            array_push($p, $b, $b, $b);
        }
        return [$onde ? ' WHERE ' . implode(' AND ', $onde) : '', $p];
    }

    /**
     * Envia alerta por e-mail com a função mail() do PHP, só se email_alertas estiver no config.php.
     * Devolve true se o servidor aceitou o envio (não garante a entrega: confira a caixa de entrada).
     */
    public static function alertar(string $assunto, string $texto): bool
    {
        $para = (string) cfg('email_alertas', '');
        if ($para === '' || !filter_var($para, FILTER_VALIDATE_EMAIL) || !function_exists('mail')) return false;
        $assunto = '[Formi Art] ' . preg_replace('/[\r\n]+/', ' ', $assunto);
        $host = preg_replace('/[^a-z0-9.\-]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) ?: 'localhost';
        $cab = "Content-Type: text/plain; charset=UTF-8\r\nFrom: Painel Formi Art <nao-responda@" . preg_replace('/^www\./', '', $host) . '>';
        $ok = @mail($para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $texto . "\n\nIP: " . Seguranca::ip() . "\nQuando: " . date('d/m/Y H:i'), $cab);
        if (!$ok) error_log('Alerta por e-mail não foi aceito pelo servidor: ' . $assunto);
        return $ok;
    }
}
