<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';

// Sair só por POST com token: um link malicioso não consegue derrubar sua sessão
Seguranca::exigirPostSeguro();
Registro::acao('logout', 'Saiu do painel');
Autenticacao::encerrar();
header('Location: login.php', true, 303);
exit;
