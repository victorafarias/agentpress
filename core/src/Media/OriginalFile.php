<?php

declare(strict_types=1);

namespace AgentPress\Media;

/**
 * Guarda uma imagem byte a byte, sem recomprimir. Sai só o que não é imagem: localização, autor, comentários,
 * miniaturas e qualquer coisa colada depois do fim do arquivo.
 */
final class OriginalFile
{
    private const PNG = ['IHDR', 'PLTE', 'IDAT', 'IEND', 'tRNS', 'cHRM', 'gAMA', 'iCCP', 'sBIT', 'sRGB', 'cICP', 'bKGD', 'hIST', 'pHYs', 'sPLT', 'acTL', 'fcTL', 'fdAT'];
    private const WEBP = ['VP8 ', 'VP8L', 'VP8X', 'ALPH', 'ANIM', 'ANMF', 'ICCP'];
    private const EXT = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    /**
     * @return array{bytes: string, ext: string, mime: string, width: int, height: int}|null null se não for uma imagem inteira de um tipo conhecido
     */
    public static function keep(string $bytes, string $mime): ?array
    {
        $size = ImageTools::size($bytes);
        $clean = $size === null ? null : match ($mime) {
            'image/png' => self::png($bytes),
            'image/jpeg' => self::jpeg($bytes),
            'image/webp' => self::webp($bytes),
            'image/gif' => self::gif($bytes),
            default => null,
        };
        // O servidor não abre WebP animado: para ele vale a conferência do formato, parte por parte.
        if ($size === null || $clean === null || ($mime === 'image/webp' && self::animated($bytes, $mime) ? ImageTools::size($clean) : ImageTools::open($clean)) === null) {
            return null;
        }
        [$w, $h] = $size;
        if ($mime === 'image/jpeg' && ImageTools::orientation($bytes) >= 5) {
            // Deitada no arquivo e em pé na tela: o navegador a vira.
            [$w, $h] = [$h, $w];
        }

        return ['bytes' => $clean, 'ext' => self::EXT[$mime], 'mime' => $mime, 'width' => $w, 'height' => $h];
    }

    /** Regravar uma animação deixaria só o primeiro quadro. */
    public static function animated(string $bytes, string $mime): bool
    {
        return match ($mime) {
            'image/gif' => self::frames($bytes) > 1,
            'image/webp' => substr($bytes, 12, 4) === 'VP8X' && (ord($bytes[20] ?? "\0") & 0x02) !== 0,
            'image/png' => str_contains(substr($bytes, 0, 4096), 'acTL'),
            default => false,
        };
    }

    private static function png(string $b): ?string
    {
        if (!str_starts_with($b, "\x89PNG\r\n\x1a\n")) {
            return null;
        }
        $out = substr($b, 0, 8);
        for ($at = 8, $end = strlen($b); $at + 12 <= $end;) {
            $n = self::be32($b, $at);
            $type = substr($b, $at + 4, 4);
            if ($n > $end - $at - 12 || hash('crc32b', substr($b, $at + 4, $n + 4), true) !== substr($b, $at + 8 + $n, 4)) {
                return null;
            }
            if (in_array($type, self::PNG, true)) {
                $out .= substr($b, $at, $n + 12);
            }
            if ($type === 'IEND') {
                return $out;
            }
            $at += $n + 12;
        }

        return null;
    }

    private static function jpeg(string $b): ?string
    {
        if (!str_starts_with($b, "\xFF\xD8")) {
            return null;
        }
        $turn = ImageTools::orientation($b);
        // Da ficha da câmera fica só para que lado virar a foto.
        $out = "\xFF\xD8" . ($turn === 1 ? '' : "\xFF\xE1\x00\x22Exif\0\0MM\0\x2A\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0" . chr($turn) . "\0\0\0\0\0\0");
        for ($at = 2, $end = strlen($b); $at + 4 <= $end;) {
            if ($b[$at] !== "\xFF") {
                return null;
            }
            $m = ord($b[$at + 1]);
            if ($m === 0xFF) {
                ++$at;
                continue;
            }
            if ($m === 0xD9) {
                return $out . "\xFF\xD9";
            }
            $n = (ord($b[$at + 2]) << 8) + ord($b[$at + 3]);
            if ($n < 2 || $at + 2 + $n > $end) {
                return null;
            }
            $part = substr($b, $at, $n + 2);
            $keep = ($m >= 0xC0 && $m <= 0xCF) || in_array($m, [0xDA, 0xDB, 0xDD], true) || ($m === 0xE0 && str_starts_with(substr($part, 4), 'JFIF')) || ($m === 0xE2 && str_starts_with(substr($part, 4), "ICC_PROFILE\0")) || ($m === 0xEE && str_starts_with(substr($part, 4), 'Adobe'));
            $out .= $keep ? $part : '';
            $at += $n + 2;
            if ($m === 0xDA) {
                // Os dados da imagem vão até a próxima marca que não seja de reinício.
                if (preg_match('/\xFF(?![\x00\xD0-\xD7\xFF])/', $b, $next, PREG_OFFSET_CAPTURE, $at) !== 1) {
                    return null;
                }
                $out .= substr($b, $at, $next[0][1] - $at);
                $at = $next[0][1];
            }
        }

        // Câmeras às vezes esquecem a marca do fim.
        return str_ends_with($b, "\xFF\xD9") ? $out . "\xFF\xD9" : null;
    }

    private static function webp(string $b): ?string
    {
        if (!str_starts_with($b, 'RIFF') || substr($b, 8, 4) !== 'WEBP') {
            return null;
        }
        $end = min(strlen($b), 8 + self::le32($b, 4));
        $body = '';
        for ($at = 12; $at + 8 <= $end;) {
            $type = substr($b, $at, 4);
            $n = self::le32($b, $at + 4);
            if ($n > $end - $at - 8) {
                return null;
            }
            $data = substr($b, $at + 8, $n);
            if (in_array($type, self::WEBP, true)) {
                if ($type === 'VP8X' && $n >= 1) {
                    // Sem as fichas de câmera e de edição, os avisos de que elas existem também saem.
                    $data[0] = chr(ord($data[0]) & ~0x0C);
                }
                $body .= $type . pack('V', $n) . $data . ($n % 2 === 1 ? "\0" : '');
            }
            $at += 8 + $n + $n % 2;
        }

        return $body === '' ? null : 'RIFF' . pack('V', strlen($body) + 4) . 'WEBP' . $body;
    }

    /**
     * Ícone .ico: guarda só os tamanhos inteiros que ele anuncia, cada um um PNG ou um mapa de bits.
     *
     * @return array{bytes: string, ext: string, mime: string, width: int, height: int}|null
     */
    public static function ico(string $b): ?array
    {
        $n = strlen($b) < 22 || strlen($b) > 1_000_000 || !str_starts_with($b, "\0\0\x01\0") ? 0 : ord($b[4]) + (ord($b[5]) << 8);
        if ($n < 1 || $n > 20 || strlen($b) < 6 + 16 * $n) {
            return null;
        }
        $head = '';
        $body = '';
        $side = [0, 0];
        for ($i = 0; $i < $n; ++$i) {
            $entry = substr($b, 6 + 16 * $i, 16);
            [$size, $at] = [self::le32($entry, 8), self::le32($entry, 12)];
            if ($size < 40 || $at < 6 + 16 * $n || $at + $size > strlen($b)) {
                return null;
            }
            $data = substr($b, $at, $size);
            $data = str_starts_with($data, "\x89PNG") ? self::png($data) : (self::le32($data, 0) === 40 ? $data : null);
            if ($data === null) {
                return null;
            }
            // Zero quer dizer 256.
            [$w, $h] = [ord($entry[0]) ?: 256, ord($entry[1]) ?: 256];
            $side = $w * $h > $side[0] * $side[1] ? [$w, $h] : $side;
            $head .= substr($entry, 0, 8) . pack('VV', strlen($data), 6 + 16 * $n + strlen($body));
            $body .= $data;
        }

        return ['bytes' => "\0\0\x01\0" . pack('v', $n) . $head . $body, 'ext' => 'ico', 'mime' => 'image/x-icon', 'width' => $side[0], 'height' => $side[1]];
    }

    private static function gif(string $b): ?string
    {
        $out = '';
        self::walk($b, $out);

        return $out === '' ? null : $out;
    }

    private static function frames(string $b): int
    {
        $out = '';

        return self::walk($b, $out);
    }

    /** Percorre um GIF, junta em $out o que é imagem e devolve quantos quadros há. Arquivo quebrado deixa $out vazio. */
    private static function walk(string $b, string &$out): int
    {
        $end = strlen($b);
        if ($end < 14 || preg_match('/^GIF8[79]a/', $b) !== 1) {
            return 0;
        }
        $at = 13 + self::table(ord($b[10]));
        $keep = substr($b, 0, $at);
        $frames = 0;
        $blocks = static function (int $from) use ($b, $end): ?int {
            while ($from < $end) {
                $n = ord($b[$from]);
                $from += $n + 1;
                if ($n === 0) {
                    return $from;
                }
            }

            return null;
        };
        while ($at < $end) {
            $kind = $b[$at];
            if ($kind === ';') {
                $out = $keep . ';';

                return $frames;
            }
            if ($kind === ',' && $at + 10 < $end) {
                $next = $blocks($at + 11 + self::table(ord($b[$at + 9])));
                ++$frames;
                $wanted = true;
            } elseif ($kind === '!' && $at + 2 < $end) {
                $next = $blocks($at + 2);
                $label = ord($b[$at + 1]);
                // Tempo e transparência de cada quadro, e quantas vezes repetir. Comentário, texto e o resto não entram.
                $wanted = $label === 0xF9 || ($label === 0xFF && in_array(substr($b, $at + 3, 11), ['NETSCAPE2.0', 'ANIMEXTS1.0'], true));
            } else {
                return $frames;
            }
            if ($next === null) {
                return $frames;
            }
            $keep .= $wanted ? substr($b, $at, $next - $at) : '';
            $at = $next;
        }

        return $frames;
    }

    /** Tamanho da tabela de cores que o byte de opções anuncia. */
    private static function table(int $flags): int
    {
        return ($flags & 0x80) === 0 ? 0 : 3 * (2 ** (($flags & 0x07) + 1));
    }

    private static function be32(string $b, int $at): int
    {
        return (ord($b[$at]) << 24) + (ord($b[$at + 1]) << 16) + (ord($b[$at + 2]) << 8) + ord($b[$at + 3]);
    }

    private static function le32(string $b, int $at): int
    {
        return ord($b[$at]) + (ord($b[$at + 1]) << 8) + (ord($b[$at + 2]) << 16) + (ord($b[$at + 3]) << 24);
    }
}
