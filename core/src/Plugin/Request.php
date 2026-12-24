<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

/** O pedido que chegou a uma rota do plugin. */
final readonly class Request
{
    /**
     * @internal
     *
     * @param array<string, string> $params
     * @param array<string, mixed> $query
     * @param array<string, mixed> $data
     * @param array<string, string> $headers
     * @param array{id: string, name: string, email: string, groups: list<string>}|null $member
     */
    public function __construct(
        public string $method,
        public string $path,
        public array $params,
        private array $query,
        private array $data,
        private array $headers,
        private string $body,
        private string $ip,
        private ?array $member,
    ) {
    }

    public function query(string $name, string $default = ''): string
    {
        return self::text($this->query[$name] ?? null, $default);
    }

    public function input(string $name, string $default = ''): string
    {
        return self::text($this->data[$name] ?? null, $default);
    }

    /** @return array<string, mixed> */
    public function data(): array
    {
        return $this->data;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    public function ip(): string
    {
        return $this->ip;
    }

    /** @return array{id: string, name: string, email: string, groups: list<string>}|null */
    public function member(): ?array
    {
        return $this->member;
    }

    public function wantsJson(): bool
    {
        return str_contains($this->header('accept'), 'application/json');
    }

    private static function text(mixed $v, string $default): string
    {
        return is_scalar($v) ? trim((string) $v) : $default;
    }
}
