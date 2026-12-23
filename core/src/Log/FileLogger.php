<?php

declare(strict_types=1);

namespace AgentPress\Log;

use AgentPress\Kernel\Paths;
use AgentPress\Support\Clock;
use AgentPress\Support\Json;
use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;

/** Uma linha JSON por registro, um arquivo por dia, 14 dias guardados. */
final class FileLogger extends AbstractLogger
{
    private const KEEP_DAYS = 14;
    private const MAX_BYTES = 20_000_000;

    public function __construct(private readonly Paths $paths)
    {
    }

    /** @param mixed[] $context */
    public function log($level, string|\Stringable $message, array $context = []): void
    {
        if ($level === LogLevel::DEBUG || $level === LogLevel::INFO) {
            return;
        }
        $e = $context['exception'] ?? null;
        unset($context['exception']);
        $row = ['em' => Clock::now()->format('Y-m-d\TH:i:s.v\Z'), 'nivel' => is_string($level) ? $level : 'error', 'mensagem' => Redactor::text((string) $message)];
        if ($context !== []) {
            $row['contexto'] = Redactor::data($context, 500);
        }
        if ($e instanceof \Throwable) {
            $row['erro'] = self::describe($e);
        }
        $file = $this->paths->storage('logs') . '/' . Clock::now()->format('Y-m-d') . '.log';
        $new = !is_file($file);
        if ($new || (int) @filesize($file) < self::MAX_BYTES) {
            @file_put_contents($file, Json::encode($row, JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX);
        }
        if ($new) {
            $this->rotate();
        }
    }

    /** @return array<string, mixed> */
    private static function describe(\Throwable $e): array
    {
        $trace = [];
        foreach (array_slice($e->getTrace(), 0, 15) as $f) {
            // Sem argumentos: podem conter senhas.
            $trace[] = ($f['class'] ?? '') . ($f['type'] ?? '') . $f['function'] . ' ' . basename($f['file'] ?? '?') . ':' . ($f['line'] ?? 0);
        }
        $out = ['classe' => $e::class, 'mensagem' => Redactor::text($e->getMessage()), 'em' => $e->getFile() . ':' . $e->getLine(), 'pilha' => $trace];
        if ($e->getPrevious() !== null) {
            $out['causa'] = Redactor::text($e->getPrevious()->getMessage());
        }

        return $out;
    }

    private function rotate(): void
    {
        $limit = Clock::now()->modify('-' . self::KEEP_DAYS . ' days')->format('Y-m-d');
        foreach (glob($this->paths->storage('logs') . '/*.log') ?: [] as $f) {
            if (basename($f, '.log') < $limit) {
                @unlink($f);
            }
        }
    }
}
