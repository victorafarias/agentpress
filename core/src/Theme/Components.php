<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Content\ObjectStore;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Paths;
use AgentPress\Plugins\Catalog;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/** Catálogo de componentes: os do núcleo (core/…), os do site (site/…) e os de plugins (<plugin>/…). */
final class Components
{
    /** Vale só na prévia do catálogo, no lugar de uma imagem da biblioteca. */
    public const EXAMPLE_IMAGE = 'exemplo';

    /** @var array<string, array<string, mixed>|null> */
    private array $core = [];

    /** @var array<string, array{template: string, css: string}> */
    private array $compiled = [];

    /** @var array<string, array<string, mixed>|null> por pasta, que muda a cada versão do plugin */
    private array $plugins = [];

    public function __construct(private readonly Paths $paths, private readonly ObjectStore $store, private readonly Settings $settings, private readonly Catalog $catalog)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(string $handle): ?array
    {
        if (str_starts_with($handle, 'core/')) {
            return $this->core[$handle] ??= $this->load($this->paths->root . '/themes/base/components/' . basename($handle), $handle, 'core');
        }

        $dir = str_starts_with($handle, 'site/') ? null : $this->catalog->components()[$handle] ?? null;

        return $dir === null ? $this->site($handle) : $this->plugin($handle, $dir);
    }

    /** @return array<string, mixed>|null */
    private function plugin(string $handle, string $dir): ?array
    {
        return $this->plugins[$dir] ??= $this->load($dir, $handle, 'plugin');
    }

    /** @return array<string, mixed>|null */
    private function site(string $handle): ?array
    {
        $c = $this->store->get('component', $handle);

        return $c === null ? null : $c + ['handle' => $handle, 'source' => 'site'];
    }

    /** @return array<string, string> o código do plugin de um componente: ele pode ler campos que o template não cita */
    public function sources(string $handle): array
    {
        $p = $this->catalog->plugins()[explode('/', $handle)[0]] ?? null;
        if ($p === null) {
            return [];
        }
        $out = [];
        foreach (array_keys($p->files) as $f) {
            $out += str_ends_with($f, '.php') ? [$f => (string) @file_get_contents($p->dir . '/' . $f)] : [];
        }

        return $out;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(): array
    {
        $out = [];
        foreach (glob($this->paths->root . '/themes/base/components/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $c = $this->find('core/' . basename($dir));
            if ($c !== null) {
                $out['core/' . basename($dir)] = $c;
            }
        }
        foreach (array_keys($this->store->all('component')) as $h) {
            $c = $this->site($h);
            if ($c !== null) {
                $out[$h] = $c;
            }
        }

        foreach ($this->catalog->components() as $h => $dir) {
            $c = $this->plugin($h, $dir);
            if ($c !== null) {
                $out[$h] ??= $c;
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function load(string $dir, string $handle, string $source): ?array
    {
        $json = @file_get_contents($dir . '/component.json');
        if ($json === false) {
            return null;
        }
        $c = Json::map($json);
        $l = Translator::normalize($this->settings->str('site.locale'));
        foreach (['label', 'description'] as $k) {
            $v = $c[$k] ?? '';
            $c[$k] = is_array($v) ? Data::str($v, $l, Data::str($v, 'en')) : Data::toStr($v);
        }

        return ['handle' => $handle, 'source' => $source, 'template' => (string) @file_get_contents($dir . '/template.twig'), 'css' => (string) @file_get_contents($dir . '/style.css')] + $c;
    }

    /**
     * Preenche os campos de imagem vazios de um exemplo.
     *
     * @param array<string, mixed> $schema
     */
    public static function fillImages(mixed $v, array $schema, string $with): mixed
    {
        if (Data::str($schema, 'kind') === 'media') {
            return $v === null || $v === '' ? $with : $v;
        }
        if (is_array($v)) {
            foreach ($v as $k => $sub) {
                $v[$k] = self::fillImages($sub, is_int($k) ? Data::map($schema, 'items') : Data::map(Data::map($schema, 'properties'), (string) $k), $with);
            }
        }

        return $v;
    }

    /** Identificador curto usado nas classes e atributos do componente. */
    public static function id(string $handle): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($handle)), '-');
    }

    /**
     * Template marcado e CSS isolado.
     *
     * @return array{template: string, css: string}
     *
     * @throws TemplateError
     */
    public function compiled(string $handle): array
    {
        if (!isset($this->compiled[$handle])) {
            $c = $this->find($handle) ?? throw new TemplateError('unknown component "' . $handle . '"');
            $id = self::id($handle);
            // Só um bloco do próprio sistema pode arrumar os blocos de dentro dele, em um arquivo à parte.
            $inside = $c['source'] === 'core' ? (string) @file_get_contents($this->paths->root . '/themes/base/components/' . basename($handle) . '/filhos.css') : '';
            $this->compiled[$handle] = ['template' => CssScope::stamp(Data::str($c, 'template'), $id), 'css' => CssScope::compile(Data::str($c, 'css'), $id, $c['source'] === 'plugin' ? Data::strings($c, 'capabilities') : []) . CssText::withoutComments($inside)];
        }

        return $this->compiled[$handle];
    }

    public function forget(): void
    {
        $this->compiled = [];
    }
}
