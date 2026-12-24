<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

$novos = (int) Banco::valor("SELECT COUNT(*) FROM pedidos WHERE status = 'novo'");
$mes = (int) Banco::valor('SELECT COUNT(*) FROM pedidos WHERE criado_em >= ?', [date('Y-m-01 00:00:00')]);
$obras = (int) Banco::valor('SELECT COUNT(*) FROM obras WHERE ativo = 1');
$semFoto = (int) Banco::valor("SELECT COUNT(*) FROM obras WHERE ativo = 1 AND foto = ''");
$ultimos = Banco::todos('SELECT * FROM pedidos ORDER BY id DESC LIMIT 5');
$integridade = Integridade::verificar();
$acessos = Banco::todos("SELECT r.quando, r.ip, u.nome FROM registro r LEFT JOIN usuarios u ON u.id = r.usuario_id WHERE r.acao = 'login' ORDER BY r.id DESC LIMIT 4");
$falhas = (int) Banco::valor("SELECT COUNT(*) FROM registro WHERE acao IN ('login_falhou','2fa_falhou','login_bloqueado') AND quando >= ?", [date('Y-m-d H:i:s', time() - 86400)]);

topo('Resumo', $u, 'index');
?>
<header class="cabeca">
  <h1>Olá, <?= e(explode(' ', $u['nome'])[0]) ?></h1>
  <a class="botao botao--linha" href="../" target="_blank" rel="noopener">Ver o site</a>
</header>

<?php if (!(int) $u['totp_ativo']): ?>
  <div class="aviso aviso--alerta">Sua conta ainda não tem verificação em duas etapas. <a href="conta.php">Ativar agora</a> — leva 1 minuto e impede que alguém entre só com a senha.</div>
<?php endif; ?>
<?php if (!$integridade['ok']): ?>
  <div class="aviso aviso--erro"><strong>Atenção:</strong> <?= $integridade['erro'] ? e($integridade['erro']) : 'arquivos do site mudaram desde a última publicação.' ?> <a href="seguranca.php">Ver detalhes</a></div>
<?php endif; ?>

<section class="numeros">
  <a class="numero numero--laranja" href="pedidos.php?status=novo"><strong><?= $novos ?></strong><span>pedidos novos</span></a>
  <a class="numero" href="pedidos.php"><strong><?= $mes ?></strong><span>pedidos este mês</span></a>
  <a class="numero" href="obras.php"><strong><?= $obras ?></strong><span>obras no site<?= $semFoto ? " · $semFoto sem foto" : '' ?></span></a>
  <a class="numero<?= $falhas ? ' numero--alerta' : '' ?>" href="seguranca.php"><strong><?= $falhas ?></strong><span>tentativas bloqueadas em 24 h</span></a>
</section>

<div class="colunas">
  <section class="cartao">
    <div class="cartao__topo"><h2>Últimos pedidos</h2><a href="pedidos.php">Ver todos</a></div>
    <?php if (!$ultimos): ?>
      <p class="vazio">Nenhum pedido ainda. Quando alguém enviar o formulário do site, ele aparece aqui.</p>
    <?php else: ?>
      <ul class="lista">
        <?php foreach ($ultimos as $p): ?>
          <li><a href="pedidos.php?ver=<?= (int) $p['id'] ?>"><strong><?= e($p['nome']) ?></strong><span><?= e($p['servicos']) ?></span></a><span class="etiqueta etiqueta--<?= e($p['status']) ?>"><?= e(ucfirst($p['status'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>
  <section class="cartao">
    <div class="cartao__topo"><h2>Últimos acessos</h2><a href="seguranca.php">Registro</a></div>
    <ul class="lista lista--compacta">
      <?php foreach ($acessos as $a): ?>
        <li><span><strong><?= e($a['nome'] ?? '—') ?></strong> · <?= e(formatarData($a['quando'])) ?></span><code><?= e($a['ip']) ?></code></li>
      <?php endforeach; ?>
    </ul>
    <p class="dica">Não reconhece algum acesso? Troque sua senha em Minha conta: isso derruba todas as outras sessões.</p>
  </section>
</div>
<?php fim();
