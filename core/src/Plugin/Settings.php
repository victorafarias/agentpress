<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

/** Valores das configurações declaradas em plugin.json. Quem preenche é o responsável pelo site ou o agente. */
final readonly class Settings
{
    /**
     * @internal
     *
     * @param array<string, mixed> $values
     */
    public function __construct(private array $values)
    {
    }

    public function get(string $name): mixed
    {
        if (!array_key_exists($name, $this->values)) {
            throw new \InvalidArgumentException("setting \"$name\" is not declared in plugin.json (\"settings\")");
        }

        return $this->values[$name];
    }

    public function text(string $name): string
    {
        $v = $this->get($name);

        return is_scalar($v) ? (string) $v : '';
    }
}
