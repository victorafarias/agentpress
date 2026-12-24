<?php

declare(strict_types=1);

namespace AgentPress\Update;

use AgentPress\Kernel\Paths;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * Chaves públicas em que o site confia. A principal assina as versões. A de reserva só autoriza trocar a principal,
 * se ela vazar ou se perder. As duas vêm no pacote; uma troca aceita fica guardada, e a chave antiga não vale mais.
 */
final readonly class Keys
{
    /** O texto antes do conteúdo separa os usos: a assinatura de uma versão não serve como troca de chave. */
    public const RELEASE = "agentpress-release-v1\n";
    public const CHANGE = "agentpress-key-change-v1\n";

    public function __construct(private Paths $paths, private Settings $settings)
    {
    }

    /** @return array{serial: int, main: string, reserve: string} chaves em base64 */
    public function trusted(): array
    {
        $built = self::read(Data::map(Json::map(@file_get_contents($this->paths->root . '/core/release.json') ?: ''), 'keys'));
        $stored = self::read(Data::toMap($this->settings->internal('release_keys')));

        return $stored['serial'] > $built['serial'] && $built['main'] !== '' ? $stored : $built;
    }

    public function configured(): bool
    {
        return $this->trusted()['main'] !== '';
    }

    /**
     * Aplica, em ordem, as trocas que ainda não conhece. Cada uma precisa da assinatura da reserva que vale naquele momento.
     *
     * @param list<array<string, mixed>> $changes
     */
    public function apply(array $changes): void
    {
        $now = $this->trusted();
        $before = $now['serial'];
        foreach ($changes as $c) {
            $text = self::open($c, self::CHANGE, $now['reserve']);
            $new = $text === null ? null : self::read(Json::map($text));
            if ($new === null || $new['serial'] !== $now['serial'] + 1 || $new['main'] === '' || $new['reserve'] === '') {
                // Troca antiga, já aplicada, ou assinada por outra pessoa: não muda nada.
                continue;
            }
            $now = $new;
        }
        if ($now['serial'] > $before) {
            $this->settings->setInternal('release_keys', $now);
        }
    }

    /**
     * Confere uma assinatura e devolve o texto assinado, ou null.
     *
     * @param array<string, mixed> $signed content, key e signature
     */
    public static function open(array $signed, string $use, string $publicKey): ?string
    {
        $key = base64_decode($publicKey, true);
        $text = base64_decode(Data::str($signed, 'content'), true);
        $signature = base64_decode(Data::str($signed, 'signature'), true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES || $text === false || $signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            return null;
        }

        return sodium_crypto_sign_verify_detached($signature, $use . $text, $key) ? $text : null;
    }

    /**
     * @param array<string, mixed> $k
     *
     * @return array{serial: int, main: string, reserve: string}
     */
    private static function read(array $k): array
    {
        return ['serial' => Data::int($k, 'serial'), 'main' => Data::str($k, 'main'), 'reserve' => Data::str($k, 'reserve')];
    }
}
