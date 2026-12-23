<?php

declare(strict_types=1);

namespace AgentPress\Media;

/** Regrava imagens com GD. Regravar elimina metadados (inclusive localização) e qualquer código escondido no arquivo. */
final class ImageTools
{
    public const MAX_SIDE = 2560;
    public const WIDTHS = [480, 960, 1600];
    private const MAX_PIXELS = 50_000_000;

    /**
     * @return array{bytes: string, ext: string, mime: string, width: int, height: int}|null null se não for uma imagem que o servidor consiga ler
     */
    public static function rewrite(string $bytes, string $mime): ?array
    {
        $size = @getimagesizefromstring($bytes);
        if ($size === false || $size[0] < 1 || $size[1] < 1 || $size[0] * $size[1] > self::MAX_PIXELS) {
            return null;
        }
        self::room($size[0] * $size[1]);
        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            return null;
        }
        $img = self::orient($img, $bytes, $mime);
        $img = self::fit($img, self::MAX_SIDE);
        // Transparência pede PNG ou WebP; fotografia fica em JPEG, que toda ferramenta lê.
        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/webp', 'image/avif' => function_exists('imagewebp') ? 'webp' : 'png',
            default => 'png',
        };
        $out = self::encode($img, $ext);

        return $out === null ? null : ['bytes' => $out, 'ext' => $ext, 'mime' => $ext === 'jpg' ? 'image/jpeg' : 'image/' . $ext, 'width' => imagesx($img), 'height' => imagesy($img)];
    }

    /** @return array{bytes: string, ext: string, width: int, height: int}|null */
    public static function variant(string $bytes, int $width): ?array
    {
        $size = @getimagesizefromstring($bytes);
        if ($size === false) {
            return null;
        }
        self::room($size[0] * $size[1]);
        $img = @imagecreatefromstring($bytes);
        if ($img === false || imagesx($img) <= $width) {
            return null;
        }
        $h = max(1, (int) round(imagesy($img) * $width / imagesx($img)));
        $small = self::resample($img, $width, $h);
        $ext = function_exists('imagewebp') ? 'webp' : ($size['mime'] === 'image/jpeg' ? 'jpg' : 'png');
        $out = self::encode($small, $ext);

        return $out === null ? null : ['bytes' => $out, 'ext' => $ext, 'width' => $width, 'height' => $h];
    }

    private static function encode(\GdImage $img, string $ext): ?string
    {
        ob_start();
        if ($ext === 'jpg') {
            imageinterlace($img, true);
            $ok = imagejpeg($img, null, 84);
        } elseif ($ext === 'webp') {
            $ok = imagewebp($img, null, 82);
        } else {
            $ok = imagepng($img, null, 7);
        }
        $out = ob_get_clean();

        return $ok && is_string($out) && $out !== '' ? $out : null;
    }

    private static function fit(\GdImage $img, int $max): \GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $k = min(1, $max / max($w, $h));

        return self::resample($img, max(1, (int) round($w * $k)), max(1, (int) round($h * $k)));
    }

    private static function resample(\GdImage $img, int $w, int $h): \GdImage
    {
        $w = max(1, $w);
        $h = max(1, $h);
        $new = imagecreatetruecolor($w, $h);
        imagealphablending($new, false);
        imagesavealpha($new, true);
        imagefill($new, 0, 0, (int) imagecolorallocatealpha($new, 0, 0, 0, 127));
        imagecopyresampled($new, $img, 0, 0, 0, 0, $w, $h, imagesx($img), imagesy($img));

        return $new;
    }

    /** Fotos de celular guardam a rotação nos metadados, que somem ao regravar. */
    private static function orient(\GdImage $img, string $bytes, string $mime): \GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return $img;
        }
        $f = fopen('php://memory', 'r+b');
        if ($f === false) {
            return $img;
        }
        fwrite($f, $bytes);
        rewind($f);
        $exif = @exif_read_data($f);
        $o = is_array($exif) && is_int($exif['Orientation'] ?? null) ? $exif['Orientation'] : 1;
        $deg = [3 => 180, 4 => 180, 5 => 270, 6 => 270, 7 => 90, 8 => 90][$o] ?? 0;
        if ($deg !== 0) {
            $img = imagerotate($img, $deg, 0) ?: $img;
        }
        if (in_array($o, [2, 4, 5, 7], true)) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
        }

        return $img;
    }

    /** Pede memória para a imagem aberta; se a hospedagem não permitir, a leitura falha de forma controlada. */
    private static function room(int $pixels): void
    {
        $need = $pixels * 11 + 48_000_000;
        $limit = (string) ini_get('memory_limit');
        $now = (int) $limit * (['K' => 1024, 'M' => 1_048_576, 'G' => 1_073_741_824][strtoupper(substr($limit, -1))] ?? 1);
        if ($limit !== '-1' && $now < $need) {
            @ini_set('memory_limit', (string) min($need, 768_000_000));
        }
    }
}
