<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

$novos = (int) Banco::valor("SELECT COUNT(*) FROM pedidos WHERE status = 'novo'");
$mes = (int) Banco::valor('SELECT COUNT(*) FROM pedidos WHERE criado_em >= ?', [date('Y-m-01 00:00:00')]);
$mesPassado = (int) Banco::valor('SELECT COUNT(*) FROM pedidos WHERE criado_em >= ? AND criado_em < ?', [date('Y-m-01 00:00:00', strtotime('first day of last month')), date('Y-m-01 00:00:00')]);
$fechados = (int) Banco::valor("SELECT COUNT(*) FROM pedidos WHERE status = 'fechado' AND criado_em >= ?", [date('Y-m-01 00:00:00')]);
$naGaleria = (int) Banco::valor('SELECT COUNT(*) FROM fotos WHERE na_galeria = 1');
$totalFotos = (int) Banco::valor('SELECT COUNT(*) FROM fotos');
$lugares = Fotos::lugares();
$perguntas = Banco::todos('SELECT resposta FROM perguntas WHERE ativo = 1');
$semResposta = count(array_filter($perguntas, fn($p) => preg_match('/\[[^\]]+\]/', $p['resposta'])));
const ULTIMOS_PEDIDOS = 5; // quantos pedidos o resumo mostra; o resto fica em Pedidos
$totalPedidos = (int) Banco::valor('SELECT COUNT(*) FROM pedidos');
$ultimos = array_map(function ($p) { $p['nome'] = Seguranca::decifrarDado($p['nome']); return $p; }, Banco::todos('SELECT id, nome, servicos, status, criado_em FROM pedidos ORDER BY id DESC LIMIT ' . ULTIMOS_PEDIDOS));
$fotosRecentes = Banco::todos('SELECT * FROM fotos ORDER BY id DESC LIMIT 6');
$integridade = Integridade::verificar();
$acessos = Banco::todos("SELECT r.quando, r.ip, u.nome FROM registro r LEFT JOIN usuarios u ON u.id = r.usuario_id WHERE r.acao = 'login' ORDER BY r.id DESC LIMIT 4");
$falhas = (int) Banco::valor("SELECT COUNT(*) FROM registro WHERE acao IN ('login_falhou','2fa_falhou','login_bloqueado','robo_bloqueado','bloqueio_csrf','bloqueio_origem') AND quando >= ?", [date('Y-m-d H:i:s', time() - 86400)]);

// Lista do que falta para o site ficar completo
$passos = [
    ['Ativar a verificação em duas etapas', (bool) (int) $u['totp_ativo'], 'conta.php'],
    ['Trazer as fotos do site para o painel', $totalFotos > 0, 'fotos.php?aba=postadas'],
    ['Ter pelo menos 6 fotos na galeria', $naGaleria >= 6, 'fotos.php?aba=enviar'],
    ['Montar o primeiro antes e depois', (int) Banco::valor('SELECT COUNT(*) FROM pares WHERE ativo = 1') > 0, 'fotos.php?aba=antes-depois'],
    ['Conferir WhatsApp, Instagram e região', (bool) Banco::valor("SELECT COUNT(*) FROM registro WHERE acao = 'textos_editados'"), 'textos.php'],
    ['Completar as respostas das perguntas', $perguntas && !$semResposta, 'perguntas.php'],
];
$feitos = count(array_filter($passos, fn($p) => $p[1]));
$hora = (int) date('G');
$saudacao = $hora < 12 ? 'Bom dia' : ($hora < 18 ? 'Boa tarde' : 'Boa noite');
$dias = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
$meses = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$STATUS = ['novo' => 'Novo', 'respondido' => 'Respondido', 'fechado' => 'Fechado', 'perdido' => 'Não fechou'];

topo('Resumo', $u, 'index');
?>
<header class="cabeca">
  <div>
    <p class="data-hoje"><?= e($dias[(int) date('w')] . ', ' . date('j') . ' de ' . $meses[(int) date('n')]) ?></p>
    <h1><?= e($saudacao) ?>, <?= e(explode(' ', $u['nome'])[0]) ?></h1>
  </div>
  <div class="acoes acoes--topo">
    <a class="botao botao--laranja" href="fotos.php?aba=enviar">Enviar foto</a>
    <a class="botao botao--linha" href="../" target="_blank" rel="noopener">Ver o site</a>
  </div>
</header>

<?php if (!(int) $u['totp_ativo']): ?>
  <div class="aviso aviso--alerta">Sua conta ainda não tem verificação em duas etapas. <a href="conta.php">Ativar agora</a>: leva 1 minuto e impede que alguém entre só com a senha.</div>
<?php endif; ?>
<?php if (!$integridade['ok']): ?>
  <div class="aviso aviso--erro"><strong>Atenção:</strong> <?= $integridade['erro'] ? e($integridade['erro']) : 'arquivos do site mudaram desde a última publicação.' ?> <a href="seguranca.php">Ver detalhes</a></div>
<?php endif; ?>

<section class="numeros">
  <a class="numero numero--laranja" href="pedidos.php?status=novo"><strong><?= $novos ?></strong><span><?= $novos === 1 ? 'pedido novo para responder' : 'pedidos novos para responder' ?></span></a>
  <a class="numero" href="pedidos.php"><strong><?= $mes ?></strong><span><?= $mes === 1 ? 'pedido' : 'pedidos' ?> este mês<?php if ($mesPassado): $d = $mes - $mesPassado; ?> · <em class="<?= $d >= 0 ? 'sobe' : 'desce' ?>"><?= $d >= 0 ? '+' : '' ?><?= $d ?> que o mês passado</em><?php endif; ?></span></a>
  <a class="numero" href="pedidos.php?status=fechado"><strong><?= $fechados ?></strong><span><?= $fechados === 1 ? 'fechado' : 'fechados' ?> este mês</span></a>
  <a class="numero" href="fotos.php"><strong><?= $naGaleria ?></strong><span><?= $naGaleria === 1 ? 'foto' : 'fotos' ?> na galeria · <?= $totalFotos ?> no total</span></a>
</section>

<div class="colunas colunas--resumo">
  <section class="cartao">
    <div class="cartao__topo"><h2>Últimos pedidos</h2><a href="pedidos.php">Ver todos<?= $totalPedidos > ULTIMOS_PEDIDOS ? ' (' . $totalPedidos . ')' : '' ?></a></div>
    <?php if (!$ultimos): ?>
      <p class="vazio">Nenhum pedido ainda. Quando alguém enviar o formulário do site, ele aparece aqui.</p>
    <?php else: ?>
      <ul class="lista">
        <?php foreach ($ultimos as $p): ?>
          <li><a href="pedidos.php?ver=<?= (int) $p['id'] ?>"><strong><?= e($p['nome']) ?></strong><span><?= e(formatarData($p['criado_em'])) ?> · <?= e($p['servicos'] ?: '—') ?></span></a><span class="etiqueta etiqueta--<?= e($p['status']) ?>"><?= e($STATUS[$p['status']] ?? $p['status']) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php if ($totalPedidos > ULTIMOS_PEDIDOS): ?><p class="mais-itens">Mostrando os <?= ULTIMOS_PEDIDOS ?> mais recentes de <?= $totalPedidos ?>. <a href="pedidos.php">Ver todos os pedidos</a></p><?php endif; ?>
    <?php endif; ?>
  </section>

  <section class="cartao progresso">
    <div class="cartao__topo"><h2>Site completo</h2><span class="progresso__conta"><?= $feitos ?> de <?= count($passos) ?></span></div>
    <progress class="progresso__barra" max="<?= count($passos) ?>" value="<?= $feitos ?>" aria-label="Itens concluídos"><?= $feitos ?> de <?= count($passos) ?></progress>
    <ul class="passos-lista">
      <?php foreach ($passos as [$texto, $ok, $link]): ?>
        <li class="<?= $ok ? 'feito' : '' ?>"><?php if ($ok): ?><span><?= e($texto) ?></span><?php else: ?><a href="<?= e($link) ?>"><?= e($texto) ?></a><?php endif; ?></li>
      <?php endforeach; ?>
    </ul>
  </section>
</div>

<section class="cartao">
  <div class="cartao__topo"><h2>Fotos recentes</h2><a href="fotos.php">Todas as fotos</a></div>
  <?php if (!$fotosRecentes): ?>
    <p class="vazio">Nenhuma foto ainda. <a href="fotos.php?aba=enviar">Envie a primeira</a>: dá para editar antes de publicar.</p>
  <?php else: ?>
    <div class="faixa-fotos">
      <?php foreach ($fotosRecentes as $f): ?>
        <a href="fotos.php?aba=postadas#foto-<?= (int) $f['id'] ?>"><img src="<?= e(Fotos::urlPainel($f)) ?>" alt="<?= e($f['titulo']) ?>" loading="lazy"></a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<div class="colunas">
  <section class="cartao">
    <div class="cartao__topo"><h2>Últimos acessos</h2><a href="seguranca.php">Registro</a></div>
    <ul class="lista lista--compacta">
      <?php foreach ($acessos as $a): ?>
        <li><span><strong><?= e($a['nome'] ?? '—') ?></strong> · <?= e(formatarData($a['quando'])) ?></span><code><?= e($a['ip'] === '::1' ? '127.0.0.1' : $a['ip']) ?></code></li>
      <?php endforeach; ?>
    </ul>
    <p class="dica">Não reconhece algum acesso? Troque sua senha em Minha conta: isso derruba todas as outras sessões.</p>
  </section>
  <section class="cartao">
    <div class="cartao__topo"><h2>Proteção</h2><a href="seguranca.php">Detalhes</a></div>
    <ul class="protecao">
      <li class="<?= $integridade['ok'] ? 'ok' : 'erro' ?>"><?= $integridade['ok'] ? 'Arquivos do site sem alteração' : 'Arquivos do site alterados' ?></li>
      <li class="<?= (int) $u['totp_ativo'] ? 'ok' : 'alerta' ?>"><?= (int) $u['totp_ativo'] ? 'Duas etapas ativas na sua conta' : 'Duas etapas desligadas na sua conta' ?></li>
      <li class="<?= $falhas ? 'alerta' : 'ok' ?>"><?= $falhas ?> <?= $falhas === 1 ? 'tentativa bloqueada' : 'tentativas bloqueadas' ?> nas últimas 24 h</li>
      <li class="ok">Pedidos de clientes cifrados no banco</li>
      <li class="ok">Fotos fora do site guardadas em pasta privada</li>
    </ul>
  </section>
</div>
<?php fim();
