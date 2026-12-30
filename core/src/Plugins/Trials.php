<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Content\ObjectStore;
use AgentPress\Kernel\Paths;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use Symfony\Component\HttpFoundation\Request;

/** Autorizações de ensaio: um arquivo por ensaio, com o nome derivado de um segredo que só o próprio site conhece. */
final class Trials
{
    public const HEADER = 'X-AgentPress-Ensaio';
    private const SECONDS = 300;

    /** Ensaio ou prévia desta requisição. */
    public ?Trial $current = null;

    public function __construct(private readonly Paths $paths, private readonly ObjectStore $store)
    {
    }

    /** @param array<string, int> $versions */
    public function create(array $versions, ?int $changesetId): string
    {
        $this->sweep();
        $raw = Ids::secret();
        file_put_contents($this->file($raw, 'json'), Json::encode(['versions' => (object) $versions, 'changeset' => $changesetId, 'expires' => time() + self::SECONDS]));

        return $raw;
    }

    /** Liga o ensaio se a requisição trouxer uma autorização válida. Falso: trouxe uma que não vale. */
    public function open(Request $r): bool
    {
        $raw = $r->headers->get(self::HEADER);
        if ($raw === null) {
            return true;
        }
        $d = preg_match('/^[A-Za-z0-9_-]{43}$/D', $raw) === 1 ? Json::map(@file_get_contents($this->file($raw, 'json')) ?: '') : [];
        if (Data::int($d, 'expires') < time()) {
            return false;
        }
        $versions = [];
        foreach (Data::map($d, 'versions') as $slug => $id) {
            $versions[$slug] = Data::toInt($id);
        }
        $this->current = new Trial($versions, Data::intOrNull($d, 'changeset'), $this->file($raw, 'jsonl'), $this->file($raw, 'dir'));
        if ($this->current->changesetId !== null) {
            // O ensaio é do pacote inteiro: a versão nova roda com as páginas e o tema que vão ao ar junto com ela.
            $this->store->overlay($this->current->changesetId);
        }

        return true;
    }

    /** @return list<array<string, mixed>> o que foi anotado desde a última leitura */
    public function read(string $raw): array
    {
        $f = $this->file($raw, 'jsonl');
        $out = [];
        foreach (@file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            $out[] = Json::map($line);
        }
        @unlink($f);

        return $out;
    }

    public function close(string $raw): void
    {
        @unlink($this->file($raw, 'json'));
        @unlink($this->file($raw, 'jsonl'));
        $this->removeDir($this->file($raw, 'dir'));
    }

    private function sweep(): void
    {
        foreach (glob($this->paths->storage('plugins/ensaios') . '/*') ?: [] as $f) {
            if ((int) @filemtime($f) < time() - 3600) {
                is_dir($f) ? $this->removeDir($f) : @unlink($f);
            }
        }
    }

    private function removeDir(string $dir): void
    {
        if (is_dir($dir)) {
            foreach ([...(glob($dir . '/*/*') ?: []), ...(glob($dir . '/*') ?: [])] as $f) {
                is_dir($f) ? @rmdir($f) : @unlink($f);
            }
            @rmdir($dir);
        }
    }

    private function file(string $raw, string $ext): string
    {
        return $this->paths->storage('plugins/ensaios') . '/' . hash('sha256', $raw) . '.' . $ext;
    }
}
