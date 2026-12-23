<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

/**
 * Velocidade real guardada como contagem por faixa. As faixas crescem 5% de uma para a outra, então o
 * percentil sai com erro de até 2,5%, sem guardar a medição de cada pessoa.
 */
final class Vitals
{
    /** bom até, ruim a partir de. CLS sem unidade; o resto em milissegundos. */
    public const LIMITS = ['lcp' => [2500, 4000], 'inp' => [200, 500], 'cls' => [0.1, 0.25], 'ttfb' => [800, 1800]];

    private const STEP = 1.05;

    /** CLS vai de 0 a pouco mais de 1: multiplicado, usa a mesma escala. */
    private const CLS = 10_000;

    private const MAX = ['lcp' => 120_000, 'inp' => 60_000, 'cls' => 20, 'ttfb' => 60_000];

    public static function valid(string $metric, float $v): bool
    {
        return $v >= 0 && $v <= (self::MAX[$metric] ?? -1);
    }

    public static function bucket(string $metric, float $v): int
    {
        return (int) floor(log(1 + $v * ($metric === 'cls' ? self::CLS : 1)) / log(self::STEP));
    }

    public static function value(string $metric, int $bucket): float
    {
        $v = $bucket === 0 ? 0.0 : self::STEP ** ($bucket + 0.5) - 1;

        return $metric === 'cls' ? round($v / self::CLS, 3) : round($v);
    }

    /** @param array<int, int> $buckets faixa => amostras */
    public static function percentile(string $metric, array $buckets, float $p = 0.75): ?float
    {
        $n = array_sum($buckets);
        if ($n === 0) {
            return null;
        }
        ksort($buckets);
        $need = (int) ceil($n * $p);
        $seen = 0;
        foreach ($buckets as $b => $c) {
            $seen += $c;
            if ($seen >= $need) {
                return self::value($metric, $b);
            }
        }

        return null;
    }

    /** good, needs_improvement ou poor, pelos limites do Google. */
    public static function rating(string $metric, float $v): string
    {
        [$good, $poor] = self::LIMITS[$metric] ?? [0, 0];

        return $v <= $good ? 'good' : ($v <= $poor ? 'needs_improvement' : 'poor');
    }
}
