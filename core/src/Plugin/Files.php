<?php

declare(strict_types=1);

namespace AgentPress\Plugin;

/** Arquivos próprios do plugin, fora do alcance do navegador. A pasta do código não aceita escrita. */
final readonly class Files
{
    private const MAX = 10_000_000;

    /** @internal */
    public function __construct(private string $dir)
    {
    }

    public function put(string $name, string $content): void
    {
        if (strlen($content) > self::MAX) {
            throw new \InvalidArgumentException('files: at most 10 MB per file');
        }
        $f = $this->path($name);
        if (!is_dir(dirname($f)) && !@mkdir(dirname($f), 0o750, true) && !is_dir(dirname($f))) {
            throw new \RuntimeException('files: could not create the folder');
        }
        $tmp = $f . '.' . bin2hex(random_bytes(4));
        if (@file_put_contents($tmp, $content) !== strlen($content) || !@rename($tmp, $f)) {
            @unlink($tmp);
            throw new \RuntimeException("files: could not write \"$name\"");
        }
    }

    public function get(string $name): ?string
    {
        $f = $this->path($name);
        $s = is_file($f) ? @file_get_contents($f) : false;

        return $s === false ? null : $s;
    }

    public function delete(string $name): void
    {
        @unlink($this->path($name));
    }

    /** @return list<string> */
    public function list(string $folder = ''): array
    {
        $base = $folder === '' ? $this->dir : $this->path($folder);
        $out = array_map(basename(...), array_filter(glob($base . '/*') ?: [], is_file(...)));
        sort($out);

        return $out;
    }

    private function path(string $name): string
    {
        // Sem extensão executável: a pasta fica fora do site, mas uma hospedagem mal configurada não pode transformar isso em porta.
        if (preg_match('#^[a-z0-9][a-z0-9_-]{0,60}(/[a-z0-9][a-z0-9_-]{0,60}){0,2}(\.(json|txt|csv|xml|ics|pdf|png|jpg|webp))?$#D', $name) !== 1) {
            throw new \InvalidArgumentException("files: \"$name\" is not a valid name. Use lowercase letters, numbers, - and _, with json, txt, csv, xml, ics, pdf, png, jpg or webp");
        }

        return $this->dir . '/' . $name;
    }
}
