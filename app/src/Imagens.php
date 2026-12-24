<?php
/* =========================================================
   IMAGENS — recebe fotos de forma segura:
   - confere se é mesmo JPG, PNG ou WebP (pelo conteúdo, não pelo nome)
   - limita tamanho e dimensões
   - recria a imagem do zero (remove código escondido e dados de GPS)
   - salva como WebP com nome aleatório
   ========================================================= */
declare(strict_types=1);

final class Imagens
{
    private const MAX_BYTES = 10 * 1024 * 1024;   // 10 MB
    private const MAX_LADO_ORIGINAL = 9000;
    private const LADO_FINAL = 1800;
    private const TIPOS = ['image/jpeg', 'image/png', 'image/webp'];

    public static function pasta(): string
    {
        return rtrim((string) cfg('pasta_site'), '/') . '/uploads/obras';
    }

    /** Processa $_FILES[$campo]. Devolve o caminho público (uploads/obras/xxx.webp). Lança erro com mensagem amigável. */
    public static function receber(string $campo): string
    {
        $f = $_FILES[$campo] ?? null;
        if (!$f || !is_array($f) || is_array($f['error'] ?? null)) throw new InvalidArgumentException('Envie uma foto.');
        if ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE) throw new InvalidArgumentException('A foto passou de 10 MB.');
        if ($f['error'] !== UPLOAD_ERR_OK) throw new InvalidArgumentException('Não foi possível receber a foto. Tente de novo.');
        if (!is_uploaded_file($f['tmp_name'])) throw new InvalidArgumentException('Envio inválido.');
        if ($f['size'] > self::MAX_BYTES) throw new InvalidArgumentException('A foto passou de 10 MB.');

        $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
        if (!in_array($tipo, self::TIPOS, true)) throw new InvalidArgumentException('Use fotos JPG, PNG ou WebP.');

        $info = @getimagesize($f['tmp_name']);
        if (!$info || $info[0] < 200 || $info[1] < 200) throw new InvalidArgumentException('A foto é pequena demais (mínimo 200 × 200).');
        if ($info[0] > self::MAX_LADO_ORIGINAL || $info[1] > self::MAX_LADO_ORIGINAL) throw new InvalidArgumentException('A foto é grande demais em pixels.');

        $img = match ($tipo) {
            'image/jpeg' => @imagecreatefromjpeg($f['tmp_name']),
            'image/png'  => @imagecreatefrompng($f['tmp_name']),
            'image/webp' => @imagecreatefromwebp($f['tmp_name']),
        };
        if (!$img) throw new InvalidArgumentException('A foto está corrompida.');

        // Gira conforme a orientação da câmera (fotos de celular)
        if ($tipo === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($f['tmp_name']);
            $rot = ['3' => 180, '6' => -90, '8' => 90][(string) ($exif['Orientation'] ?? '')] ?? 0;
            if ($rot) $img = imagerotate($img, $rot, 0);
        }

        // Redimensiona mantendo proporção
        $w = imagesx($img);
        $h = imagesy($img);
        $escala = min(1, self::LADO_FINAL / max($w, $h));
        $nw = (int) round($w * $escala);
        $nh = (int) round($h * $escala);
        $nova = imagecreatetruecolor($nw, $nh);
        imagealphablending($nova, false);
        imagesavealpha($nova, true);
        imagecopyresampled($nova, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($img);

        $pasta = self::pasta();
        if (!is_dir($pasta) && !mkdir($pasta, 0755, true)) throw new RuntimeException('Pasta de fotos indisponível.');

        $nome = bin2hex(random_bytes(16)) . '.webp';
        if (!imagewebp($nova, $pasta . '/' . $nome, 82)) throw new RuntimeException('Não foi possível salvar a foto.');
        imagedestroy($nova);
        @chmod($pasta . '/' . $nome, 0644);

        return 'uploads/obras/' . $nome;
    }

    /** Apaga uma foto enviada (só aceita caminhos gerados por receber()). */
    public static function apagar(string $caminho): void
    {
        if (!preg_match('#^uploads/obras/[a-f0-9]{32}\.webp$#', $caminho)) return;
        $arquivo = rtrim((string) cfg('pasta_site'), '/') . '/' . $caminho;
        if (is_file($arquivo)) @unlink($arquivo);
    }

    public static function caminhoValido(string $caminho): bool
    {
        return (bool) preg_match('#^uploads/obras/[a-f0-9]{32}\.webp$#', $caminho);
    }
}
