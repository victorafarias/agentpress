<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

use AgentPress\Plugins\Trial;
use Psr\Log\LoggerInterface;

/** Registro para depuração. Fica nos arquivos do site; não escreva nele dados de visitantes. */
final readonly class Log
{
    /** @internal */
    public function __construct(private LoggerInterface $log, private string $slug, private ?Trial $trial)
    {
    }

    /** @param array<string, mixed> $context */
    public function info(string $message, array $context = []): void
    {
        $this->write('info', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public function error(string $message, array $context = []): void
    {
        $this->write('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    private function write(string $level, string $message, array $context): void
    {
        if ($this->trial?->record('log', ['level' => $level, 'message' => mb_substr($message, 0, 500), 'context' => $context]) !== true) {
            $this->log->log($level, 'Plugin ' . $this->slug . ': ' . $message, $context);
        }
    }
}
