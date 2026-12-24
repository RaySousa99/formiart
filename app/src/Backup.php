<?php
/* =========================================================
   BACKUP — cópia cifrada do banco (e das fotos privadas).

   O arquivo .formi é cifrado com a chave do app (config.php):
   sem essa chave ninguém lê, e qualquer alteração no arquivo
   faz a restauração recusar. Guarde uma cópia do config.php
   (ou só da chave_app) num lugar seguro, fora do servidor:
   sem ela o backup não pode ser restaurado.

   Gerar:     php app/bin/backup.php            (tarefa Cron diária)
   Restaurar: php app/bin/restaurar.php ARQUIVO (só pelo terminal)
   ========================================================= */
declare(strict_types=1);

final class Backup
{
    private const CABECALHO = 'FORMIBKP1';
    /** Tabelas copiadas. Sessões abertas e tentativas de login não entram (são temporárias). */
    public const TABELAS = ['usuarios', 'textos', 'perguntas', 'pedidos', 'fotos', 'lugares', 'ajustes', 'registro', 'dispositivos', 'pares', 'obras', 'comparacoes'];
    private const GUARDAR = 14;

    public static function pasta(): string
    {
        $p = FORMI_APP . '/dados/backups';
        if (!is_dir($p)) @mkdir($p, 0700, true);
        return $p;
    }

    /** Conteúdo do arquivo de backup (já cifrado). */
    public static function gerar(bool $comFotos = true): string
    {
        $dados = ['versao' => 1, 'gerado_em' => date('c'), 'banco' => Banco::driver(), 'tabelas' => [], 'fotos' => []];
        foreach (self::TABELAS as $t) $dados['tabelas'][$t] = Banco::todos('SELECT * FROM ' . $t);
        if ($comFotos) {
            foreach ($dados['tabelas']['fotos'] as $f) {
                $arq = Fotos::pastaPrivada() . '/' . $f['arquivo'] . '.webp';
                if (preg_match('/^[a-f0-9]{32}$/', (string) $f['arquivo']) && is_file($arq)) $dados['fotos'][$f['arquivo']] = base64_encode((string) file_get_contents($arq));
            }
        }
        $json = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $gz = function_exists('gzencode');
        return self::CABECALHO . '|' . ($gz ? 'gz' : 'raw') . '|' . Seguranca::cifrar($gz ? gzencode($json, 6) : $json);
    }

    /** Grava na pasta privada app/dados/backups e apaga os mais antigos. Devolve o caminho. */
    public static function salvarNoServidor(bool $comFotos = true): string
    {
        $arquivo = self::pasta() . '/backup-' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.formi';
        if (file_put_contents($arquivo, self::gerar($comFotos), LOCK_EX) === false) throw new RuntimeException('Não foi possível gravar o backup.');
        @chmod($arquivo, 0600);
        $todos = glob(self::pasta() . '/backup-*.formi') ?: [];
        rsort($todos);
        foreach (array_slice($todos, self::GUARDAR) as $velho) @unlink($velho);
        return $arquivo;
    }

    /** Abre e confere um backup. Lança erro se a chave for outra ou o arquivo tiver sido alterado. */
    public static function abrir(string $conteudo): array
    {
        $partes = explode('|', $conteudo, 3);
        if (count($partes) !== 3 || $partes[0] !== self::CABECALHO) throw new InvalidArgumentException('Este arquivo não é um backup do painel.');
        $bruto = Seguranca::decifrar($partes[2]);
        if ($bruto === null) throw new InvalidArgumentException('Não foi possível abrir: a chave_app é outra ou o arquivo foi alterado.');
        if ($partes[1] === 'gz') {
            if (!function_exists('gzdecode')) throw new RuntimeException('Ative a extensão zlib do PHP para restaurar este backup.');
            $bruto = gzdecode($bruto);
        }
        $d = json_decode((string) $bruto, true);
        if (!is_array($d) || ($d['versao'] ?? 0) !== 1 || !is_array($d['tabelas'] ?? null)) throw new InvalidArgumentException('Backup em formato desconhecido.');
        return $d;
    }

    /** Troca TODO o conteúdo do banco pelo do backup. Só pelo terminal (bin/restaurar.php). */
    public static function restaurar(array $d): array
    {
        if (PHP_SAPI !== 'cli') throw new RuntimeException('Restauração só pelo terminal.');
        $resumo = [];
        $pdo = Banco::pdo();
        $pdo->beginTransaction();
        try {
            foreach (self::TABELAS as $t) {
                if (!isset($d['tabelas'][$t]) || !is_array($d['tabelas'][$t])) continue;
                $colunas = Banco::colunas($t);
                Banco::q('DELETE FROM ' . $t);
                foreach ($d['tabelas'][$t] as $linha) {
                    $linha = array_intersect_key((array) $linha, array_flip($colunas));
                    if (!$linha) continue;
                    $nomes = array_keys($linha);
                    Banco::q('INSERT INTO ' . $t . ' (' . implode(', ', $nomes) . ') VALUES (' . implode(', ', array_fill(0, count($nomes), '?')) . ')', array_values($linha));
                }
                $resumo[$t] = count($d['tabelas'][$t]);
            }
            Banco::q('DELETE FROM sessoes'); // ninguém continua logado depois de restaurar
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        foreach ((array) ($d['fotos'] ?? []) as $hex => $b64) {
            if (!preg_match('/^[a-f0-9]{32}$/', (string) $hex)) continue;
            $bin = base64_decode((string) $b64, true);
            if ($bin === false || substr($bin, 0, 4) !== 'RIFF' || substr($bin, 8, 4) !== 'WEBP') continue;
            file_put_contents(Fotos::pastaPrivada() . '/' . $hex . '.webp', $bin);
            @chmod(Fotos::pastaPrivada() . '/' . $hex . '.webp', 0600);
        }
        $resumo['fotos_arquivos'] = count((array) ($d['fotos'] ?? []));
        return $resumo;
    }
}
