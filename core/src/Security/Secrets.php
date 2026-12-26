<?php

declare(strict_types=1);

namespace AgentPress\Security;

use AgentPress\Log\Redactor;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;

/**
 * Chaves de outros sistemas, dadas pelo proprietário no painel ou no ambiente do servidor. Um agente vê só os nomes e as
 * cita como {secret:NOME}: o valor nunca passa por ele, por um pacote de mudanças ou pelo histórico.
 */
final readonly class Secrets
{
    private const STORED = 'secrets';
    private const PURPOSE = 'segredos';
    private const ENV = 'AGENTPRESS_SECRET_';

    public function __construct(private Settings $settings, private Crypto $crypto)
    {
    }

    public static function validName(string $name): bool
    {
        return preg_match('/^[A-Z][A-Z0-9_]{1,39}$/D', $name) === 1;
    }

    /** @return array<string, bool> nome => foi definido no painel (e não no ambiente do servidor) */
    public function names(): array
    {
        $out = array_fill_keys(array_keys($this->stored()), true);
        $out += array_map(static fn (string $v): bool => false, self::environment());
        ksort($out);

        return $out;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->names());
    }

    /** O valor, já registrado para nunca aparecer em log. Null se não existe ou se a chave do site mudou. */
    public function get(string $name): ?string
    {
        $stored = $this->stored()[$name] ?? null;
        $v = $stored !== null ? $this->crypto->decrypt((string) base64_decode(Data::toStr($stored), true), self::PURPOSE) : (self::environment()[$name] ?? null);
        if ($v !== null) {
            Redactor::register($v);
        }

        return $v;
    }

    public function set(string $name, #[\SensitiveParameter] string $value): void
    {
        Redactor::register($value);
        $this->settings->setInternal(self::STORED, [$name => base64_encode($this->crypto->encrypt($value, self::PURPOSE))] + $this->stored());
    }

    public function delete(string $name): void
    {
        $this->settings->setInternal(self::STORED, (object) array_diff_key($this->stored(), [$name => true]));
    }

    /** @return array<string, string> */
    private static function environment(): array
    {
        $out = [];
        foreach ([...getenv(), ...$_SERVER] as $k => $v) {
            // O Apache acrescenta REDIRECT_ às variáveis quando reescreve o endereço.
            if (is_string($v) && $v !== '' && preg_match('/^(?:REDIRECT_)?' . self::ENV . '([A-Z][A-Z0-9_]{1,39})$/D', (string) $k, $m) === 1) {
                $out[$m[1]] = $v;
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function stored(): array
    {
        return Data::toMap($this->settings->internal(self::STORED));
    }
}
