<?php

declare(strict_types=1);

namespace AgentPress\Support;

/** Relógio em UTC. Os testes fixam o instante com freeze(). */
final class Clock
{
    private static ?\DateTimeImmutable $frozen = null;

    public static function now(): \DateTimeImmutable
    {
        return self::$frozen ?? new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
    }

    public static function freeze(?string $at): void
    {
        self::$frozen = $at === null ? null : new \DateTimeImmutable($at, new \DateTimeZone('UTC'));
    }

    public static function sql(string $modify = ''): string
    {
        return self::now()->modify($modify === '' ? '+0 seconds' : $modify)->format('Y-m-d H:i:s');
    }

    public static function parse(string $sql): \DateTimeImmutable
    {
        return new \DateTimeImmutable($sql, new \DateTimeZone('UTC'));
    }

    /** Data do banco (UTC) no formato que sai para agentes. */
    public static function iso(mixed $sql): ?string
    {
        return is_string($sql) && $sql !== '' ? self::parse($sql)->format('Y-m-d\TH:i:s\Z') : null;
    }
}
