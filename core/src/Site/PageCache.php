<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Kernel\Paths;
use AgentPress\Support\Json;

/**
 * Páginas prontas em arquivo. Cada página anota de que objetos depende (etiquetas), e publicar apaga
 * só as páginas das etiquetas afetadas. Quem lê os arquivos é PageCacheReader, antes de carregar o núcleo.
 */
final readonly class PageCache
{
    private const TTL = 86_400;

    public function __construct(private Paths $paths, private Isolation $isolation)
    {
    }

    /** Número que muda a cada limpeza. Lido antes de montar a página e conferido ao gravar. */
    public function generation(): int
    {
        return (int) @file_get_contents($this->dir() . '/geracao');
    }

    /**
     * Guarda a página. Se houve uma limpeza enquanto ela era montada, o resultado já pode estar velho e não é gravado.
     * O que uma prévia ou um ensaio montou nunca é gravado, venha de onde vier o pedido: a conferência fica aqui, na porta do cache.
     *
     * @param array<string, string> $headers
     * @param list<string> $tags
     */
    public function put(string $host, string $uri, int $status, array $headers, string $body, array $tags, int $generation): bool
    {
        $key = PageCacheReader::key($host, $uri);
        if ($key === null || $this->isolation->active()) {
            return false;
        }

        return $this->locked(function () use ($key, $status, $headers, $body, $tags, $generation): bool {
            if ($this->generation() !== $generation) {
                return false;
            }
            $file = PageCacheReader::file($this->dir(), $key);
            $meta = Json::encode(['status' => $status, 'cabecalhos' => (object) $headers, 'etag' => 'W/"' . substr(hash('sha256', $body), 0, 24) . '"', 'expira' => time() + self::TTL]);
            foreach (array_unique($tags) as $t) {
                @file_put_contents($this->index($t), $key . "\n", FILE_APPEND);
            }
            $this->write($file, $meta . "\n" . $body);

            return true;
        });
    }

    /** @param list<string> $tags */
    public function purge(array $tags): int
    {
        return $this->locked(function () use ($tags): int {
            $this->write($this->dir() . '/geracao', (string) ($this->generation() + 1));
            $n = 0;
            foreach (array_unique($tags) as $t) {
                $index = $this->index($t);
                foreach (array_unique(@file($index, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) as $key) {
                    $n += (int) @unlink(PageCacheReader::file($this->dir(), $key));
                }
                @unlink($index);
            }

            return $n;
        });
    }

    public function clear(): void
    {
        $this->locked(function (): void {
            $this->write($this->dir() . '/geracao', (string) ($this->generation() + 1));
            foreach (glob($this->dir() . '/??/*.html') ?: [] as $f) {
                @unlink($f);
            }
            foreach (glob($this->dir() . '/etiquetas/*') ?: [] as $f) {
                @unlink($f);
            }
        });
    }

    /** Remove o que venceu. */
    public function sweep(): void
    {
        foreach (glob($this->dir() . '/??/*.html') ?: [] as $f) {
            if ((int) @filemtime($f) < time() - self::TTL) {
                @unlink($f);
            }
        }
    }

    public function count(): int
    {
        return count(glob($this->dir() . '/??/*.html') ?: []);
    }

    private function dir(): string
    {
        return $this->paths->storage('paginas');
    }

    private function index(string $tag): string
    {
        return $this->paths->storage('paginas/etiquetas') . '/' . substr(hash('sha256', $tag), 0, 32);
    }

    private function write(string $file, string $body): void
    {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0o750, true);
        }
        $tmp = $file . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $body) === strlen($body)) {
            @rename($tmp, $file);
        } else {
            @unlink($tmp);
        }
    }

    /**
     * @template T
     *
     * @param \Closure(): T $fn
     *
     * @return T
     */
    private function locked(\Closure $fn): mixed
    {
        $h = @fopen($this->dir() . '/trava', 'c');
        if ($h === false) {
            return $fn();
        }
        try {
            flock($h, LOCK_EX);

            return $fn();
        } finally {
            flock($h, LOCK_UN);
            fclose($h);
        }
    }
}
