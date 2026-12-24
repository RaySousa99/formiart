<?php
/* =========================================================
   CONFIGURAÇÃO DO PAINEL — copie para config.php e preencha.
   O config.php NUNCA vai para o GitHub (está no .gitignore).
   Gere a chave e o token em painel/instalar.php (ele mostra
   valores aleatórios novos quando o config.php ainda não existe).
   ========================================================= */
return [
    // 'producao' esconde erros da tela; 'desenvolvimento' mostra
    'ambiente' => 'producao',

    // Banco de dados (Hostinger: hPanel > Bancos de dados MySQL)
    'banco' => [
        'driver'  => 'mysql',          // 'mysql' na Hostinger; 'sqlite' só para testes
        'host'    => 'localhost',
        'nome'    => 'u000000000_formiart',
        'usuario' => 'u000000000_formiart',
        'senha'   => 'TROQUE-PELA-SENHA-DO-BANCO',
        'sqlite'  => __DIR__ . '/dados/dev.sqlite',
    ],

    // Chave secreta de 32 bytes em base64 (criptografa o segredo do 2FA). Nunca troque depois de instalado.
    'chave_app' => 'COLE-AQUI-A-CHAVE-GERADA',

    // Token usado só uma vez, na instalação. Depois de instalado, pode apagar o valor.
    'token_instalacao' => 'COLE-AQUI-O-TOKEN-GERADO',

    // Pasta pública do site (onde ficam index.html, uploads/ e conteudo.json)
    'pasta_site' => dirname(__DIR__) . '/public_html',

    // Exige HTTPS no painel (deixe true em produção)
    'https_obrigatorio' => true,

    // Minutos sem uso até sair sozinho, e duração máxima da sessão (horas)
    'sessao_minutos_parado' => 30,
    'sessao_horas_max'      => 8,

    // Barra robôs de IA, programas de automação e navegadores controlados por programa
    'bloquear_automacao' => true,

    // E-mail que recebe alertas de segurança (opcional; deixe '' para não enviar)
    'email_alertas' => '',
];
