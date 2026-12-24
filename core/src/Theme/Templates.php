<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Content\ObjectStore;
use AgentPress\Kernel\Paths;
use AgentPress\Support\Data;

/**
 * Modelos de página. Um modelo do site substitui o do tema base de mesmo nome.
 * Nomes: layout, page, post, entry, archive, search, not_found, gate (conteúdo restrito), system (formulários e área de membros) e as variações entry:<tipo> e archive:<tipo>.
 */
final readonly class Templates
{
    public const BASE = ['layout', 'page', 'post', 'entry', 'archive', 'search', 'not_found', 'gate', 'system'];

    public function __construct(private Paths $paths, private ObjectStore $store)
    {
    }

    /**
     * O primeiro modelo que existir entre os nomes dados.
     *
     * @param list<string> $names
     *
     * @return array{name: string, template: string, css: string, id: string, core: bool}
     */
    public function pick(array $names): array
    {
        foreach ($names as $n) {
            $t = $this->store->get('template', $n);
            if ($t !== null) {
                $id = 't-' . Components::id($n);

                return ['name' => $n, 'template' => CssScope::stamp(Data::str($t, 'template'), $id), 'css' => CssScope::compile(Data::str($t, 'css'), $id), 'id' => $id, 'core' => false];
            }
            $base = $this->base($n);
            if ($base !== null) {
                return ['name' => $n, 'template' => $base, 'css' => '', 'id' => 't-' . $n, 'core' => true];
            }
        }

        throw new \LogicException('Modelo base ausente: ' . implode(', ', $names));
    }

    public function base(string $name): ?string
    {
        if (!in_array($name, self::BASE, true)) {
            return null;
        }
        $s = @file_get_contents($this->paths->root . '/themes/base/templates/' . $name . '.twig');

        return $s === false ? null : $s;
    }

    public static function validName(string $name): bool
    {
        return in_array($name, self::BASE, true) || preg_match('/^((entry|archive):[a-z][a-z0-9_]{1,39}|custom-[a-z0-9-]{1,40})$/D', $name) === 1;
    }
}
