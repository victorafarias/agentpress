<?php

declare(strict_types=1);

namespace AgentPress\Content;

/**
 * Diferença por linhas, no formato que patch e git apply entendem: aplicada ao texto de antes, dá o de depois, byte a byte.
 * Casa primeiro as linhas únicas nos dois textos, o que em CSS e em modelos separa bem uma regra da outra.
 */
final class LineDiff
{
    /** Acima disto (linhas de um vezes linhas do outro), um trecho sem nenhuma linha única entra como trocado por inteiro. */
    private const MAX_CELLS = 250_000;

    public static function unified(string $a, string $b, int $context = 3): string
    {
        if ($a === $b) {
            return '';
        }
        [$x, $y] = [self::lines($a), self::lines($b)];
        $pairs = [];
        self::match($x, 0, count($x), $y, 0, count($y), $pairs);
        // [sinal, linha em $x, linha em $y], com a posição de cada lado antes da linha.
        $script = [];
        [$i, $j] = [0, 0];
        foreach ([...$pairs, [count($x), count($y)]] as [$p, $q]) {
            for (; $i < $p; ++$i) {
                $script[] = ['-', $i, $j];
            }
            for (; $j < $q; ++$j) {
                $script[] = ['+', $i, $j];
            }
            if ($i < count($x) && $j < count($y)) {
                $script[] = [' ', $i++, $j++];
            }
        }

        return self::hunks($script, $x, $y, $context);
    }

    /**
     * @param list<array{string, int, int}> $script
     * @param list<string> $x
     * @param list<string> $y
     */
    private static function hunks(array $script, array $x, array $y, int $context): string
    {
        $changed = array_keys(array_filter($script, static fn (array $s): bool => $s[0] !== ' '));
        $out = '';
        for ($n = 0; $n < count($changed);) {
            $from = max(0, $changed[$n] - $context);
            $to = $changed[$n];
            // Duas mudanças perto uma da outra dividem o mesmo trecho.
            while ($n < count($changed) && $changed[$n] <= $to + 2 * $context + 1) {
                $to = $changed[$n++];
            }
            $lines = array_slice($script, $from, min(count($script), $to + $context + 1) - $from);
            $body = '';
            $size = ['-' => 0, '+' => 0];
            foreach ($lines as [$sign, $i, $j]) {
                $line = $sign === '+' ? $y[$j] : $x[$i];
                $body .= $sign . $line . (str_ends_with($line, "\n") ? '' : "\n\\ No newline at end of file\n");
                foreach (['-', '+'] as $side) {
                    $size[$side] += $sign === ' ' || $sign === $side ? 1 : 0;
                }
            }
            [, $i, $j] = $lines[0];
            $out .= '@@ -' . ($i + ($size['-'] > 0 ? 1 : 0)) . ',' . $size['-'] . ' +' . ($j + ($size['+'] > 0 ? 1 : 0)) . ',' . $size['+'] . " @@\n" . $body;
        }

        return $out;
    }

    /** @return list<string> cada linha com a quebra dela */
    private static function lines(string $s): array
    {
        return $s === '' ? [] : array_values(array_filter(explode("\0", str_replace("\n", "\n\0", $s)), static fn (string $l): bool => $l !== ''));
    }

    /**
     * @param list<string> $x
     * @param list<string> $y
     * @param list<array{int, int}> $pairs linhas iguais dos dois lados, em ordem
     */
    private static function match(array $x, int $xl, int $xh, array $y, int $yl, int $yh, array &$pairs): void
    {
        while ($xl < $xh && $yl < $yh && $x[$xl] === $y[$yl]) {
            $pairs[] = [$xl++, $yl++];
        }
        $tail = [];
        while ($xl < $xh && $yl < $yh && $x[$xh - 1] === $y[$yh - 1]) {
            $tail[] = [--$xh, --$yh];
        }
        if ($xl < $xh && $yl < $yh) {
            $anchors = self::anchors(array_slice($x, $xl, $xh - $xl), array_slice($y, $yl, $yh - $yl));
            if ($anchors === [] && ($xh - $xl) * ($yh - $yl) <= self::MAX_CELLS) {
                foreach (self::longest(array_slice($x, $xl, $xh - $xl), array_slice($y, $yl, $yh - $yl)) as [$i, $j]) {
                    $pairs[] = [$xl + $i, $yl + $j];
                }
            } elseif ($anchors !== []) {
                [$i, $j] = [$xl, $yl];
                foreach ($anchors as [$p, $q]) {
                    self::match($x, $i, $xl + $p, $y, $j, $yl + $q, $pairs);
                    $pairs[] = [$xl + $p, $yl + $q];
                    [$i, $j] = [$xl + $p + 1, $yl + $q + 1];
                }
                self::match($x, $i, $xh, $y, $j, $yh, $pairs);
            }
        }
        array_push($pairs, ...array_reverse($tail));
    }

    /**
     * As linhas que aparecem uma vez só em cada lado, na maior sequência que mantém a ordem nos dois.
     *
     * @param list<string> $x
     * @param list<string> $y
     *
     * @return list<array{int, int}>
     */
    private static function anchors(array $x, array $y): array
    {
        $there = self::once($y);
        $found = [];
        foreach (self::once($x) as $l => $i) {
            if (isset($there[$l])) {
                $found[] = [$i, $there[$l]];
            }
        }
        // Maior subsequência crescente, guardando de onde cada uma veio.
        $ends = [];
        $previous = [];
        foreach ($found as $n => [, $j]) {
            $lo = 0;
            $hi = count($ends);
            while ($lo < $hi) {
                $mid = intdiv($lo + $hi, 2);
                if ($found[$ends[$mid]][1] < $j) {
                    $lo = $mid + 1;
                } else {
                    $hi = $mid;
                }
            }
            $previous[$n] = $ends[$lo - 1] ?? -1;
            $ends[$lo] = $n;
        }

        return self::chain($found, $previous, $ends[count($ends) - 1] ?? -1);
    }

    /**
     * @param list<array{int, int}> $found
     * @param array<int, int> $previous de onde cada um veio, ou -1
     *
     * @return list<array{int, int}>
     */
    private static function chain(array $found, array $previous, int $last): array
    {
        $out = [];
        while ($last >= 0) {
            $out[] = $found[$last];
            $last = $previous[$last];
        }

        return array_reverse($out);
    }

    /**
     * @param list<string> $lines
     *
     * @return array<string, int> linha => posição, das que não se repetem
     */
    private static function once(array $lines): array
    {
        $at = [];
        foreach ($lines as $n => $l) {
            // Com um prefixo, uma linha como "10" não vira índice numérico.
            $at['=' . $l] = isset($at['=' . $l]) ? -1 : $n;
        }

        return array_filter($at, static fn (int $n): bool => $n >= 0);
    }

    /**
     * A maior sequência de linhas em comum, para trechos pequenos em que toda linha se repete.
     *
     * @param list<string> $x
     * @param list<string> $y
     *
     * @return list<array{int, int}>
     */
    private static function longest(array $x, array $y): array
    {
        $size = array_fill(0, count($x) + 1, array_fill(0, count($y) + 1, 0));
        for ($i = count($x) - 1; $i >= 0; --$i) {
            for ($j = count($y) - 1; $j >= 0; --$j) {
                $size[$i][$j] = $x[$i] === $y[$j] ? $size[$i + 1][$j + 1] + 1 : max($size[$i + 1][$j], $size[$i][$j + 1]);
            }
        }
        $out = [];
        for ($i = $j = 0; $i < count($x) && $j < count($y);) {
            if ($x[$i] === $y[$j]) {
                $out[] = [$i++, $j++];
            } else {
                $size[$i + 1][$j] >= $size[$i][$j + 1] ? ++$i : ++$j;
            }
        }

        return $out;
    }
}
