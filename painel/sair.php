<?php
declare(strict_types=1);
require __DIR__ . '/_inicio.php';

// Já saiu (ex.: clicou duas vezes em Sair, ou voltou pelo navegador): só leva para o login
if (!Autenticacao::usuario()) redirecionar('login.php');

// Sair só por POST, deste site e com o token do formulário: um link malicioso não consegue
// derrubar sua sessão. A prova de "pessoa" não é pedida aqui: sair não dá acesso a nada.
$motivo = Seguranca::conferirPost(false);
if ($motivo === 'origem' || $motivo === 'metodo') { http_response_code($motivo === 'metodo' ? 405 : 403); exit('Não permitido.'); }
if ($motivo === 'csrf') {
    // Página antiga (voltou pelo navegador): abre o painel atualizado em vez de uma tela de erro
    avisar('A página estava desatualizada. Clique em Sair de novo.', 'info');
    redirecionar('index.php');
}
Registro::acao('logout', 'Saiu do painel');
Autenticacao::encerrar();
redirecionar('login.php');
