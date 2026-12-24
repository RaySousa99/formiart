<?php
/* =========================================================
   CONTEÚDO — textos editáveis e publicação do conteudo.json
   que o site lê. O site continua funcionando mesmo se o
   banco cair, porque lê esse arquivo estático.
   ========================================================= */
declare(strict_types=1);

final class Conteudo
{
    public const CATEGORIAS = [
        'rodape'   => 'Rodapés',
        'ripado'   => 'Ripados',
        'vinilico' => 'Piso vinílico',
        'boiserie' => 'Boiseries',
    ];

    /** Textos que o painel pode mudar: chave => [rótulo, limite, tipo, padrão] */
    public const TEXTOS = [
        'whatsapp'          => ['WhatsApp (só números, com 55 e DDD)', 15, 'telefone', '5511976756998'],
        'whatsapp_exibicao' => ['WhatsApp como aparece no site', 30, 'linha', '(11) 97675-6998'],
        'instagram'         => ['Instagram (sem @)', 30, 'usuario', 'formi_art'],
        'regiao'            => ['Região atendida', 120, 'linha', 'São Paulo e região'],
        'hero_etiqueta'     => ['Topo: frase pequena acima do título', 80, 'linha', 'Instalações especiais em São Paulo'],
        'hero_descricao'    => ['Topo: texto abaixo do título', 300, 'paragrafo', 'Rodapés, roda-teto, ripados, piso vinílico no piso, parede e teto, laminados e boiseries. Instalação feita sob medida, com acabamento que dá para ver de perto.'],
        'mensagem_padrao'   => ['Mensagem automática do WhatsApp', 200, 'paragrafo', 'Olá, Formi Art! Vi o site e queria um orçamento.'],
    ];

    public static function texto(string $chave): string
    {
        $v = Banco::valor('SELECT valor FROM textos WHERE chave = ?', [$chave]);
        return $v !== null ? (string) $v : (self::TEXTOS[$chave][3] ?? '');
    }

    /** Valida um texto pelo tipo. Devolve [valor, erro|null]. */
    public static function validarTexto(string $chave, $valor): array
    {
        [$rotulo, $max, $tipo] = self::TEXTOS[$chave];
        $v = Seguranca::texto($valor, $max);
        if ($tipo !== 'paragrafo') $v = preg_replace('/\s+/', ' ', $v) ?? '';
        if ($tipo === 'telefone') {
            $v = preg_replace('/\D/', '', $v) ?? '';
            if (!preg_match('/^55\d{10,11}$/', $v)) return [$v, "$rotulo: use 55 + DDD + número, só números."];
        }
        if ($tipo === 'usuario' && !preg_match('/^[A-Za-z0-9._]{1,30}$/', $v)) return [$v, "$rotulo: use só letras, números, ponto e _."];
        if ($v === '') return [$v, "$rotulo não pode ficar vazio."];
        return [$v, null];
    }

    public static function salvarTexto(string $chave, string $valor): void
    {
        $existe = Banco::valor('SELECT COUNT(*) FROM textos WHERE chave = ?', [$chave]);
        if ($existe) Banco::q('UPDATE textos SET valor = ?, atualizado_em = ? WHERE chave = ?', [$valor, Banco::agora(), $chave]);
        else Banco::q('INSERT INTO textos (chave, valor, atualizado_em) VALUES (?, ?, ?)', [$chave, $valor, Banco::agora()]);
    }

    /** Gera o conteudo.json de forma atômica (escreve num temporário e troca). */
    public static function publicar(): void
    {
        $textos = [];
        foreach (array_keys(self::TEXTOS) as $k) $textos[$k] = self::texto($k);

        $obras = array_map(fn($o) => [
            'titulo'    => $o['titulo'],
            'categoria' => $o['categoria'],
            'rotulo'    => $o['rotulo'],
            'foto'      => Imagens::caminhoValido($o['foto']) ? $o['foto'] : '',
            'alta'      => (bool) $o['alta'],
        ], Banco::todos('SELECT * FROM obras WHERE ativo = 1 ORDER BY ordem, id'));

        $perguntas = array_map(fn($p) => ['pergunta' => $p['pergunta'], 'resposta' => $p['resposta']],
            Banco::todos('SELECT * FROM perguntas WHERE ativo = 1 ORDER BY ordem, id'));

        $c = Banco::um('SELECT * FROM comparacoes WHERE ativo = 1 ORDER BY id DESC LIMIT 1');
        $comparacao = $c && Imagens::caminhoValido($c['foto_antes']) && Imagens::caminhoValido($c['foto_depois'])
            ? ['titulo' => $c['titulo'], 'antes' => $c['foto_antes'], 'depois' => $c['foto_depois']]
            : null;

        $json = json_encode([
            'versao'     => 1,
            'gerado_em'  => date('c'),
            'textos'     => $textos,
            'obras'      => $obras,
            'perguntas'  => $perguntas,
            'comparacao' => $comparacao,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);

        $destino = rtrim((string) cfg('pasta_site'), '/') . '/conteudo.json';
        // Pasta do site trancada (bin/trancar-arquivos.php): grava direto no conteudo.json, único arquivo liberado
        if (!is_writable(dirname($destino))) {
            if (file_put_contents($destino, $json, LOCK_EX) === false) throw new RuntimeException('Não foi possível publicar o conteúdo.');
            return;
        }
        $tmp = $destino . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (file_put_contents($tmp, $json, LOCK_EX) === false || !rename($tmp, $destino)) {
            @unlink($tmp);
            throw new RuntimeException('Não foi possível publicar o conteúdo no site.');
        }
        @chmod($destino, 0644);
    }
}
