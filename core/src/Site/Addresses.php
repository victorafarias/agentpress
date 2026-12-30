<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Content\Projector;
use AgentPress\Content\Types;
use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Text;

/**
 * Põe na forma oficial os endereços que alguém escreveu: sem isso, cada clique neles passaria por um redirecionamento.
 * Só muda o que é página deste site. No mesmo domínio pode haver uma loja ou um aplicativo, com as regras deles.
 */
final readonly class Addresses
{
    private const LINKS = '~<a\b[^>]*?\shref=(["\'])\K(?:/|https?://)[^"\']*(?=\1)~i';

    public function __construct(private Db $db, private Types $types, private Settings $settings, private Config $config)
    {
    }

    /** Link para um caminho deste site, contado da página inicial, ou para um endereço completo. */
    public function link(string $href): string
    {
        $link = str_starts_with($href, '/') && !str_starts_with($href, '//') ? $this->config->basePath() . $href : $href;

        return $this->official([$link])[$link] ?? $link;
    }

    /** Os links de uma página pronta. */
    public function html(string $html): string
    {
        $official = preg_match_all(self::LINKS, $html, $m) > 0 ? $this->official(array_values(array_unique($m[0]))) : [];

        return $official === [] ? $html : preg_replace_callback(self::LINKS, static fn (array $m): string => $official[$m[0]] ?? $m[0], $html) ?? $html;
    }

    /**
     * @param list<string> $links
     *
     * @return array<string, string> só os que mudam
     */
    private function official(array $links): array
    {
        $out = $paths = [];
        foreach ($links as $link) {
            $before = str_starts_with($link, $this->config->url() . '/') ? $this->config->url() : $this->config->basePath();
            if (!str_starts_with($link, $before . '/')) {
                continue;
            }
            $at = substr($link, strlen($before));
            $end = strcspn($at, '?#');
            $path = Text::path(substr($at, 0, $end));
            $official = $before . Text::address($path) . substr($at, $end);
            if ($official !== $link && Text::validPath($path)) {
                $out[$link] = $official;
                $paths[$link] = $path;
            }
        }
        $pages = $this->pages(array_values(array_unique($paths)));

        return array_filter($out, static fn (string $link): bool => isset($pages[$paths[$link]]), ARRAY_FILTER_USE_KEY);
    }

    /**
     * @param list<string> $paths
     *
     * @return array<string, true> os que são uma página, uma listagem ou a busca
     */
    private function pages(array $paths): array
    {
        $listings = [$this->settings->str('site.locale') === 'en' ? '/search' : '/busca'];
        foreach ($this->types->all() as $t) {
            if (($t['archive'] ?? false) === true && Data::str($t, 'archive_path') !== '') {
                $listings[] = Data::str($t, 'archive_path');
            }
        }
        $pageless = $this->types->pageless();
        $out = [];
        foreach ($paths as $p) {
            foreach ($listings as $l) {
                if ($p === $l || str_starts_with($p, $l . '/')) {
                    $out[$p] = true;
                }
            }
        }
        foreach (array_chunk(array_values(array_filter($paths, static fn (string $p): bool => !isset($out[$p]))), 200) as $some) {
            foreach ($this->db->rows('SELECT path, type_handle FROM {entries} WHERE path_hash IN (' . implode(',', array_fill(0, count($some), '?')) . ')', array_map(Projector::pathHash(...), $some)) as $r) {
                if (!in_array($r['type_handle'], $pageless, true)) {
                    $out[Data::str($r, 'path')] = true;
                }
            }
        }

        return $out;
    }
}
