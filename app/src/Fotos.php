<?php
/* =========================================================
   FOTOS — biblioteca de fotos do painel.

   Privacidade: a foto original fica numa pasta PRIVADA
   (app/dados/fotos, fora do site). Só existe uma cópia pública
   em uploads/obras/ enquanto a foto estiver em uso no site
   (galeria ou algum lugar da página). Tirou do site, a cópia
   pública some na hora. O painel mostra as fotos por foto.php,
   que exige login.

   Segurança do envio:
   - confere o tipo real do arquivo (pelos bytes, não pelo nome)
   - limita tamanho e dimensões
   - com a extensão GD, recria a imagem do zero (remove código
     escondido e GPS) e salva em WebP leve
   - nome sempre aleatório (32 caracteres)
   ========================================================= */
declare(strict_types=1);

final class Fotos
{
    private const MAX_BYTES = 12 * 1024 * 1024;
    private const MAX_LADO_ORIGINAL = 12000;
    public const LADO_FINAL = 2000;
    public const QUALIDADE = 82;
    private const PADRAO = '/^[a-f0-9]{32}$/';

    public static function pastaPrivada(): string
    {
        $p = FORMI_APP . '/dados/fotos';
        if (!is_dir($p)) @mkdir($p, 0700, true);
        return $p;
    }

    public static function pastaPublica(): string
    {
        $p = rtrim((string) cfg('pasta_site'), '/') . '/uploads/obras';
        if (!is_dir($p)) @mkdir($p, 0755, true);
        return $p;
    }

    public static function arquivoPrivado(string $hex): string
    {
        if (!preg_match(self::PADRAO, $hex)) throw new InvalidArgumentException('Foto inválida.');
        return self::pastaPrivada() . '/' . $hex . '.webp';
    }

    public static function caminhoPublico(string $hex): string
    {
        return 'uploads/obras/' . $hex . '.webp';
    }

    public static function caminhoValido(string $caminho): bool
    {
        return (bool) preg_match('#^uploads/obras/[a-f0-9]{32}\.webp$#', $caminho);
    }

    /** Endereço da foto dentro do painel (protegido por login). */
    public static function urlPainel(array $foto): string
    {
        return 'foto.php?f=' . $foto['arquivo'] . '&v=' . substr(md5((string) $foto['atualizado_em']), 0, 6);
    }

    /** Tipo real do arquivo pelos primeiros bytes (não depende da extensão fileinfo). */
    private static function tipoReal(string $arquivo): ?string
    {
        $b = (string) @file_get_contents($arquivo, false, null, 0, 16);
        if (str_starts_with($b, "\xFF\xD8\xFF")) return 'image/jpeg';
        if (str_starts_with($b, "\x89PNG\r\n\x1A\n")) return 'image/png';
        if (str_starts_with($b, 'RIFF') && substr($b, 8, 4) === 'WEBP') return 'image/webp';
        return null;
    }

    public static function temGd(): bool
    {
        return function_exists('imagecreatetruecolor') && function_exists('imagewebp') && function_exists('imagecreatefromwebp');
    }

    /**
     * Recebe $_FILES[$campo] e guarda na pasta privada.
     * Devolve ['arquivo' => hex, 'largura', 'altura', 'bytes'].
     */
    public static function receber(string $campo): array
    {
        $f = $_FILES[$campo] ?? null;
        if (!$f || !is_array($f) || is_array($f['error'] ?? null)) throw new InvalidArgumentException('Escolha uma foto.');
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new InvalidArgumentException('A foto passou do tamanho máximo (12 MB).');
        if ($f['error'] === UPLOAD_ERR_NO_FILE) throw new InvalidArgumentException('Escolha uma foto.');
        if ($f['error'] !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Não foi possível receber a foto. Tente de novo.');
        if (!is_uploaded_file($f['tmp_name'])) throw new InvalidArgumentException('Envio inválido.');
        if ($f['size'] > self::MAX_BYTES) throw new InvalidArgumentException('A foto passou do tamanho máximo (12 MB).');

        $tipo = self::tipoReal($f['tmp_name']);
        if (!$tipo) throw new InvalidArgumentException('Use fotos JPG, PNG ou WebP.');
        $info = @getimagesize($f['tmp_name']);
        if (!$info || ($info['mime'] ?? '') !== $tipo) throw new InvalidArgumentException('A foto está corrompida ou não é uma imagem de verdade.');
        if ($info[0] < 200 || $info[1] < 200) throw new InvalidArgumentException('A foto é pequena demais (mínimo 200 × 200).');
        if ($info[0] > self::MAX_LADO_ORIGINAL || $info[1] > self::MAX_LADO_ORIGINAL) throw new InvalidArgumentException('A foto é grande demais em pixels.');

        $hex = bin2hex(random_bytes(16));
        $destino = self::arquivoPrivado($hex);

        if (self::temGd()) {
            self::recriarComGd($f['tmp_name'], $tipo, $destino);
        } else {
            // Sem GD: só aceita WebP (o editor do painel já converte no navegador)
            if ($tipo !== 'image/webp') throw new InvalidArgumentException('Este servidor não tem a extensão GD. Envie pelo editor do painel (ele converte para WebP) ou ative "extension=gd" no php.ini.');
            if (!self::webpSeguro($f['tmp_name'])) throw new InvalidArgumentException('O arquivo WebP tem partes desconhecidas e foi recusado.');
            if ($info[0] > self::LADO_FINAL + 200 || $info[1] > self::LADO_FINAL + 200) throw new InvalidArgumentException('Sem a extensão GD, a foto precisa vir já reduzida pelo editor do painel.');
            if (!move_uploaded_file($f['tmp_name'], $destino)) throw new RuntimeException('Não foi possível salvar a foto.');
        }
        @chmod($destino, 0600);
        $final = @getimagesize($destino) ?: [0, 0];
        return ['arquivo' => $hex, 'largura' => (int) $final[0], 'altura' => (int) $final[1], 'bytes' => (int) filesize($destino)];
    }

    /** Recria a imagem pixel a pixel: nada além da foto sobrevive (scripts, metadados, GPS). */
    private static function recriarComGd(string $origem, string $tipo, string $destino): void
    {
        $img = match ($tipo) {
            'image/jpeg' => @imagecreatefromjpeg($origem),
            'image/png'  => @imagecreatefrompng($origem),
            'image/webp' => @imagecreatefromwebp($origem),
        };
        if (!$img) throw new InvalidArgumentException('A foto está corrompida.');
        if ($tipo === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($origem);
            $rot = ['3' => 180, '6' => -90, '8' => 90][(string) ($exif['Orientation'] ?? '')] ?? 0;
            if ($rot) $img = imagerotate($img, $rot, 0);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $escala = min(1, self::LADO_FINAL / max($w, $h));
        $nw = max(1, (int) round($w * $escala));
        $nh = max(1, (int) round($h * $escala));
        $nova = imagecreatetruecolor($nw, $nh);
        imagealphablending($nova, false);
        imagesavealpha($nova, true);
        imagecopyresampled($nova, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);
        if (!imagewebp($nova, $destino, self::QUALIDADE)) throw new RuntimeException('Não foi possível salvar a foto.');
        imagedestroy($nova);
    }

    /** WebP só com blocos de imagem conhecidos (sem dados estranhos anexados). */
    private static function webpSeguro(string $arquivo): bool
    {
        $d = (string) file_get_contents($arquivo);
        if (strlen($d) < 20 || substr($d, 0, 4) !== 'RIFF' || substr($d, 8, 4) !== 'WEBP') return false;
        $tamanho = unpack('V', substr($d, 4, 4))[1] + 8;
        if ($tamanho !== strlen($d)) return false;
        $permitidos = ['VP8 ', 'VP8L', 'VP8X', 'ALPH', 'ICCP', 'ANIM', 'ANMF'];
        for ($p = 12; $p < strlen($d);) {
            if ($p + 8 > strlen($d)) return false;
            $id = substr($d, $p, 4);
            $t = unpack('V', substr($d, $p + 4, 4))[1];
            if (!in_array($id, $permitidos, true)) return false;
            $p += 8 + $t + ($t % 2);
        }
        return $p === strlen($d);
    }

    // ---------- Banco ----------
    public static function todas(): array
    {
        return Banco::todos('SELECT * FROM fotos ORDER BY ordem, id DESC');
    }

    public static function uma(int $id): ?array
    {
        return Banco::um('SELECT * FROM fotos WHERE id = ?', [$id]);
    }

    public static function criar(array $arq, array $d): int
    {
        Banco::q(
            'INSERT INTO fotos (arquivo, largura, altura, bytes, titulo, legenda, categoria, rotulo, na_galeria, destaque, ordem, instagram_link, criado_em, atualizado_em) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$arq['arquivo'], $arq['largura'], $arq['altura'], $arq['bytes'], $d['titulo'] ?? '', $d['legenda'] ?? '', $d['categoria'] ?? 'rodape', $d['rotulo'] ?? '', (int) ($d['na_galeria'] ?? 1), (int) ($d['destaque'] ?? 0), (int) ($d['ordem'] ?? 0), '', Banco::agora(), Banco::agora()]
        );
        return Banco::idInserido();
    }

    public static function atualizar(int $id, array $d): void
    {
        Banco::q(
            'UPDATE fotos SET titulo = ?, legenda = ?, categoria = ?, rotulo = ?, na_galeria = ?, destaque = ?, ordem = ?, atualizado_em = ? WHERE id = ?',
            [$d['titulo'], $d['legenda'], $d['categoria'], $d['rotulo'], (int) $d['na_galeria'], (int) $d['destaque'], (int) $d['ordem'], Banco::agora(), $id]
        );
    }

    /** Troca a imagem (depois de editar) mantendo título, legenda e lugares. */
    public static function trocarArquivo(int $id, array $arq): void
    {
        $atual = self::uma($id) ?? throw new InvalidArgumentException('Foto não encontrada.');
        Banco::q('UPDATE fotos SET arquivo = ?, largura = ?, altura = ?, bytes = ?, atualizado_em = ? WHERE id = ?', [$arq['arquivo'], $arq['largura'], $arq['altura'], $arq['bytes'], Banco::agora(), $id]);
        self::apagarArquivos($atual['arquivo']);
    }

    public static function excluir(int $id): ?array
    {
        $f = self::uma($id);
        if (!$f) return null;
        Banco::q('DELETE FROM lugares WHERE foto_id = ?', [$id]);
        Banco::q('DELETE FROM pares WHERE antes_id = ? OR depois_id = ?', [$id, $id]);
        Banco::q('DELETE FROM fotos WHERE id = ?', [$id]);
        self::apagarArquivos($f['arquivo']);
        return $f;
    }

    private static function apagarArquivos(string $hex): void
    {
        if (!preg_match(self::PADRAO, $hex)) return;
        @unlink(self::pastaPrivada() . '/' . $hex . '.webp');
        @unlink(self::pastaPublica() . '/' . $hex . '.webp');
    }

    // ---------- Lugares ----------
    public static function lugares(): array
    {
        $m = [];
        foreach (Banco::todos('SELECT chave, foto_id FROM lugares') as $l) $m[$l['chave']] = (int) $l['foto_id'];
        return $m;
    }

    public static function definirLugar(string $chave, int $fotoId): void
    {
        if (!isset(Conteudo::LUGARES[$chave])) throw new InvalidArgumentException('Lugar do site inválido.');
        if (!self::uma($fotoId)) throw new InvalidArgumentException('Foto não encontrada.');
        Banco::q('DELETE FROM lugares WHERE chave = ?', [$chave]);
        Banco::q('INSERT INTO lugares (chave, foto_id, atualizado_em) VALUES (?, ?, ?)', [$chave, $fotoId, Banco::agora()]);
    }

    public static function removerLugar(string $chave): void
    {
        Banco::q('DELETE FROM lugares WHERE chave = ?', [$chave]);
    }

    /**
     * Deixa a pasta pública igual ao que o site usa: copia as fotos em uso
     * e apaga as que saíram do site. Chamado a cada publicação.
     */
    public static function sincronizar(): void
    {
        $usadas = [];
        foreach (Banco::todos('SELECT arquivo FROM fotos WHERE na_galeria = 1') as $f) $usadas[$f['arquivo']] = true;
        foreach (Banco::todos('SELECT f.arquivo FROM lugares l JOIN fotos f ON f.id = l.foto_id') as $f) $usadas[$f['arquivo']] = true;
        foreach (Banco::todos('SELECT f.arquivo FROM pares p JOIN fotos f ON f.id IN (p.antes_id, p.depois_id) WHERE p.ativo = 1') as $f) $usadas[$f['arquivo']] = true;

        $publica = self::pastaPublica();
        foreach (array_keys($usadas) as $hex) {
            $privado = self::pastaPrivada() . '/' . $hex . '.webp';
            $alvo = $publica . '/' . $hex . '.webp';
            if (is_file($privado) && !is_file($alvo)) {
                copy($privado, $alvo);
                @chmod($alvo, 0644);
            }
        }
        foreach ((array) glob($publica . '/*.webp') as $arq) {
            $hex = basename((string) $arq, '.webp');
            if (preg_match(self::PADRAO, $hex) && !isset($usadas[$hex])) @unlink((string) $arq);
        }
    }

    /** Migração: traz uma foto do formato antigo (uploads/obras) para a biblioteca. */
    public static function importarAntiga(string $caminho, array $dados): ?int
    {
        if (!self::caminhoValido($caminho)) return null;
        $hex = basename($caminho, '.webp');
        $publico = rtrim((string) cfg('pasta_site'), '/') . '/' . $caminho;
        $privado = self::arquivoPrivado($hex);
        if (!is_file($privado)) {
            if (!is_file($publico) || !copy($publico, $privado)) return null;
        }
        if (Banco::valor('SELECT id FROM fotos WHERE arquivo = ?', [$hex])) return (int) Banco::valor('SELECT id FROM fotos WHERE arquivo = ?', [$hex]);
        $info = @getimagesize($privado) ?: [0, 0];
        return self::criar(['arquivo' => $hex, 'largura' => (int) $info[0], 'altura' => (int) $info[1], 'bytes' => (int) filesize($privado)], $dados);
    }

    /** Traz para a biblioteca as fotos que já vêm no site (assets/img), na mesma ordem da galeria. Devolve quantas. */
    public static function importarDoSite(): int
    {
        $n = 0;
        $ja = array_column(Banco::todos('SELECT titulo FROM fotos'), 'titulo');
        foreach (Conteudo::FOTOS_SITE as $i => [$arq, $titulo, $cat, $rotulo, $destaque]) {
            if (in_array($titulo, $ja, true)) continue;
            $origem = rtrim((string) cfg('pasta_site'), '/') . '/assets/img/' . basename($arq);
            if (!is_file($origem) || self::tipoReal($origem) !== 'image/webp') continue;
            $hex = bin2hex(random_bytes(16));
            if (!copy($origem, self::arquivoPrivado($hex))) continue;
            $info = @getimagesize(self::arquivoPrivado($hex)) ?: [0, 0];
            self::criar(['arquivo' => $hex, 'largura' => (int) $info[0], 'altura' => (int) $info[1], 'bytes' => (int) filesize(self::arquivoPrivado($hex))],
                ['titulo' => $titulo, 'categoria' => $cat, 'rotulo' => $rotulo, 'na_galeria' => 1, 'destaque' => $destaque, 'ordem' => ($i + 1) * 10]);
            $n++;
        }
        return $n;
    }

    /** Onde cada foto aparece: [foto_id => ['Galeria', 'Topo do site', ...]] */
    public static function usos(): array
    {
        $u = [];
        foreach (Banco::todos('SELECT id, na_galeria, destaque FROM fotos') as $f) {
            if ($f['na_galeria']) $u[$f['id']][] = $f['destaque'] ? 'Galeria (destaque)' : 'Galeria';
        }
        foreach (self::lugares() as $chave => $id) $u[$id][] = Conteudo::LUGARES[$chave][0] ?? $chave;
        foreach (Banco::todos('SELECT antes_id, depois_id FROM pares WHERE ativo = 1') as $p) {
            $u[$p['antes_id']][] = 'Antes e depois (antes)';
            $u[$p['depois_id']][] = 'Antes e depois (depois)';
        }
        return $u;
    }

    // ---------- Instagram ----------
    /**
     * Recebe a versão JPEG preparada pelo navegador para o Instagram e coloca
     * numa pasta pública temporária (o Instagram precisa baixar por um link).
     * Devolve o caminho relativo. Apague com apagarInstagram() logo depois.
     */
    public static function receberJpegInstagram(string $campo): string
    {
        $f = $_FILES[$campo] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new InvalidArgumentException('Não foi possível preparar a foto para o Instagram.');
        if ($f['size'] > 8 * 1024 * 1024) throw new InvalidArgumentException('A foto para o Instagram passou de 8 MB.');
        if (self::tipoReal($f['tmp_name']) !== 'image/jpeg') throw new InvalidArgumentException('O Instagram só aceita JPEG.');
        $info = @getimagesize($f['tmp_name']);
        if (!$info || $info[0] < 320) throw new InvalidArgumentException('A foto é pequena demais para o Instagram.');
        $r = $info[0] / $info[1];
        if ($r < 0.79 || $r > 1.92) throw new InvalidArgumentException('O Instagram aceita fotos entre 4:5 (em pé) e 1,91:1 (deitada).');
        $pasta = rtrim((string) cfg('pasta_site'), '/') . '/uploads/instagram';
        if (!is_dir($pasta)) @mkdir($pasta, 0755, true);
        $nome = bin2hex(random_bytes(16)) . '.jpg';
        if (self::temGd()) {
            $img = @imagecreatefromjpeg($f['tmp_name']);
            if (!$img || !imagejpeg($img, $pasta . '/' . $nome, 90)) throw new RuntimeException('Não foi possível preparar a foto.');
            imagedestroy($img);
        } elseif (!move_uploaded_file($f['tmp_name'], $pasta . '/' . $nome)) {
            throw new RuntimeException('Não foi possível preparar a foto.');
        }
        @chmod($pasta . '/' . $nome, 0644);
        return 'uploads/instagram/' . $nome;
    }

    public static function apagarInstagram(string $caminho): void
    {
        if (preg_match('#^uploads/instagram/[a-f0-9]{32}\.jpg$#', $caminho)) @unlink(rtrim((string) cfg('pasta_site'), '/') . '/' . $caminho);
        // Limpa sobras com mais de 1 hora
        foreach ((array) glob(rtrim((string) cfg('pasta_site'), '/') . '/uploads/instagram/*.jpg') as $a) {
            if (filemtime((string) $a) < time() - 3600) @unlink((string) $a);
        }
    }
}
