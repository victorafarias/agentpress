<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

final readonly class HttpResponse
{
    /** @internal */
    public function __construct(public int $status, public string $body, public string $error = '')
    {
    }

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /** @return array<array-key, mixed> */
    public function json(): array
    {
        $v = json_decode($this->body, true);

        return is_array($v) ? $v : [];
    }
}
