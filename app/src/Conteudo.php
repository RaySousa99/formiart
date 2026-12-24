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

    /** Lugares da página que podem receber uma foto: chave => [nome, onde fica, formato ideal] */
    public const LUGARES = [
        'topo'             => ['Topo do site', 'A foto grande ao lado do título, a primeira coisa que o cliente vê.', 'Em pé (4:5)'],
        'servico_rodape'   => ['Serviço: Rodapés', 'Fundo do bloco grande de Rodapés.', 'Quadrada'],
        'servico_rodateto' => ['Serviço: Roda-teto', 'Fundo do bloco de Roda-teto.', 'Quadrada'],
        'servico_ripado'   => ['Serviço: Ripados', 'Fundo do bloco de Ripados.', 'Quadrada'],
        'servico_vinilico' => ['Serviço: Piso vinílico', 'Fundo do bloco de Piso vinílico.', 'Deitada (2:1)'],
        'servico_laminado' => ['Serviço: Laminados', 'Fundo do bloco de Laminados.', 'Deitada (2:1)'],
        'servico_boiserie' => ['Serviço: Boiseries', 'Fundo do bloco de Boiseries.', 'Deitada (2:1)'],
    ];

    /** Fotos que já vêm no site (assets/img). O painel pode importar para gerenciar. [arquivo, título, categoria, etiqueta, destaque] */
    public const FOTOS_SITE = [
        ['obra-boiserie-home-office.webp', 'Boiserie no home office', 'boiserie', 'Boiserie', 1],
        ['obra-vinilico-espinha-sala.webp', 'Piso vinílico espinha de peixe', 'vinilico', 'Piso vinílico', 0],
        ['obra-rodape-pilar-curvo.webp', 'Rodapé acompanhando pilar curvo', 'rodape', 'Rodapé', 0],
        ['obra-rodape-curvo.webp', 'Rodapé em parede curva', 'rodape', 'Rodapé', 0],
        ['obra-ripado-santa-luzia.webp', 'Ripado com prateleiras no estande Santa Luzia', 'ripado', 'Ripado', 1],
        ['obra-vinilico-espinha-claro.webp', 'Espinha de peixe em tom claro', 'vinilico', 'Piso vinílico', 0],
        ['obra-boiserie-parede-inteira.webp', 'Boiserie em parede inteira', 'boiserie', 'Boiserie', 1],
        ['obra-rodape-canto-arredondado.webp', 'Rodapé com canto arredondado', 'rodape', 'Rodapé', 0],
        ['obra-vinilico-instalacao.webp', 'Instalação de vinílico espinha de peixe', 'vinilico', 'Em andamento', 1],
        ['obra-rodape-alto.webp', 'Rodapé alto com acabamento perfeito', 'rodape', 'Rodapé', 0],
        ['obra-boiserie-ornamentos.webp', 'Boiserie com ornamentos e roda-teto', 'boiserie', 'Boiserie', 1],
        ['obra-estande-santa-luzia.webp', 'Estande Santa Luzia em feira', 'ripado', 'Estande', 0],
        ['obra-rodape-papel-de-parede.webp', 'Rodapé com papel de parede', 'rodape', 'Rodapé', 1],
        ['obra-vinilico-corredor.webp', 'Corredor em espinha de peixe', 'vinilico', 'Piso vinílico', 1],
        ['obra-boiserie-sala-reuniao.webp', 'Boiserie em sala comercial', 'boiserie', 'Boiserie', 0],
        ['obra-rodape-escada-madeira.webp', 'Rodapé na escada com degraus de madeira', 'rodape', 'Rodapé', 0],
        ['obra-ripado-hall-santa-luzia.webp', 'Ripado e espelho no estande Santa Luzia', 'ripado', 'Ripado', 1],
        ['obra-boiserie-quarto.webp', 'Boiserie com iluminação no quarto', 'boiserie', 'Boiserie', 0],
        ['obra-estande-santa-luzia-2.webp', 'Ambiente do estande Santa Luzia', 'ripado', 'Estande', 0],
        ['obra-boiserie-hall.webp', 'Boiserie no hall', 'boiserie', 'Boiserie', 1],
        ['obra-rodape-escada.webp', 'Rodapé recortado na escada', 'rodape', 'Rodapé', 0],
        ['obra-vinilico-5.webp', 'Espinha de peixe no quarto', 'vinilico', 'Piso vinílico', 0],
    ];


    /** Perguntas que o site mostra antes de o painel ter as suas (iguais a js/dados.js). */
    public const PERGUNTAS_SITE = [
        ['Vocês fornecem o material ou só a instalação?', '[RESPOSTA DA FORMI ART]'],
        ['Trabalham com quais marcas de rodapé?', 'Trabalhamos com rodapés da Santa Luzia e de outras marcas. [CONFIRMAR OUTRAS MARCAS]'],
        ['Dá para colocar piso vinílico na parede e no teto?', 'Sim, a Formi Art instala piso vinílico no piso, na parede e no teto. [DETALHES DA FORMI ART]'],
        ['A visita para medir é cobrada?', '[RESPOSTA DA FORMI ART]'],
        ['Quanto tempo leva uma instalação?', '[RESPOSTA DA FORMI ART — ex.: tempo médio de um quarto]'],
        ['Quais regiões vocês atendem?', 'São Paulo e [REGIÕES ATENDIDAS].'],
        ['Quais as formas de pagamento?', '[RESPOSTA DA FORMI ART]'],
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

        Fotos::sincronizar();
        $obras = array_map(fn($f) => [
            'titulo'    => $f['titulo'],
            'categoria' => isset(self::CATEGORIAS[$f['categoria']]) ? $f['categoria'] : 'rodape',
            'rotulo'    => $f['rotulo'] ?: (self::CATEGORIAS[$f['categoria']] ?? ''),
            'foto'      => Fotos::caminhoPublico($f['arquivo']),
            'alta'      => (bool) $f['destaque'],
        ], Banco::todos('SELECT * FROM fotos WHERE na_galeria = 1 ORDER BY ordem, id DESC LIMIT 60'));

        $perguntas = array_map(fn($p) => ['pergunta' => $p['pergunta'], 'resposta' => $p['resposta']],
            Banco::todos('SELECT * FROM perguntas WHERE ativo = 1 ORDER BY ordem, id'));

        $lugares = [];
        foreach (Banco::todos('SELECT l.chave, f.arquivo, f.titulo FROM lugares l JOIN fotos f ON f.id = l.foto_id') as $l) {
            if (isset(self::LUGARES[$l['chave']])) $lugares[$l['chave']] = ['foto' => Fotos::caminhoPublico($l['arquivo']), 'titulo' => $l['titulo']];
        }
        $comparacoes = array_map(fn($p) => ['titulo' => $p['titulo'], 'antes' => Fotos::caminhoPublico($p['a']), 'depois' => Fotos::caminhoPublico($p['d'])],
            Banco::todos('SELECT p.titulo, fa.arquivo AS a, fd.arquivo AS d FROM pares p JOIN fotos fa ON fa.id = p.antes_id JOIN fotos fd ON fd.id = p.depois_id WHERE p.ativo = 1 ORDER BY p.ordem, p.id LIMIT 12'));
        $comparacao = $comparacoes[0] ?? null;

        $json = json_encode([
            'versao'     => 1,
            'gerado_em'  => date('c'),
            'textos'     => $textos,
            'obras'      => $obras,
            'perguntas'  => $perguntas,
            'comparacao' => $comparacao,
            'comparacoes' => $comparacoes,
            'lugares'    => $lugares,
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
