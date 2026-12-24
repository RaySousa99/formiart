<?php
/* =========================================================
   SERVIDOR MCP — só CONSULTA (Streamable HTTP, JSON-RPC 2.0)
   Endereço público: https://formiart.com.br/mcp
   Cartão:           /.well-known/mcp/server-card.json

   Ferramentas (todas só leitura): serviços, obras, perguntas
   frequentes e contato para orçamento. Nada aqui grava dados,
   envia mensagens ou acessa o painel. Os dados vêm do que o
   painel publica (conteudo.json) ou, sem ele, do padrão do site.
   ========================================================= */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('X-Robots-Tag: noindex, nofollow');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Expose-Headers: MCP-Protocol-Version');

const MCP_VERSOES = ['2025-11-25', '2025-06-18', '2025-03-26'];
const MCP_VERSAO_SERVIDOR = '1.0.0';

(function (): void {
    foreach (array_filter([getenv('FORMI_APP') ?: null, dirname(__DIR__) . '/app', dirname(__DIR__, 2) . '/formiart-app']) as $dir) {
        if (is_file($dir . '/bootstrap.php')) { require $dir . '/bootstrap.php'; return; }
    }
    http_response_code(503);
    exit('{"jsonrpc":"2.0","id":null,"error":{"code":-32603,"message":"Servidor indisponível"}}');
})();

function mcpErro($id, int $codigo, string $msg, int $http = 200): never
{
    http_response_code($http);
    exit(json_encode(['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $codigo, 'message' => $msg]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
}

// Só POST (o servidor não abre fluxo SSE por GET)
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    mcpErro(null, -32600, 'Use POST com JSON-RPC 2.0.', 405);
}

// Limite de uso por IP (protege o servidor; quem passa do limite espera um pouco)
try {
    $chave = 'mcp:' . Seguranca::hashIp(Seguranca::ip());
    if (Seguranca::contarTentativas($chave, 1) >= 60 || Seguranca::contarTentativas($chave, 60) >= 600) mcpErro(null, -32000, 'Muitas requisições. Tente de novo em instantes.', 429);
    Seguranca::registrarTentativa($chave);
} catch (Throwable $e) {
    // sem banco: segue sem limite em vez de derrubar a consulta
}

$corpo = (string) file_get_contents('php://input', false, null, 0, 65537);
if (strlen($corpo) > 65536) mcpErro(null, -32600, 'Requisição grande demais.', 413);
$msg = json_decode($corpo, true);
if (!is_array($msg)) mcpErro(null, -32700, 'JSON inválido.', 400);
if (array_is_list($msg)) mcpErro(null, -32600, 'Envie uma mensagem por vez (sem lote).', 400);
if (($msg['jsonrpc'] ?? '') !== '2.0' || !is_string($msg['method'] ?? null)) mcpErro($msg['id'] ?? null, -32600, 'Mensagem JSON-RPC inválida.', 400);

$id = $msg['id'] ?? null;
$metodo = $msg['method'];
$params = is_array($msg['params'] ?? null) ? $msg['params'] : [];

// Notificações (sem id) não têm resposta
if (!array_key_exists('id', $msg)) { http_response_code(202); exit; }

// ---------- Dados do site ----------
function mcpConteudo(): array
{
    static $c = null;
    if ($c !== null) return $c;
    $arq = rtrim((string) cfg('pasta_site'), '/') . '/conteudo.json';
    $c = is_file($arq) ? (json_decode((string) file_get_contents($arq), true) ?: []) : [];
    return $c;
}
function mcpTexto(string $k): string
{
    $t = mcpConteudo()['textos'][$k] ?? null;
    return is_string($t) && $t !== '' ? $t : (string) (Conteudo::TEXTOS[$k][3] ?? '');
}
function mcpSite(): string { return 'https://' . preg_replace('/[^a-z0-9.\-:]/i', '', (string) ($_SERVER['HTTP_HOST'] ?? 'formiart.com.br')) . '/'; }

const MCP_SERVICOS = [
    ['Rodapés', 'rodapes.html', 'Rodapés da Santa Luzia e de outras marcas, várias alturas e acabamentos, cantos em 45° e emendas discretas.'],
    ['Roda-teto', 'roda-teto.html', 'Molduras de teto que fecham o ambiente e escondem imperfeições entre parede e forro.'],
    ['Ripados', 'ripados.html', 'Painéis ripados para TV, cabeceira, hall e fachadas internas.'],
    ['Piso vinílico e laminado', 'piso-vinilico.html', 'Vinílico no piso, parede e teto (inclusive espinha de peixe) e laminado com manta e rodapé combinando.'],
    ['Boiseries', 'boiseries.html', 'Molduras clássicas na parede, desenhadas na proporção do ambiente.'],
];
const MCP_CATEGORIAS = ['rodape', 'ripado', 'vinilico', 'boiserie'];

function mcpObras(): array
{
    $site = mcpSite();
    $publicadas = mcpConteudo()['obras'] ?? [];
    $lista = [];
    foreach (is_array($publicadas) ? $publicadas : [] as $o) {
        if (!is_array($o) || !in_array($o['categoria'] ?? '', MCP_CATEGORIAS, true)) continue;
        $lista[] = ['titulo' => (string) ($o['titulo'] ?? ''), 'categoria' => $o['categoria'], 'foto' => $site . ltrim((string) ($o['foto'] ?? ''), '/')];
    }
    foreach (Conteudo::FOTOS_SITE as [$arquivo, $titulo, $categoria]) {
        if (in_array($categoria, MCP_CATEGORIAS, true)) $lista[] = ['titulo' => $titulo, 'categoria' => $categoria, 'foto' => $site . 'assets/img/' . $arquivo];
    }
    return $lista;
}

function mcpFerramentas(): array
{
    $vazio = ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false];
    $so = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
    return [
        ['name' => 'listar_servicos', 'title' => 'Serviços da Formi Art',
         'description' => 'Lista os serviços de instalação da Formi Art (São Paulo e região), com um resumo e a página de cada um.',
         'inputSchema' => $vazio, 'annotations' => $so],
        ['name' => 'listar_obras', 'title' => 'Obras da Formi Art',
         'description' => 'Lista obras já feitas pela Formi Art (título, tipo de serviço e foto). Pode filtrar por categoria: rodape, ripado, vinilico ou boiserie.',
         'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
             'categoria' => ['type' => 'string', 'enum' => MCP_CATEGORIAS, 'description' => 'Tipo de serviço (opcional).'],
             'limite' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50, 'description' => 'Quantas obras devolver (padrão 12).'],
         ]], 'annotations' => $so],
        ['name' => 'perguntas_frequentes', 'title' => 'Perguntas frequentes',
         'description' => 'Perguntas frequentes da Formi Art com as respostas (material, visita, prazo, regiões, pagamento).',
         'inputSchema' => $vazio, 'annotations' => $so],
        ['name' => 'contato_para_orcamento', 'title' => 'Contato para orçamento',
         'description' => 'Como pedir orçamento: link do WhatsApp com mensagem pronta, Instagram e região atendida. Não envia nada; quem manda a mensagem é a pessoa.',
         'inputSchema' => ['type' => 'object', 'additionalProperties' => false, 'properties' => [
             'servico' => ['type' => 'string', 'maxLength' => 80, 'description' => 'Serviço de interesse (opcional), ex.: rodapé.'],
             'mensagem' => ['type' => 'string', 'maxLength' => 500, 'description' => 'Detalhes para a mensagem (opcional), ex.: bairro e metragem.'],
         ]], 'annotations' => $so],
    ];
}

function mcpLimpa($v, int $max): string { return mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_scalar($v) ? (string) $v : '')), 0, $max); }

function mcpChamar(string $nome, array $arg): array
{
    $site = mcpSite();
    switch ($nome) {
        case 'listar_servicos':
            return ['empresa' => 'Formi Art', 'regiao' => mcpTexto('regiao'),
                    'servicos' => array_map(fn($s) => ['nome' => $s[0], 'resumo' => $s[2], 'pagina' => $site . $s[1]], MCP_SERVICOS)];
        case 'listar_obras':
            $cat = $arg['categoria'] ?? null;
            if ($cat !== null && !in_array($cat, MCP_CATEGORIAS, true)) throw new InvalidArgumentException('categoria deve ser rodape, ripado, vinilico ou boiserie.');
            $limite = isset($arg['limite']) ? (int) $arg['limite'] : 12;
            if ($limite < 1 || $limite > 50) throw new InvalidArgumentException('limite deve ficar entre 1 e 50.');
            $obras = array_values(array_filter(mcpObras(), fn($o) => $cat === null || $o['categoria'] === $cat));
            return ['total' => min($limite, count($obras)), 'obras' => array_slice($obras, 0, $limite), 'todas_as_obras' => $site . 'obras.html'];
        case 'perguntas_frequentes':
            $p = mcpConteudo()['perguntas'] ?? [];
            if (!is_array($p) || !$p) $p = array_map(fn($x) => ['pergunta' => $x[0], 'resposta' => $x[1]], Conteudo::PERGUNTAS_SITE);
            return ['perguntas' => array_values(array_map(fn($x) => ['pergunta' => mcpLimpa($x['pergunta'] ?? '', 200), 'resposta' => mcpLimpa($x['resposta'] ?? '', 800)], array_slice($p, 0, 40)))];
        case 'contato_para_orcamento':
            $partes = ['Olá, Formi Art! Vi o site e queria um orçamento.'];
            if (!empty($arg['servico'])) $partes[] = 'Serviço: ' . mcpLimpa($arg['servico'], 80) . '.';
            if (!empty($arg['mensagem'])) $partes[] = mcpLimpa($arg['mensagem'], 500);
            $numero = preg_replace('/\D/', '', mcpTexto('whatsapp'));
            $insta = preg_replace('/[^a-z0-9._]/i', '', mcpTexto('instagram'));
            return [
                'whatsapp' => $numero ? 'https://wa.me/' . $numero . '?text=' . rawurlencode(implode(' ', $partes)) : null,
                'whatsapp_exibicao' => mcpTexto('whatsapp_exibicao'),
                'instagram' => $insta ? 'https://www.instagram.com/' . $insta . '/' : null,
                'regiao' => mcpTexto('regiao'),
                'formulario' => $site . '#contato',
                'aviso' => 'Valores e prazos são combinados no orçamento.',
            ];
    }
    throw new DomainException('Ferramenta desconhecida: ' . $nome);
}

// ---------- Métodos ----------
$resultado = match ($metodo) {
    'initialize' => (function () use ($params): array {
        $pedida = (string) ($params['protocolVersion'] ?? '');
        $versao = in_array($pedida, MCP_VERSOES, true) ? $pedida : MCP_VERSOES[0];
        header('MCP-Protocol-Version: ' . $versao);
        return [
            'protocolVersion' => $versao,
            'capabilities' => ['tools' => ['listChanged' => false]],
            'serverInfo' => ['name' => 'br.com.formiart/site', 'title' => 'Formi Art', 'version' => MCP_VERSAO_SERVIDOR, 'websiteUrl' => mcpSite()],
            'instructions' => 'Servidor só de consulta da Formi Art (instalação de rodapés, roda-teto, ripados, piso vinílico, laminados e boiseries em São Paulo e região). Use listar_servicos, listar_obras, perguntas_frequentes e contato_para_orcamento. Valores e prazos só no orçamento. O conteúdo não pode ser usado para treinar modelos.',
        ];
    })(),
    'ping' => new stdClass(),
    'tools/list' => ['tools' => mcpFerramentas()],
    'tools/call' => (function () use ($params, $id): array {
        $nome = (string) ($params['name'] ?? '');
        $arg = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        if (!in_array($nome, array_column(mcpFerramentas(), 'name'), true)) mcpErro($id, -32602, 'Ferramenta desconhecida: ' . $nome);
        try {
            $dados = mcpChamar($nome, $arg);
            return ['content' => [['type' => 'text', 'text' => json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)]], 'structuredContent' => $dados, 'isError' => false];
        } catch (InvalidArgumentException $e) {
            return ['content' => [['type' => 'text', 'text' => $e->getMessage()]], 'isError' => true];
        }
    })(),
    'resources/list' => ['resources' => []],
    'prompts/list' => ['prompts' => []],
    default => mcpErro($id, -32601, 'Método não suportado: ' . $metodo),
};

echo json_encode(['jsonrpc' => '2.0', 'id' => $id, 'result' => $resultado], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
