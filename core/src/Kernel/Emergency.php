<?php

declare(strict_types=1);

namespace AgentPress\Kernel;

/**
 * Saída de emergência por FTP: SAFE_MODE desliga os plugins, PAUSE bloqueia os agentes.
 * Usa só arquivos, então funciona com o banco fora do ar.
 */
final readonly class Emergency
{
    public function __construct(private Paths $paths)
    {
    }

    public function safeMode(): bool
    {
        return $this->exists('SAFE_MODE');
    }

    public function paused(): bool
    {
        return $this->exists('PAUSE');
    }

    public function pause(string $who): void
    {
        if (@file_put_contents($this->paths->data . '/PAUSE', $who . "\n") === false) {
            throw new \RuntimeException('Não foi possível criar o arquivo PAUSE em ' . $this->paths->data);
        }
    }

    public function resume(): void
    {
        $this->remove('PAUSE');
    }

    public function pluginsOff(string $who): void
    {
        if (@file_put_contents($this->paths->data . '/SAFE_MODE', $who . "\n") === false) {
            throw new \RuntimeException('Não foi possível criar o arquivo SAFE_MODE em ' . $this->paths->data);
        }
    }

    public function pluginsOn(): void
    {
        $this->remove('SAFE_MODE');
    }

    private function remove(string $name): void
    {
        foreach ([$name, $name . '.txt'] as $f) {
            @unlink($this->paths->data . '/' . $f);
        }
        clearstatcache();
    }

    /** Alguns gerenciadores de arquivos acrescentam .txt ao criar. */
    private function exists(string $name): bool
    {
        clearstatcache(true, $this->paths->data . '/' . $name);

        return is_file($this->paths->data . '/' . $name) || is_file($this->paths->data . '/' . $name . '.txt');
    }
}
