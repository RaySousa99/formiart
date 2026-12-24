<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';
require __DIR__ . '/_layout.php';
$u = Autenticacao::exigirLogin();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    Seguranca::exigirPostSeguro();
    $acao = (string) ($_POST['acao'] ?? '');
    $volta = 'seguranca.php';
    try {
        // Toda ação daqui é crítica: pede a senha de novo (menos encerrar uma sessão específica)
        $precisaSenha = in_array($acao, ['aprovar_arquivos', 'emergencia', 'backup', 'email_teste', 'encerrar_minhas'], true);
        if ($precisaSenha && !Autenticacao::confirmarSenha($u, (string) ($_POST['senha_atual'] ?? ''))) {
            throw new InvalidArgumentException('Senha incorreta. Nada foi feito.');
        }
        switch ($acao) {
            case 'aprovar_arquivos':
                $n = Integridade::gerarManifesto();
                Registro::acao('manifesto_gerado', "$n arquivos aprovados pelo painel");
                avisar("Versão atual dos arquivos aprovada ($n arquivos).");
                break;
            case 'encerrar_sessao':
                $sid = (int) ($_POST['sessao'] ?? 0);
                $alvo = Banco::um('SELECT s.*, u.usuario FROM sessoes s JOIN usuarios u ON u.id = s.usuario_id WHERE s.id = ?', [$sid]);
                if (!$alvo) throw new InvalidArgumentException('Sessão não encontrada.');
                if ($sid === (int) ($_SESSION['sessao_id'] ?? 0)) throw new InvalidArgumentException('Para encerrar a sessão atual, use "Sair".');
                if (Autenticacao::encerrarSessao($sid, 'encerrada_por_admin')) {
                    Registro::acao('sessao_encerrada', 'Sessão S' . $sid . ' de ' . $alvo['usuario'] . ' (' . $alvo['dispositivo'] . ')');
                    if ((int) $alvo['usuario_id'] !== (int) $u['id']) Registro::alertar('Sessão encerrada por outro administrador', "{$u['nome']} encerrou uma sessão da conta \"{$alvo['usuario']}\" ({$alvo['dispositivo']}).");
                    avisar('Sessão encerrada. Esse dispositivo precisa entrar de novo.');
                }
                break;
            case 'encerrar_minhas':
                Autenticacao::invalidarOutrasSessoes((int) $u['id']);
                Registro::acao('sessoes_encerradas', 'Encerrou as outras sessões da própria conta');
                avisar('Suas outras sessões foram encerradas. Esta continua aberta.');
                break;
            case 'emergencia':
                if (trim((string) ($_POST['confirmacao'] ?? '')) !== 'ENCERRAR') throw new InvalidArgumentException('Digite ENCERRAR para confirmar.');
                Registro::acao('sessoes_emergencia', 'Encerrou TODAS as sessões dos dois administradores');
                $n = Autenticacao::encerrarTodasAsSessoes();
                Registro::alertar('EMERGÊNCIA: todas as sessões encerradas', "{$u['nome']} encerrou todas as sessões do painel ($n). Os dois administradores precisam entrar de novo.");
                Autenticacao::encerrar('emergencia');
                session_start();
                $_SESSION['aviso'] = 'Todas as sessões foram encerradas, inclusive esta. Entre de novo e troque a senha se suspeitar de invasão.';
                redirecionar('login.php');
            case 'backup':
                $comFotos = !empty($_POST['com_fotos']);
                $conteudo = Backup::gerar($comFotos);
                Registro::acao('backup_baixado', ($comFotos ? 'com fotos' : 'só banco') . ', ' . round(strlen($conteudo) / 1024) . ' KB');
                header('Content-Type: application/octet-stream');
                header('Content-Disposition: attachment; filename="formiart-backup-' . date('Y-m-d-His') . '.formi"');
                header('Content-Length: ' . strlen($conteudo));
                echo $conteudo;
                exit;
            case 'email_teste':
                if ((string) cfg('email_alertas', '') === '') throw new InvalidArgumentException('Nenhum e-mail de alertas no config.php (email_alertas).');
                $ok = Registro::alertar('Teste de alerta', 'Este é um teste pedido por ' . $u['nome'] . ' no painel. Se chegou, os alertas de segurança estão funcionando.');
                Registro::acao('email_teste', $ok ? 'aceito pelo servidor' : 'recusado pelo servidor', null, $ok ? 'ok' : 'falha');
                avisar($ok ? 'O servidor aceitou o envio. Confira a caixa de entrada (e o spam) de ' . cfg('email_alertas') . '.' : 'O servidor recusou o envio. Os alertas por e-mail NÃO estão funcionando neste servidor.', $ok ? 'ok' : 'erro');
                break;
        }
    } catch (InvalidArgumentException $e) {
        avisar($e->getMessage(), 'erro');
    }
    redirecionar($volta);
}

$r = Integridade::verificar();
$filtro = [
    'usuario' => (int) ($_GET['quem'] ?? 0),
    'tipo'    => in_array($_GET['tipo'] ?? '', ['seguranca', 'negado'], true) ? $_GET['tipo'] : '',
    'busca'   => Seguranca::texto($_GET['busca'] ?? '', 60),
];
const POR_PAGINA_REGISTRO = 25;
$totalEventos = Registro::contar($filtro);
[$paginaReg, $paginasReg, $inicioReg] = paginaAtual($totalEventos, POR_PAGINA_REGISTRO);
$eventos = Registro::recentes(POR_PAGINA_REGISTRO, $filtro, $inicioReg);
$cadeia = Registro::verificar();
$contas = Banco::todos('SELECT id, nome, usuario, totp_ativo, ultimo_login_em, ultimo_login_ip, codigos_recuperacao FROM usuarios ORDER BY id');
$sessoes = Autenticacao::sessoesAbertas();
$dispositivos = Banco::todos('SELECT d.*, u.nome AS usuario_nome FROM dispositivos d JOIN usuarios u ON u.id = d.usuario_id ORDER BY d.ultimo_uso DESC LIMIT 20');
$backups = array_map(fn($f) => ['nome' => basename($f), 'tam' => filesize($f), 'quando' => filemtime($f)], array_slice(array_reverse(glob(Backup::pasta() . '/backup-*.formi') ?: []), 0, 5));
$emailAlertas = (string) cfg('email_alertas', '');
$nomes = [
    'login' => 'Entrou', 'logout' => 'Saiu', 'login_falhou' => 'Senha errada', 'login_bloqueado' => 'Login bloqueado',
    '2fa_falhou' => 'Código 2FA errado', '2fa_ativado' => '2FA ativado', '2fa_desativado' => '2FA desativado',
    '2fa_recuperacao' => 'Usou código de recuperação', 'senha_trocada' => 'Trocou a senha', 'conta_dados' => 'Alterou os dados da conta', 'bloqueio_csrf' => 'Formulário falso bloqueado',
    'bloqueio_origem' => 'Envio de outro site bloqueado', 'manifesto_gerado' => 'Arquivos aprovados', 'integridade_alerta' => 'Arquivos alterados',
    'robo_bloqueado' => 'Robô ou IA bloqueado', 'foto_enviada' => 'Enviou foto', 'foto_editada' => 'Editou dados da foto', 'foto_reeditada' => 'Editou a imagem',
    'foto_excluida' => 'Excluiu foto', 'foto_galeria' => 'Galeria', 'lugar_definido' => 'Foto em lugar do site', 'lugar_removido' => 'Tirou foto de lugar do site',
    'instagram_postado' => 'Postou no Instagram', 'instagram_manual' => 'Marcou post do Instagram', 'instagram_configurado' => 'Configurou o Instagram', 'instagram_desconectado' => 'Desconectou o Instagram',
    'pedidos_exportados' => 'Baixou planilha de pedidos', 'novo_dispositivo' => 'Entrou por dispositivo novo', 'sessao_encerrada' => 'Encerrou uma sessão',
    'sessoes_encerradas' => 'Encerrou as próprias sessões', 'sessoes_emergencia' => 'EMERGÊNCIA: encerrou todas as sessões', 'bloqueio_progressivo' => 'Bloqueio por tentativas',
    'backup_baixado' => 'Baixou backup', 'backup_gerado' => 'Backup automático', 'backup_restaurado' => 'Restaurou backup', 'email_teste' => 'Testou alerta por e-mail',
    '2fa_desativar_negado' => 'Tentou desligar 2FA sem o código', '2fa_redefinido_cli' => '2FA redefinido pelo terminal', '2fa_novos_codigos' => 'Gerou novos códigos de recuperação',
    'reauth_falhou' => 'Senha atual errada', 'senha_redefinida_cli' => 'Senha redefinida pelo terminal', 'admin_criado' => 'Conta criada na instalação', 'instalacao' => 'Painel instalado', 'senha_reconfirmacao_falhou' => 'Senha errada ao confirmar ação', 'arquivos_trancados' => 'Trancou arquivos', 'arquivos_destrancados' => 'Destrancou arquivos',
];
$perigosos = ['sessoes_emergencia', '2fa_desativar_negado', 'bloqueio_progressivo', '2fa_redefinido_cli', 'robo_bloqueado', 'senha_reconfirmacao_falhou', 'arquivos_destrancados', 'login_falhou', 'login_bloqueado', '2fa_falhou', '2fa_desativado', 'bloqueio_csrf', 'bloqueio_origem', 'integridade_alerta', 'integridade_erro', 'reauth_falhou', 'spam_bloqueado'];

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

<div class="colunas">
  <section class="cartao">
    <h2>Contas de administrador</h2>
    <p class="dica">O painel tem só estas duas contas, criadas na instalação. Nenhuma tela cria, exclui ou desativa administradores.</p>
    <ul class="contas-lista">
      <?php foreach ($contas as $c): $rest = count(json_decode((string) $c['codigos_recuperacao'], true) ?: []); ?>
        <li>
          <strong><?= e($c['nome']) ?></strong> <code><?= e($c['usuario']) ?></code><?= (int) $c['id'] === (int) $u['id'] ? ' <small>(você)</small>' : '' ?>
          <span class="<?= (int) $c['totp_ativo'] ? 'ok' : 'alerta' ?>"><?= (int) $c['totp_ativo'] ? '2FA ativo · ' . $rest . ' códigos de recuperação' : '2FA desligado' ?></span>
          <small>Último login: <?= e(formatarData($c['ultimo_login_em'])) ?><?= $c['ultimo_login_ip'] ? ' · ' . e($c['ultimo_login_ip'] === '::1' ? '127.0.0.1' : $c['ultimo_login_ip']) : '' ?></small>
        </li>
      <?php endforeach; ?>
    </ul>
  </section>

  <section class="cartao">
    <h2>Alertas por e-mail</h2>
    <?php if ($emailAlertas === ''): ?>
      <p class="estado estado--alerta">Desligados. Para receber avisos de bloqueio, dispositivo novo, troca de senha e 2FA desligado, coloque seu e-mail em <code>email_alertas</code> no config.php.</p>
    <?php else: ?>
      <p class="estado estado--ok">Enviados para <?= e($emailAlertas) ?> pela função de e-mail do servidor.</p>
      <form method="post" class="em-linha">
        <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="email_teste">
        <label class="campo">Sua senha<input type="password" name="senha_atual" required autocomplete="current-password"></label>
        <button class="botao botao--linha" type="submit">Enviar e-mail de teste</button>
      </form>
    <?php endif; ?>
  </section>
</div>

<section class="cartao">
  <div class="cartao__topo"><h2>Sessões abertas agora</h2><span class="dica"><?= count($sessoes) ?></span></div>
  <div class="tabela-rolagem">
    <table class="tabela">
      <thead><tr><th scope="col">Quem</th><th scope="col">Dispositivo</th><th scope="col">IP</th><th scope="col">Entrou</th><th scope="col">Último uso</th><th scope="col"><span class="sr">Ação</span></th></tr></thead>
      <tbody>
        <?php foreach ($sessoes as $s): $atual = (int) $s['id'] === (int) ($_SESSION['sessao_id'] ?? 0); ?>
          <tr>
            <td><?= e($s['usuario_nome']) ?> <code>S<?= (int) $s['id'] ?></code></td>
            <td><?= e($s['dispositivo']) ?></td>
            <td><code><?= e($s['ip']) ?></code></td>
            <td><?= e(formatarData($s['criada_em'])) ?></td>
            <td><?= e(formatarData($s['ultimo_uso'])) ?></td>
            <td><?php if ($atual): ?><span class="etiqueta">Esta sessão</span><?php else: ?>
              <form method="post" data-confirmar="Encerrar esta sessão? O dispositivo vai precisar entrar de novo."><?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="encerrar_sessao"><input type="hidden" name="sessao" value="<?= (int) $s['id'] ?>"><button class="botao botao--mini botao--perigo" type="submit">Encerrar</button></form>
            <?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <details class="mais-opcoes">
    <summary>Dispositivos já usados (<?= count($dispositivos) ?>)</summary>
    <ul class="lista lista--compacta">
      <?php foreach ($dispositivos as $d): ?><li><span><strong><?= e($d['usuario_nome']) ?></strong> · <?= e($d['descricao']) ?></span><small>primeira vez <?= e(formatarData($d['criado_em'])) ?> · último <?= e(formatarData($d['ultimo_uso'])) ?></small></li><?php endforeach; ?>
    </ul>
  </details>
  <div class="colunas colunas--acoes">
    <form method="post" class="formulario">
      <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="encerrar_minhas">
      <h3>Encerrar minhas outras sessões</h3>
      <label class="campo">Sua senha<input type="password" name="senha_atual" required autocomplete="current-password"></label>
      <button class="botao botao--linha" type="submit">Encerrar as outras</button>
    </form>
    <form method="post" class="formulario emergencia" data-confirmar="Isso derruba os DOIS administradores, inclusive você. Continuar?">
      <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="emergencia">
      <h3>Emergência: suspeita de invasão</h3>
      <p class="dica">Encerra <strong>todas</strong> as sessões das duas contas, inclusive a sua. Depois, troquem as senhas.</p>
      <label class="campo">Sua senha<input type="password" name="senha_atual" required autocomplete="current-password"></label>
      <label class="campo">Digite ENCERRAR<input name="confirmacao" required pattern="ENCERRAR" autocomplete="off"></label>
      <button class="botao botao--perigo" type="submit">Encerrar todas as sessões</button>
    </form>
  </div>
</section>

<section class="cartao">
  <h2>Backup</h2>
  <p class="dica">O backup é cifrado com a chave do painel (<code>chave_app</code> no config.php): sem ela ninguém abre o arquivo, nem você. Guarde uma cópia do config.php fora do servidor. A restauração é feita só pelo terminal (<code>php app/bin/restaurar.php arquivo.formi</code>).</p>
  <?php if ($backups): ?>
    <p class="dica">Backups automáticos no servidor: <?php foreach ($backups as $i => $b): ?><?= $i ? ', ' : '' ?><code><?= e(date('d/m H:i', $b['quando'])) ?></code><?php endforeach; ?>.</p>
  <?php else: ?>
    <p class="estado estado--alerta">Nenhum backup automático ainda. Configure a tarefa Cron diária (guia PUBLICAR-HOSTINGER.md).</p>
  <?php endif; ?>
  <form method="post" class="em-linha" data-baixar>
    <?= Seguranca::campoCsrf() ?><input type="hidden" name="acao" value="backup">
    <label class="marcar"><input type="checkbox" name="com_fotos" value="1" checked> Incluir fotos</label>
    <label class="campo">Sua senha<input type="password" name="senha_atual" required autocomplete="current-password"></label>
    <button class="botao botao--linha" type="submit">Baixar backup cifrado</button>
  </form>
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

<section class="cartao" id="registro">
  <div class="cartao__topo"><h2>Registro de atividades</h2></div>
  <?php if ($cadeia['ok']): ?>
    <p class="estado estado--ok">Registro íntegro: <?= (int) $cadeia['total'] ?> linhas assinadas, nenhuma alterada ou apagada.</p>
  <?php else: ?>
    <p class="estado estado--erro">O registro foi adulterado direto no banco: <?= e($cadeia['problema']) ?> Alguém com acesso ao banco mexeu nele. Troque a senha do banco na Hostinger.</p>
  <?php endif; ?>
  <form method="get" class="filtros-registro" action="seguranca.php#registro">
    <label class="campo">Quem<select name="quem"><option value="0">Todos</option><?php foreach ($contas as $c): ?><option value="<?= (int) $c['id'] ?>"<?= $filtro['usuario'] === (int) $c['id'] ? ' selected' : '' ?>><?= e($c['nome']) ?></option><?php endforeach; ?></select></label>
    <label class="campo">Tipo<select name="tipo"><option value="">Tudo</option><option value="seguranca"<?= $filtro['tipo'] === 'seguranca' ? ' selected' : '' ?>>Só segurança</option><option value="negado"<?= $filtro['tipo'] === 'negado' ? ' selected' : '' ?>>Só negados e bloqueados</option></select></label>
    <label class="campo">Buscar<input name="busca" value="<?= e($filtro['busca']) ?>" maxlength="60" placeholder="ação, detalhe ou IP"></label>
    <button class="botao botao--linha" type="submit">Filtrar</button>
  </form>
  <div class="tabela-rolagem">
    <table class="tabela">
      <thead><tr><th scope="col">Quando</th><th scope="col">Quem</th><th scope="col">O que</th><th scope="col">Detalhe</th><th scope="col">IP</th><th scope="col">Sessão</th><th scope="col">Resultado</th></tr></thead>
      <tbody>
        <?php foreach ($eventos as $ev): ?>
          <tr class="<?= in_array($ev['acao'], $perigosos, true) ? 'linha--alerta' : '' ?>">
            <td><?= e(formatarData($ev['quando'])) ?></td>
            <td><?= e($ev['usuario_nome'] ?? '—') ?></td>
            <td><?= e($nomes[$ev['acao']] ?? str_replace('_', ' ', $ev['acao'])) ?></td>
            <td><?= e($ev['detalhe']) ?></td>
            <td><code><?= e($ev['ip'] === '::1' ? '127.0.0.1' : $ev['ip']) ?></code></td>
            <td><?= $ev['sessao'] ? '<code>' . e($ev['sessao']) . '</code>' : '—' ?></td>
            <td><span class="resultado resultado--<?= e($ev['resultado']) ?>"><?= e(['ok' => 'ok', 'negado' => 'negado', 'falha' => 'falhou'][$ev['resultado']] ?? $ev['resultado']) ?></span></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php if (!$eventos): ?><p class="vazio">Nada encontrado com esses filtros.</p><?php endif; ?>
  <?= navPaginas($paginaReg, $paginasReg, $totalEventos, POR_PAGINA_REGISTRO, 'seguranca.php', ['quem' => $filtro['usuario'], 'tipo' => $filtro['tipo'], 'busca' => $filtro['busca']], 'registro') ?>
</section>
<?php fim();
