<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\I18n\Formatter;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;

/** Dias no fuso do site. O banco guarda UTC; os indicadores falam do dia de quem lê. */
final readonly class Days
{
    public function __construct(private Settings $settings)
    {
    }

    public function zone(): \DateTimeZone
    {
        return Formatter::zone($this->settings->str('site.timezone'));
    }

    public function today(): string
    {
        return $this->of(Clock::now());
    }

    public function of(\DateTimeImmutable|string $utc): string
    {
        return (is_string($utc) ? Clock::parse($utc) : $utc)->setTimezone($this->zone())->format('Y-m-d');
    }

    /** Primeiro instante do dia, em UTC. O fim de um dia é o começo do seguinte: dias de troca de horário têm 23 ou 25 horas. */
    public function start(string $day): string
    {
        return (new \DateTimeImmutable($day . ' 00:00:00', $this->zone()))->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function add(string $day, int $n): string
    {
        return (new \DateTimeImmutable($day, new \DateTimeZone('UTC')))->modify(($n >= 0 ? '+' : '') . $n . ' days')->format('Y-m-d');
    }

    public static function count(string $from, string $to): int
    {
        return (int) (new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->format('%r%a') + 1;
    }

    /** @return list<string> */
    public static function between(string $from, string $to): array
    {
        $out = [];
        for ($d = $from; $d <= $to; $d = self::add($d, 1)) {
            $out[] = $d;
        }

        return $out;
    }

    public static function valid(string $day): bool
    {
        return preg_match('/^(\d{4})-(\d\d)-(\d\d)$/D', $day, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
