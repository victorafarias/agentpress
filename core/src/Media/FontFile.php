<?php

declare(strict_types=1);

namespace AgentPress\Media;

/** Reconhece um arquivo de fonte pelo conteúdo. A biblioteca do PHP dá nomes diferentes para o mesmo tipo em cada versão. */
final class FontFile
{
    public const FORMATS = ['woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype'];
    private const MIN = 64;

    /** @return string|null extensão, ou null se não for uma fonte inteira */
    public static function kind(string $b): ?string
    {
        if (strlen($b) < self::MIN) {
            return null;
        }
        $head = substr($b, 0, 4);
        $n = static fn (int $at): int => (ord($b[$at]) << 24) + (ord($b[$at + 1]) << 16) + (ord($b[$at + 2]) << 8) + ord($b[$at + 3]);
        if ($head === 'wOF2' || $head === 'wOFF') {
            $tables = (ord($b[12]) << 8) + ord($b[13]);

            // O cabeçalho diz o tamanho do arquivo: a mais ou a menos, não é só uma fonte.
            return $n(8) === strlen($b) && $tables > 0 && $tables <= 200 && self::flavor(substr($b, 4, 4)) !== null ? ($head === 'wOF2' ? 'woff2' : 'woff') : null;
        }
        $ext = self::flavor($head);
        $tables = (ord($b[4]) << 8) + ord($b[5]);
        if ($ext === null || $tables < 4 || $tables > 200 || strlen($b) < 12 + 16 * $tables) {
            return null;
        }
        $found = [];
        for ($i = 0; $i < $tables; ++$i) {
            $at = 12 + 16 * $i;
            if ($n($at + 8) + $n($at + 12) > strlen($b)) {
                return null;
            }
            $found[] = substr($b, $at, 4);
        }

        return array_diff(['cmap', 'head', 'hhea', 'hmtx'], $found) === [] ? $ext : null;
    }

    private static function flavor(string $v): ?string
    {
        return match ($v) {
            "\0\1\0\0", 'true' => 'ttf',
            'OTTO' => 'otf',
            default => null,
        };
    }
}
