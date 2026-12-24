<?php
/* =========================================================
   API DE ORÇAMENTO — recebe o formulário do site e salva no painel.
   Proteções: só POST JSON deste site, tamanho máximo, campo-isca
   para robôs, tempo mínimo de preenchimento, limite por IP e
   validação de cada campo. O IP é guardado só como código (hash).
   ========================================================= */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('X-Robots-Tag: noindex, nofollow, noai, noimageai');

function responder(int $codigo, array $dados): never
{
    http_response_code($codigo);
    echo json_encode($dados, JSON_UNESCAPED_UNICODE);
    exit;
}

(function (): void {
    foreach (array_filter([getenv('FORMI_APP') ?: null, dirname(__DIR__, 2) . '/formiart-app', dirname(__DIR__) . '/app']) as $dir) {
        if (is_file($dir . '/bootstrap.php') && is_file($dir . '/config.php')) { require $dir . '/bootstrap.php'; return; }
    }
    responder(503, ['ok' => false, 'erro' => 'indisponivel']);
})();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') responder(405, ['ok' => false, 'erro' => 'metodo']);
Humano::bloquearRobos();
if (!Seguranca::origemConfiavel()) responder(403, ['ok' => false, 'erro' => 'origem']);
if (!str_starts_with(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) responder(415, ['ok' => false, 'erro' => 'formato']);

$bruto = file_get_contents('php://input', false, null, 0, 8193);
if ($bruto === false || strlen($bruto) > 8192) responder(413, ['ok' => false, 'erro' => 'grande']);
$d = json_decode($bruto, true);
if (!is_array($d)) responder(400, ['ok' => false, 'erro' => 'formato']);

$ip = Seguranca::ip();
$ipHash = Seguranca::hashIp($ip);

// Robôs: preenchem o campo escondido ou enviam rápido demais. Respondemos "ok" sem salvar (não ensinamos o robô).
if (!empty($d['site']) || (int) ($d['tempo'] ?? 0) < 2500) {
    Registro::acao('spam_bloqueado', 'Formulário de orçamento (robô)', null);
    responder(200, ['ok' => true]);
}

// Prova humana (cálculo + sinais do navegador)
if ($motivo = Humano::verificar($d['prova_desafio'] ?? null, $d['prova_nonce'] ?? null, $d['prova_sinais'] ?? null, 16)) {
    Registro::acao('robo_bloqueado', 'Orçamento recusado: ' . $motivo, null);
    responder(403, ['ok' => false, 'erro' => 'humano']);
}

// Limite por IP: 5 pedidos por hora, 15 por dia
if (Seguranca::contarTentativas('orc:' . $ipHash, 60) >= 5 || Seguranca::contarTentativas('orc:' . $ipHash, 1440) >= 15) {
    responder(429, ['ok' => false, 'erro' => 'limite']);
}

$nome = Seguranca::texto($d['nome'] ?? '', 80);
$telefone = preg_replace('/\D/', '', (string) ($d['telefone'] ?? '')) ?? '';
$local = Seguranca::texto($d['local'] ?? '', 120);
$mensagem = Seguranca::texto($d['mensagem'] ?? '', 2000);
$permitidos = ['Rodapés', 'Roda-teto', 'Ripados', 'Piso vinílico', 'Laminados', 'Boiseries'];
$servicos = array_values(array_intersect($permitidos, array_map('strval', is_array($d['servicos'] ?? null) ? $d['servicos'] : [])));

if (mb_strlen($nome) < 2 || strlen($telefone) < 10 || strlen($telefone) > 13 || !$servicos) {
    responder(422, ['ok' => false, 'erro' => 'campos']);
}
// Links em pedido de orçamento são quase sempre spam
if (preg_match('#https?://|www\.#i', $nome . ' ' . $local . ' ' . $mensagem) && substr_count(strtolower($mensagem), 'http') > 1) {
    Registro::acao('spam_bloqueado', 'Pedido com vários links', null);
    responder(200, ['ok' => true]);
}

Banco::migrar();
try {
    Seguranca::registrarTentativa('orc:' . $ipHash);
    Banco::q(
        // Dados do cliente ficam cifrados no banco: se alguém copiar o banco, não consegue ler
        'INSERT INTO pedidos (nome, telefone, local, servicos, mensagem, status, ip_hash, nota, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [Seguranca::cifrarDado($nome), Seguranca::cifrarDado($telefone), Seguranca::cifrarDado($local), implode(', ', $servicos), Seguranca::cifrarDado($mensagem), 'novo', $ipHash, '', Banco::agora(), Banco::agora()]
    );
} catch (Throwable $e) {
    error_log('Orçamento: ' . $e->getMessage());
    responder(503, ['ok' => false, 'erro' => 'indisponivel']);
}
responder(201, ['ok' => true]);
