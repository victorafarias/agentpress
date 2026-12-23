<?php

declare(strict_types=1);

namespace AgentPress\I18n;

use AgentPress\Support\Clock;

/** Datas e números no formato de cada idioma, sem depender da extensão intl. */
final class Formatter
{
    private const MONTHS = [
        'pt-BR' => ['jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'],
        'en' => ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'],
    ];
    private const LONG = [
        'pt-BR' => ['janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'],
        'en' => ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'],
    ];

    public static function number(float|int $n, string $locale, int $decimals = 0): string
    {
        $decimals = max(0, min(6, $decimals));

        return Translator::normalize($locale) === 'pt-BR' ? number_format($n, $decimals, ',', '.') : number_format($n, $decimals, '.', ',');
    }

    public static function percent(float $ratio, string $locale, int $decimals = 0): string
    {
        return self::number($ratio * 100, $locale, $decimals) . '%';
    }

    /** $style: day (9 dez), date (9 dez 2026), long (9 de dezembro de 2026), datetime (9 dez, 14:20) */
    public static function date(string|\DateTimeInterface $utc, string $locale, string $tz = 'UTC', string $style = 'date'): string
    {
        $d = (is_string($utc) ? Clock::parse($utc) : \DateTimeImmutable::createFromInterface($utc))->setTimezone(self::zone($tz));
        $l = Translator::normalize($locale);
        $day = $d->format('j');
        $m = (int) $d->format('n') - 1;
        $y = $d->format('Y');
        $pt = $l === 'pt-BR';
        $short = $pt ? $day . ' ' . self::MONTHS[$l][$m] : self::MONTHS[$l][$m] . ' ' . $day;

        return match ($style) {
            'day' => $short,
            'long' => $pt ? $day . ' de ' . self::LONG[$l][$m] . ' de ' . $y : self::LONG[$l][$m] . ' ' . $day . ', ' . $y,
            'datetime' => $short . ', ' . $d->format('H:i'),
            default => $pt ? $short . ' ' . $y : $short . ', ' . $y,
        };
    }

    public static function zone(string $tz): \DateTimeZone
    {
        try {
            return new \DateTimeZone($tz === '' ? 'UTC' : $tz);
        } catch (\Exception) {
            return new \DateTimeZone('UTC');
        }
    }

    public static function bytes(int $b, string $locale): string
    {
        return $b >= 1_048_576 ? self::number($b / 1_048_576, $locale, 1) . ' MB' : self::number(max(1, $b / 1024), $locale) . ' KB';
    }
}
