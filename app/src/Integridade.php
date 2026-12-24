<?php
/* =========================================================
   INTEGRIDADE — detecta se alguém mudou os arquivos do site.
   Depois de publicar, gere o "manifesto" (impressão digital de
   cada arquivo). O painel e a tarefa agendada comparam e avisam
   se algum arquivo foi alterado, apagado ou se apareceu um novo.
   ========================================================= */
declare(strict_types=1);

final class Integridade
{
    /** Pastas/arquivos que mudam pelo próprio painel e não entram no manifesto. */
    private const IGNORAR = ['#^uploads/obras/[a-f0-9]{32}\.webp$#', '#^conteudo\.json$#', '#^uploads/instagram/[a-f0-9]{32}\.jpg$#', '#^painel/instalar\.php$#'];
    private const EXTENSOES = ['html', 'htm', 'css', 'js', 'php', 'phtml', 'phar', 'json', 'svg', 'htaccess', 'webmanifest', 'txt', 'xml', 'ico', 'png', 'webp', 'jpg', 'jpeg', 'woff2', 'mp4', 'sh', 'py', 'pl', 'cgi', 'ini', 'inc', 'pht', 'phps', 'shtml', 'asp', 'aspx', 'jsp'];

    private static function manifestoArquivo(): string
    {
        return FORMI_APP . '/dados/manifesto.json';
    }

    private static function raiz(): string
    {
        return rtrim((string) cfg('pasta_site'), '/');
    }

    /** Lista [caminho relativo => sha256] dos arquivos do site. */
    public static function varrer(): array
    {
        $raiz = self::raiz();
        $saida = [];
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
        foreach ($it as $arq) {
            if (!$arq->isFile()) continue;
            $rel = ltrim(str_replace('\\', '/', substr($arq->getPathname(), strlen($raiz))), '/');
            if (str_starts_with($rel, '.git/') || str_starts_with($rel, 'app/')) continue;
            $ext = strtolower(pathinfo($rel, PATHINFO_EXTENSION) ?: basename($rel, '.'));
            if (basename($rel) === '.htaccess') $ext = 'htaccess';
            if (!in_array($ext, self::EXTENSOES, true)) continue;
            foreach (self::IGNORAR as $padrao) if (preg_match($padrao, $rel)) continue 2;
            $saida[$rel] = hash_file('sha256', $arq->getPathname());
        }
        ksort($saida);
        return $saida;
    }

    public static function gerarManifesto(): int
    {
        $lista = self::varrer();
        $dados = ['gerado_em' => date('c'), 'arquivos' => $lista];
        $assinado = json_encode($dados, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        // Assinatura com a chave do app: impede que um invasor troque o manifesto junto com os arquivos
        $assinatura = hash_hmac('sha256', $assinado, (string) cfg('chave_app'));
        file_put_contents(self::manifestoArquivo(), json_encode(['dados' => $dados, 'assinatura' => $assinatura], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
        return count($lista);
    }

    /** Compara com o manifesto. Devolve ['ok'=>bool, 'alterados'=>[], 'novos'=>[], 'removidos'=>[], 'gerado_em'=>, 'erro'=>?] */
    public static function verificar(): array
    {
        $base = ['ok' => false, 'alterados' => [], 'novos' => [], 'removidos' => [], 'gerado_em' => null, 'erro' => null];
        if (!is_file(self::manifestoArquivo())) return ['erro' => 'Manifesto ainda não gerado.'] + $base;
        $m = json_decode((string) file_get_contents(self::manifestoArquivo()), true);
        $dados = $m['dados'] ?? null;
        $conferir = json_encode($dados, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!$dados || !hash_equals(hash_hmac('sha256', (string) $conferir, (string) cfg('chave_app')), (string) ($m['assinatura'] ?? ''))) {
            return ['erro' => 'O manifesto foi alterado ou está corrompido.'] + $base;
        }
        $antes = $dados['arquivos'];
        $agora = self::varrer();
        $r = $base;
        $r['gerado_em'] = $dados['gerado_em'];
        foreach ($agora as $arq => $h) {
            if (!isset($antes[$arq])) $r['novos'][] = $arq;
            elseif (!hash_equals($antes[$arq], $h)) $r['alterados'][] = $arq;
        }
        foreach ($antes as $arq => $h) if (!isset($agora[$arq])) $r['removidos'][] = $arq;
        $r['ok'] = !$r['novos'] && !$r['alterados'] && !$r['removidos'];
        return $r;
    }
}
