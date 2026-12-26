<?php

declare(strict_types=1);

namespace AgentPress\Http;

/**
 * O aparelho de quem visita, pelo que o navegador declara. Serve para escolher um destino, nunca para proteger algo.
 * O iPad se apresenta como um Mac desde o iPadOS 13: chega aqui como computador.
 */
final class Device
{
    /** O que uma regra pode pedir. "mobile" vale também para os dois primeiros. */
    public const MATCHES = ['android', 'ios', 'mobile', 'desktop'];
    /** Os casos que existem de verdade: "mobile" sozinho é o celular que não é Android nem iPhone. */
    public const KINDS = ['android', 'ios', 'mobile', 'desktop'];

    public static function of(string $userAgent): string
    {
        return match (true) {
            // O Windows Phone citava Android e iPhone no próprio nome.
            preg_match('/Windows Phone|IEMobile/i', $userAgent) === 1 => 'mobile',
            preg_match('/iPhone|iPad|iPod/i', $userAgent) === 1 => 'ios',
            preg_match('/Android/i', $userAgent) === 1 => 'android',
            preg_match('/Mobi|BlackBerry|BB10|Opera Mini|webOS|KAIOS/i', $userAgent) === 1 => 'mobile',
            default => 'desktop',
        };
    }

    public static function matches(string $wanted, string $kind): bool
    {
        return $wanted === $kind || ($wanted === 'mobile' && in_array($kind, ['android', 'ios'], true));
    }
}
