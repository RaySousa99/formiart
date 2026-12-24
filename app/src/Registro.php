<?php
/* =========================================================
   REGISTRO — quem fez o quê, quando e de onde.
   ========================================================= */
declare(strict_types=1);

final class Registro
{
    public static function acao(string $acao, string $detalhe = '', ?int $usuarioId = null): void
    {
        try {
            $usuarioId ??= $_SESSION['usuario_id'] ?? null;
            Banco::q(
                'INSERT INTO registro (usuario_id, acao, detalhe, ip, quando) VALUES (?, ?, ?, ?, ?)',
                [$usuarioId, mb_substr($acao, 0, 60), mb_substr($detalhe, 0, 500), Seguranca::ip(), Banco::agora()]
            );
        } catch (Throwable $e) {
            error_log('Falha ao registrar ação: ' . $e->getMessage());
        }
    }

    public static function recentes(int $limite = 100): array
    {
        return Banco::todos(
            'SELECT r.*, u.nome AS usuario_nome FROM registro r LEFT JOIN usuarios u ON u.id = r.usuario_id ORDER BY r.id DESC LIMIT ' . max(1, min(500, $limite))
        );
    }

    /** Envia alerta por e-mail, se configurado. */
    public static function alertar(string $assunto, string $texto): void
    {
        $para = (string) cfg('email_alertas', '');
        if ($para === '' || !filter_var($para, FILTER_VALIDATE_EMAIL)) return;
        $assunto = '[Formi Art] ' . preg_replace('/[\r\n]+/', ' ', $assunto);
        @mail($para, $assunto, $texto . "\n\nIP: " . Seguranca::ip() . "\nQuando: " . date('d/m/Y H:i'), 'Content-Type: text/plain; charset=UTF-8');
    }
}
