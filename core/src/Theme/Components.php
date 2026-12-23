<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Content\ObjectStore;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Paths;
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

    /** @var array<string, array<string, mixed>> */
    private array $plugins = [];

    public function __construct(private readonly Paths $paths, private readonly ObjectStore $store, private readonly Settings $settings)
    {
    }

    /** @return array<string, mixed>|null */
    public function find(string $handle): ?array
    {
        if (str_starts_with($handle, 'core/')) {
            return $this->core[$handle] ??= $this->load($this->paths->root . '/themes/base/components/' . basename($handle), $handle, 'core');
        }

        return $this->plugins[$handle] ?? $this->site($handle);
    }

    /** @return array<string, mixed>|null */
    private function site(string $handle): ?array
    {
        $c = $this->store->get('component', $handle);

        return $c === null ? null : $c + ['handle' => $handle, 'source' => 'site'];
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

        return $out + $this->plugins;
    }

    /** Componente de plugin, lido da pasta dele. */
    public function register(string $handle, string $dir): void
    {
        $c = $this->load($dir, $handle, 'plugin');
        if ($c !== null) {
            $this->plugins[$handle] = $c;
        }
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
            $this->compiled[$handle] = ['template' => CssScope::stamp(Data::str($c, 'template'), $id), 'css' => CssScope::compile(Data::str($c, 'css'), $id)];
        }

        return $this->compiled[$handle];
    }

    public function forget(): void
    {
        $this->compiled = [];
    }
}
