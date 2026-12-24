<?php
/* =========================================================
   INSTAGRAM — postagem pela API oficial da Meta
   (Instagram Graph API, conta Profissional ligada a uma
   Página do Facebook).

   Como funciona: o painel coloca um JPEG num link público
   temporário, pede ao Instagram para criar a publicação com a
   legenda e publica. O JPEG é apagado logo em seguida.

   O token fica cifrado no banco e nunca aparece no site.
   ========================================================= */
declare(strict_types=1);

final class Instagram
{
    private const API = 'https://graph.facebook.com/';
    public const VERSAO = 'v25.0';

    public static function configurado(): bool
    {
        return self::conta() !== '' && Ajustes::lerSecreto('instagram_token') !== '' && self::enderecoSite() !== '';
    }

    public static function conta(): string
    {
        return Ajustes::ler('instagram_conta');
    }

    public static function enderecoSite(): string
    {
        return rtrim(Ajustes::ler('endereco_site'), '/');
    }

    /** Publica e devolve o link do post (ou '' se o Instagram não informar). */
    public static function publicar(string $caminhoJpeg, string $legenda): string
    {
        if (!self::configurado()) throw new InvalidArgumentException('O Instagram ainda não está conectado ao painel.');
        $site = self::enderecoSite();
        if (!preg_match('#^https://#', $site)) throw new InvalidArgumentException('O Instagram só baixa fotos de um site com https (publicado na internet). No computador local use "Compartilhar ou baixar".');
        $token = Ajustes::lerSecreto('instagram_token');
        $conta = self::conta();

        $container = self::chamar('POST', $conta . '/media', ['image_url' => $site . '/' . $caminhoJpeg, 'caption' => $legenda], $token);
        $idContainer = (string) ($container['id'] ?? '');
        if ($idContainer === '') throw new RuntimeException('O Instagram não aceitou a foto.');

        // Espera o Instagram terminar de baixar a foto (normalmente na hora)
        for ($i = 0; $i < 6; $i++) {
            $estado = self::chamar('GET', $idContainer, ['fields' => 'status_code'], $token);
            $codigo = (string) ($estado['status_code'] ?? 'FINISHED');
            if ($codigo === 'FINISHED') break;
            if ($codigo === 'ERROR' || $codigo === 'EXPIRED') throw new RuntimeException('O Instagram não conseguiu processar a foto.');
            sleep(2);
        }

        $post = self::chamar('POST', $conta . '/media_publish', ['creation_id' => $idContainer], $token);
        $idPost = (string) ($post['id'] ?? '');
        if ($idPost === '') throw new RuntimeException('O Instagram não publicou a foto.');
        try {
            $link = (string) (self::chamar('GET', $idPost, ['fields' => 'permalink'], $token)['permalink'] ?? '');
        } catch (Throwable $e) {
            $link = '';
        }
        return preg_match('#^https://(www\.)?instagram\.com/#', $link) ? $link : '';
    }

    /** Confere se o token e a conta funcionam. Devolve o @ da conta. */
    public static function testar(string $conta, string $token): string
    {
        $r = self::chamar('GET', $conta, ['fields' => 'username'], $token);
        return (string) ($r['username'] ?? '');
    }

    private static function chamar(string $metodo, string $caminho, array $params, string $token): array
    {
        if (!preg_match('#^[0-9]+(/(media|media_publish))?$#', $caminho)) throw new InvalidArgumentException('Conta do Instagram inválida.');
        $url = self::API . self::VERSAO . '/' . $caminho;
        $params['access_token'] = $token;
        $corpo = http_build_query($params);
        if ($metodo === 'GET') { $url .= '?' . $corpo; $corpo = null; }

        if (function_exists('curl_init')) {
            $c = curl_init($url);
            curl_setopt_array($c, [
                CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 40, CURLOPT_CONNECTTIMEOUT => 10,
                CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false,
            ]);
            if ($corpo !== null) { curl_setopt($c, CURLOPT_POST, true); curl_setopt($c, CURLOPT_POSTFIELDS, $corpo); }
            $resposta = curl_exec($c);
            curl_close($c);
        } else {
            $ctx = stream_context_create(['http' => ['method' => $metodo, 'timeout' => 40, 'ignore_errors' => true, 'header' => "Content-Type: application/x-www-form-urlencoded\r\n", 'content' => (string) $corpo], 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
            $resposta = @file_get_contents($url, false, $ctx);
        }
        if (!is_string($resposta) || $resposta === '') throw new RuntimeException('Sem resposta do Instagram. Confira a internet do servidor (e as extensões curl/openssl do PHP).');
        $j = json_decode($resposta, true);
        if (!is_array($j)) throw new RuntimeException('Resposta inesperada do Instagram.');
        if (isset($j['error'])) {
            $msg = (string) ($j['error']['error_user_msg'] ?? $j['error']['message'] ?? 'erro desconhecido');
            throw new RuntimeException('Instagram: ' . mb_substr($msg, 0, 200));
        }
        return $j;
    }
}
