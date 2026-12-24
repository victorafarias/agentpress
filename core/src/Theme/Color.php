<?php

declare(strict_types=1);

namespace AgentPress\Theme;

/** Contraste conforme a WCAG e a busca da cor mais próxima que passa. */
final class Color
{
    /** @return array{int, int, int}|null */
    public static function rgb(string $hex): ?array
    {
        $h = ltrim(trim($hex), '#');
        if (strlen($h) === 3) {
            $h = $h[0] . $h[0] . $h[1] . $h[1] . $h[2] . $h[2];
        }

        return preg_match('/^[0-9a-f]{6}$/iD', $h) === 1 ? [(int) hexdec(substr($h, 0, 2)), (int) hexdec(substr($h, 2, 2)), (int) hexdec(substr($h, 4, 2))] : null;
    }

    public static function normalize(string $hex): ?string
    {
        $c = self::rgb($hex);

        return $c === null ? null : sprintf('#%02x%02x%02x', ...$c);
    }

    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance(self::rgb($a) ?? [0, 0, 0]);
        $lb = self::luminance(self::rgb($b) ?? [0, 0, 0]);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /** @param array{int, int, int} $c */
    private static function luminance(array $c): float
    {
        $l = array_map(static function (int $v): float {
            $v /= 255;

            return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, $c);

        return 0.2126 * $l[0] + 0.7152 * $l[1] + 0.0722 * $l[2];
    }

    /**
     * A cor de mesmo tom mais próxima da pedida que atinge o contraste contra todos os fundos.
     *
     * @param list<string> $against
     */
    public static function nearest(string $color, array $against, float $min): string
    {
        [$l, $c, $h] = self::oklch(self::rgb($color) ?? [0, 0, 0]);
        for ($step = 0; $step <= 200; ++$step) {
            foreach ([-1, 1] as $dir) {
                $try = $l + $dir * $step * 0.005;
                if ($try < 0 || $try > 1) {
                    continue;
                }
                $hex = self::hex($try, $c, $h);
                $ok = true;
                foreach ($against as $bg) {
                    // Pequena folga: o valor arredondado precisa continuar passando.
                    $ok = $ok && self::contrast($hex, $bg) >= $min + 0.02;
                }
                if ($ok) {
                    return $hex;
                }
            }
        }

        return self::contrast('#000000', $against[0] ?? '#ffffff') >= $min ? '#000000' : '#ffffff';
    }

    /**
     * @param array{int, int, int} $rgb
     *
     * @return array{float, float, float}
     */
    private static function oklch(array $rgb): array
    {
        [$r, $g, $b] = array_map(static fn (int $v): float => ($v / 255) <= 0.04045 ? $v / 255 / 12.92 : ((($v / 255) + 0.055) / 1.055) ** 2.4, $rgb);
        $l = (0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b) ** (1 / 3);
        $m = (0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b) ** (1 / 3);
        $s = (0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b) ** (1 / 3);
        $a = 1.9779984951 * $l - 2.4285922050 * $m + 0.4505937099 * $s;
        $bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.8086757660 * $s;

        return [0.2104542553 * $l + 0.7936177850 * $m - 0.0040720468 * $s, sqrt($a * $a + $bb * $bb), atan2($bb, $a)];
    }

    private static function hex(float $l, float $c, float $h): string
    {
        // Reduz a saturação até caber na tela, em vez de cortar canais e mudar o tom.
        for ($k = 0; $k < 40; ++$k) {
            $a = $c * cos($h);
            $b = $c * sin($h);
            $x = ($l + 0.3963377774 * $a + 0.2158037573 * $b) ** 3;
            $y = ($l - 0.1055613458 * $a - 0.0638541728 * $b) ** 3;
            $z = ($l - 0.0894841775 * $a - 1.2914855480 * $b) ** 3;
            $rgb = [4.0767416621 * $x - 3.3077115913 * $y + 0.2309699292 * $z, -1.2684380046 * $x + 2.6097574011 * $y - 0.3413193965 * $z, -0.0041960863 * $x - 0.7034186147 * $y + 1.7076147010 * $z];
            if (min($rgb) >= -0.0005 && max($rgb) <= 1.0005) {
                break;
            }
            $c *= 0.92;
        }

        return sprintf('#%02x%02x%02x', ...array_map(static function (float $v): int {
            $v = max(0.0, min(1.0, $v));

            return (int) round(255 * ($v <= 0.0031308 ? 12.92 * $v : 1.055 * $v ** (1 / 2.4) - 0.055));
        }, $rgb));
    }
}
