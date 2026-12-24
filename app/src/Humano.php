<?php
/* =========================================================
   HUMANO — barra robôs, IAs e automação.
   1) Bloqueia pelo "nome do programa" (User-Agent) robôs de IA,
      raspadores e ferramentas de automação.
   2) Toda ação (POST) precisa de uma "prova de trabalho": um
      cálculo que o navegador faz em menos de 1 segundo para uma
      pessoa, mas que fica caro para quem tenta milhares de vezes.
      Cada prova é assinada, vale 10 minutos e só pode ser usada
      uma vez.
   3) Sinais do navegador: recusa navegadores controlados por
      programa (navigator.webdriver) e envios sem nenhum clique
      ou tecla de verdade.
   Limite honesto: nada no mundo identifica com certeza uma IA
   usando o navegador normal de uma pessoa. Para isso existe a
   senha + verificação em duas etapas.
   ========================================================= */
declare(strict_types=1);

final class Humano
{
    /** Robôs de IA (treino, busca e agentes) — bloqueados em tudo. */
    public const ROBOS_IA = 'GPTBot|ChatGPT-User|ChatGPT-Agent|OAI-SearchBot|ClaudeBot|Claude-User|Claude-SearchBot|Claude-Web|anthropic-ai|CCBot|Google-Extended|GoogleOther|Google-CloudVertexBot|PerplexityBot|Perplexity-User|Bytespider|Amazonbot|Applebot-Extended|meta-externalagent|meta-externalfetcher|FacebookBot|Diffbot|cohere-ai|cohere-training-data-crawler|YouBot|Omgilibot|Omgili|ImagesiftBot|Timpibot|DuckAssistBot|MistralAI-User|PanguBot|AI2Bot|Ai2Bot-Dolma|img2dataset|Webzio-Extended|iaskspider|Brightbot|QualifiedBot|DeepSeekBot|GrokBot|xAI-Bot|TikTokSpider|FriendlyCrawler|Kangaroo Bot|Novellum|PetalBot|SemrushBot-OCOB|VelenPublicWebCrawler|Crawl4AI|FirecrawlAgent|Jina|Scrapy';

    /** Ferramentas de automação e programas que não são navegadores — bloqueados no painel, instalação e API. */
    public const AUTOMACAO = 'HeadlessChrome|PhantomJS|Selenium|WebDriver|Puppeteer|Playwright|Cypress|python|curl|wget|httpie|Go-http-client|okhttp|axios|node-fetch|undici|aiohttp|httpx|libwww|Java/|Ruby|Postman|Insomnia|bot|crawler|spider|scraper|headless';

    private const VALIDADE = 600; // 10 minutos

    private static function ligado(): bool
    {
        return (bool) cfg('bloquear_automacao', true);
    }

    /** É robô de IA ou programa de automação? (não depende da configuração) */
    public static function eRobo(string $ua, bool $incluirAutomacao = true): bool
    {
        if (preg_match('~(' . self::ROBOS_IA . ')~i', $ua)) return true;
        return $incluirAutomacao && ($ua === '' || (bool) preg_match('~(' . self::AUTOMACAO . ')~i', $ua));
    }

    /** Barra pelo User-Agent. Chame no topo do painel, instalação e API. */
    public static function bloquearRobos(bool $restrito = true): void
    {
        $ua = (string) ($_SERVER['HTTP_USER_AGENT'] ?? '');
        if (!self::eRobo($ua, $restrito && self::ligado())) return;
        self::registrarBloqueio('Programa: ' . mb_substr($ua, 0, 120));
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Acesso negado.');
    }

    /** Desafio assinado para o navegador resolver. */
    public static function desafio(int $bits = 15): string
    {
        $dados = rtrim(strtr(base64_encode(json_encode([
            's' => bin2hex(random_bytes(12)),
            'd' => $bits,
            'e' => time() + self::VALIDADE,
        ])), '+/', '-_'), '=');
        return $dados . '.' . self::assinar($dados);
    }

    private static function assinar(string $dados): string
    {
        return hash_hmac('sha256', 'prova|' . $dados, (string) cfg('chave_app'));
    }

    /** Campos escondidos que vão em todo formulário protegido. */
    public static function campos(int $bits = 15): string
    {
        return '<input type="hidden" name="prova_desafio" value="' . htmlspecialchars(self::desafio($bits), ENT_QUOTES) . '">'
            . '<input type="hidden" name="prova_nonce" value="">'
            . '<input type="hidden" name="prova_sinais" value="">';
    }

    /**
     * Confere a prova. Devolve null se for humano, ou o motivo da recusa.
     * $minBits impede que alguém troque o desafio por um mais fácil.
     */
    public static function verificar(?string $desafio, ?string $nonce, ?string $sinais, int $minBits = 15): ?string
    {
        $desafio = (string) $desafio;
        $nonce = (string) $nonce;
        if (!preg_match('/^[A-Za-z0-9_-]+\.[a-f0-9]{64}$/', $desafio) || !preg_match('/^\d{1,12}$/', $nonce)) return 'sem prova';
        [$dados, $assinatura] = explode('.', $desafio, 2);
        if (!hash_equals(self::assinar($dados), $assinatura)) return 'prova adulterada';
        $d = json_decode((string) base64_decode(strtr($dados, '-_', '+/')), true);
        if (!is_array($d) || !isset($d['s'], $d['d'], $d['e'])) return 'prova inválida';
        if ($d['e'] < time()) return 'prova vencida';
        if ((int) $d['d'] < $minBits) return 'prova fraca';
        if (!self::zerosIniciais(hash('sha256', $d['s'] . ':' . $nonce, true), (int) $d['d'])) return 'cálculo errado';

        // Uso único
        $chave = 'prova:' . $d['s'];
        if (Seguranca::contarTentativas($chave, 20) > 0) return 'prova reutilizada';
        Seguranca::registrarTentativa($chave);

        // Sinais do navegador
        if (self::ligado()) {
            $s = json_decode((string) $sinais, true);
            if (!is_array($s)) return 'sem sinais';
            if (!empty($s['w'])) return 'navegador controlado por programa';
            if ((int) ($s['i'] ?? 0) < 1) return 'nenhuma interação humana';
            if ((int) ($s['t'] ?? 0) < 800) return 'rápido demais';
        }
        return null;
    }

    /** Atalho para formulários: confere $_POST e encerra com 403 se for robô. */
    public static function exigir(int $minBits = 15): void
    {
        if (self::conferir($minBits) === null) return;
        http_response_code(403);
        exit('Não conseguimos confirmar que é uma pessoa usando o navegador. Recarregue a página e tente de novo.');
    }

    /** Como exigir(), mas devolve o motivo (ou null) em vez de encerrar a página. */
    public static function conferir(int $minBits = 15): ?string
    {
        $motivo = self::verificar($_POST['prova_desafio'] ?? null, $_POST['prova_nonce'] ?? null, $_POST['prova_sinais'] ?? null, $minBits);
        if ($motivo !== null) self::registrarBloqueio('Ação recusada: ' . $motivo);
        return $motivo;
    }

    private static function zerosIniciais(string $binario, int $bits): bool
    {
        $bytes = intdiv($bits, 8);
        for ($i = 0; $i < $bytes; $i++) if ($binario[$i] !== "\0") return false;
        $resto = $bits % 8;
        return $resto === 0 || (ord($binario[$bytes]) >> (8 - $resto)) === 0;
    }

    /** Registra no máximo 1 bloqueio por IP a cada 10 min (evita encher o registro). */
    private static function registrarBloqueio(string $detalhe): void
    {
        try {
            $chave = 'robo_log:' . Seguranca::ip();
            if (Seguranca::contarTentativas($chave, 10) > 0) return;
            Seguranca::registrarTentativa($chave);
            Registro::acao('robo_bloqueado', $detalhe, null);
        } catch (Throwable $e) {
            // banco indisponível: o bloqueio continua valendo
        }
    }
}
