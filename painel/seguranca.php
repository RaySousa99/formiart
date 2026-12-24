<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    if (($_POST['acao'] ?? '') === 'aprovar_arquivos') {
        // Aprovar a versão atual dos arquivos exige a senha (um invasor com a sessão roubada não consegue "esconder" a mudança)
        $chave = 'reauth:' . $u['id'];
        if (Seguranca::contarTentativas($chave, 15) >= 5) avisar('Muitas tentativas. Espere 15 minutos.', 'erro');
        elseif (!password_verify((string) ($_POST['senha_atual'] ?? ''), $u['senha_hash'])) {
            Seguranca::registrarTentativa($chave);
            avisar('Senha incorreta.', 'erro');
        } else {
            $n = Integridade::gerarManifesto();
            Registro::acao('manifesto_gerado', "$n arquivos aprovados pelo painel");
            avisar("Versão atual dos arquivos aprovada ($n arquivos).");
        }
    }
    redirecionar('seguranca.php');
}

$r = Integridade::verificar();
$eventos = Registro::recentes(150);
$nomes = [
    'login' => 'Entrou', 'logout' => 'Saiu', 'login_falhou' => 'Senha errada', 'login_bloqueado' => 'Login bloqueado',
    '2fa_falhou' => 'Código 2FA errado', '2fa_ativado' => '2FA ativado', '2fa_desativado' => '2FA desativado',
    '2fa_recuperacao' => 'Usou código de recuperação', 'senha_trocada' => 'Trocou a senha', 'bloqueio_csrf' => 'Formulário falso bloqueado',
    'bloqueio_origem' => 'Envio de outro site bloqueado', 'manifesto_gerado' => 'Arquivos aprovados', 'integridade_alerta' => 'Arquivos alterados',
    'robo_bloqueado' => 'Robô ou IA bloqueado', 'foto_enviada' => 'Enviou foto', 'foto_editada' => 'Editou dados da foto', 'foto_reeditada' => 'Editou a imagem',
    'foto_excluida' => 'Excluiu foto', 'foto_galeria' => 'Galeria', 'lugar_definido' => 'Foto em lugar do site', 'lugar_removido' => 'Tirou foto de lugar do site',
    'instagram_postado' => 'Postou no Instagram', 'instagram_manual' => 'Marcou post do Instagram', 'instagram_configurado' => 'Configurou o Instagram', 'instagram_desconectado' => 'Desconectou o Instagram',
    'pedidos_exportados' => 'Baixou planilha de pedidos', 'senha_reconfirmacao_falhou' => 'Senha errada ao confirmar ação', 'arquivos_trancados' => 'Trancou arquivos', 'arquivos_destrancados' => 'Destrancou arquivos',
];
$perigosos = ['robo_bloqueado', 'senha_reconfirmacao_falhou', 'arquivos_destrancados', 'login_falhou', 'login_bloqueado', '2fa_falhou', '2fa_desativado', 'bloqueio_csrf', 'bloqueio_origem', 'integridade_alerta', 'integridade_erro', 'reauth_falhou', 'spam_bloqueado'];

// Diagnóstico do servidor: o que está ligado e o que falta
$metodo = Seguranca::metodoCifra();
$pastaApp = realpath(FORMI_APP) ?: FORMI_APP;
$pastaSite = realpath((string) cfg('pasta_site')) ?: (string) cfg('pasta_site');
$appForaDoSite = !str_starts_with(str_replace('\\', '/', $pastaApp) . '/', rtrim(str_replace('\\', '/', $pastaSite), '/') . '/');
$desligadas = array_map('trim', explode(',', (string) ini_get('disable_functions')));
$diagnostico = [
    ['PHP ' . PHP_VERSION, PHP_VERSION_ID >= 80100, 'Use PHP 8.1 ou mais novo.'],
    ['Criptografia: ' . ['sodium' => 'sodium (a melhor)', 'openssl' => 'OpenSSL AES-256-GCM', 'hmac' => 'reserva HMAC-SHA256'][$metodo], $metodo !== 'hmac', 'Funciona, mas o ideal é ligar "extension=sodium" no php.ini.'],
    ['Fotos: extensão GD com WebP', Fotos::temGd(), 'Sem GD o painel aceita só fotos convertidas pelo editor do painel. Ligue "extension=gd" no php.ini.'],
    ['Instagram: extensão curl ou OpenSSL', function_exists('curl_init') || extension_loaded('openssl'), 'Ligue "extension=curl" no php.ini para postar no Instagram.'],
    ['HTTPS', Seguranca::https(), cfg('ambiente') === 'desenvolvimento' ? 'Normal no computador local. Na Hostinger, ative o SSL.' : 'Ative o SSL na Hostinger.'],
    ['Dados do painel fora da pasta pública', $appForaDoSite, cfg('ambiente') === 'desenvolvimento' ? 'Normal no computador local (use o servidor-local.php, que bloqueia a pasta app).' : 'Mova a pasta app para fora da public_html.'],
    ['Erros escondidos do visitante', !ini_get('display_errors') || cfg('ambiente') === 'desenvolvimento', 'Coloque ambiente => producao no config.php.'],
    ['Funções perigosas do PHP desligadas', count(array_intersect(['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen'], $desligadas)) === 6, 'Na Hostinger, desligue exec, shell_exec, system, passthru, proc_open e popen (guia PUBLICAR-HOSTINGER.md).'],
];

topo('Segurança', $u, 'seguranca');
?>
<header class="cabeca"><h1>Segurança</h1></header>

<section class="cartao">
  <h2>Servidor</h2>
  <ul class="diagnostico">
    <?php foreach ($diagnostico as [$item, $ok, $dica]): ?>
      <li class="<?= $ok ? 'ok' : 'alerta' ?>"><strong><?= e($item) ?></strong><?php if (!$ok): ?><span><?= e($dica) ?></span><?php endif; ?></li>
    <?php endforeach; ?>
  </ul>
</section>

<section class="cartao">
  <h2>Arquivos do site</h2>
  <?php if ($r['ok']): ?>
    <p class="estado estado--ok">Nenhum arquivo do site foi alterado desde <?= e(formatarData($r['gerado_em'])) ?>.</p>
  <?php else: ?>
    <p class="estado estado--erro"><?= $r['erro'] ? e($r['erro']) : 'Arquivos mudaram desde ' . e(formatarData($r['gerado_em'])) . '.' ?></p>
    <?php foreach (['alterados' => 'Alterados', 'novos' => 'Novos (atenção a arquivos .php que você não colocou)', 'removidos' => 'Removidos'] as $k => $rot): if (!$r[$k]) continue; ?>
      <h3><?= e($rot) ?></h3>
      <ul class="arquivos"><?php foreach ($r[$k] as $arq): ?><li><code><?= e($arq) ?></code></li><?php endforeach; ?></ul>
    <?php endforeach; ?>
    <p class="dica">Se foi você (ou o Ray) que publicou uma versão nova do site, aprove abaixo. Se ninguém publicou nada, <strong>não aprove</strong>: troque as senhas da Hostinger e do painel e chame o suporte.</p>
    <form method="post" class="formulario em-linha" data-confirmar="Confirma que essas mudanças foram feitas por vocês?">
      <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="aprovar_arquivos">
      <label class="campo">Sua senha<input type="password" name="senha_atual" required autocomplete="current-password"></label>
      <button class="botao botao--linha" type="submit">Aprovar versão atual</button>
    </form>
  <?php endif; ?>
</section>

<section class="cartao">
  <h2>Registro de atividades</h2>
  <div class="tabela-rolagem">
    <table class="tabela">
      <thead><tr><th scope="col">Quando</th><th scope="col">Quem</th><th scope="col">O que</th><th scope="col">Detalhe</th><th scope="col">IP</th></tr></thead>
      <tbody>
        <?php foreach ($eventos as $ev): ?>
          <tr class="<?= in_array($ev['acao'], $perigosos, true) ? 'linha--alerta' : '' ?>">
            <td><?= e(formatarData($ev['quando'])) ?></td>
            <td><?= e($ev['usuario_nome'] ?? '—') ?></td>
            <td><?= e($nomes[$ev['acao']] ?? str_replace('_', ' ', $ev['acao'])) ?></td>
            <td><?= e($ev['detalhe']) ?></td>
            <td><code><?= e($ev['ip'] === '::1' ? '127.0.0.1' : $ev['ip']) ?></code></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</section>
<?php fim();
