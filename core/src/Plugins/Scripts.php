<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Kernel\Config;
use AgentPress\Support\Data;
use AgentPress\Theme\PageState;
use AgentPress\Tracking\Tracking;

/**
 * Scripts dos plugins em cada página. Os necessários entram direto; os de estatísticas, marketing e preferências
 * vão marcados e só são carregados pelo navegador de quem aceitou a categoria.
 */
final readonly class Scripts
{
    public const CATEGORIES = ['necessary' => 'necessarios', 'statistics' => 'estatisticas', 'marketing' => 'marketing', 'preferences' => 'preferencias'];
    /** Uma chamada a window.agentpress.track() com o nome do evento escrito nela. */
    private const SENDS = '/\bagentpress\s*\??\.\s*track\s*(?:\?\.\s*)?\(\s*(["\'`])([A-Za-z_][A-Za-z0-9_.-]{0,59})\1/';
    private const DIRECTIVES = ['script' => 'script-src', 'connect' => 'connect-src', 'frame' => 'frame-src', 'image' => 'img-src', 'style' => 'style-src', 'font' => 'font-src'];

    public function __construct(private Catalog $catalog, private Config $config, private Tracking $tracking)
    {
    }

    /** Marcas para o fim da página. As origens externas usadas ficam em $s->origins. */
    public function html(PageState $s, bool $system = false): string
    {
        $out = '';
        foreach ($this->catalog->plugins() as $p) {
            $used = false;
            foreach (Data::maps($p->manifest, 'scripts') as $x) {
                $category = self::CATEGORIES[Data::str($x, 'category')] ?? 'marketing';
                if ($system && $category !== 'necessarios') {
                    // Medição e anúncio não têm o que fazer onde a pessoa entra na conta ou troca a senha.
                    continue;
                }
                $on = Data::str($x, 'on', 'all');
                if ($on !== 'all' && !isset($s->components[$p->slug . '/' . substr($on, strlen('component:'))])) {
                    continue;
                }
                $used = true;
                $src = htmlspecialchars(Data::str($x, 'src') !== '' ? Data::str($x, 'src') : $this->config->basePath() . '/_ap/plugin/' . $p->slug . '/' . rawurlencode($p->version) . '/' . Data::str($x, 'file'));
                $out .= $category === 'necessarios' ? '<script src="' . $src . '" defer></script>' : '<template data-script="' . $src . '" data-categoria="' . $category . '"></template>';
                if (Data::str($x, 'src') !== '') {
                    $s->origins['script-src'][self::origin(Data::str($x, 'src'))] = true;
                }
            }
            if ($used) {
                foreach (self::DIRECTIVES as $k => $directive) {
                    foreach (Data::strings($p->manifest, 'origins.' . $k) as $o) {
                        $s->origins[$directive][self::origin($o)] = true;
                    }
                }
            }
        }

        return $out;
    }

    /**
     * O que roda na página em que um componente está: os arquivos dele, os que o plugin põe em toda página, e os eventos de medição que enviam.
     * Um nome que o arquivo monta na hora só aparece se o plugin o declarar. O conteúdo fica com plugin_read, que pede outra permissão.
     *
     * @return array{scripts: list<array<string, mixed>>, events: list<array{event: string, script: string, declared: bool, received_by: list<string>}>}
     */
    public function of(string $component): array
    {
        [$slug, $name] = explode('/', $component, 2) + ['', ''];
        $p = $this->catalog->plugins()[$slug] ?? null;
        if ($p === null) {
            return ['scripts' => [], 'events' => []];
        }
        $scripts = $events = [];
        foreach (Data::maps($p->manifest, 'scripts') as $x) {
            $on = Data::str($x, 'on', 'all');
            if (!in_array($on, ['all', 'component:' . $name], true)) {
                continue;
            }
            $file = Data::str($x, 'file');
            $code = $file === '' ? '' : (string) @file_get_contents($p->dir . '/' . $file);
            $from = $file === '' ? Data::str($x, 'src') : $file;
            $scripts[] = ($file === '' ? ['src' => $from] : ['file' => $file, 'bytes' => strlen($code), 'version' => $p->version]) + ['category' => Data::str($x, 'category'), 'on' => $on];
            $declared = Data::strings($x, 'events');
            preg_match_all(self::SENDS, $code, $found);
            foreach (array_values(array_unique([...$declared, ...$found[2]])) as $event) {
                $events[] = ['event' => $event, 'script' => $from, 'declared' => in_array($event, $declared, true), 'received_by' => $this->tracking->receiving($event)];
            }
        }

        return ['scripts' => $scripts, 'events' => $events];
    }

    /** @return list<string> os plugins no ar com um script da categoria */
    public function needing(string $category): array
    {
        return array_keys(array_filter($this->catalog->plugins(), static fn (ActivePlugin $p): bool => in_array($category, array_column(Data::maps($p->manifest, 'scripts'), 'category'), true)));
    }

    /** Só o que cabe em uma política de conteúdo: https://dominio, sem caminho. */
    private static function origin(string $url): string
    {
        return preg_match('#^https://(\*\.)?[a-z0-9.-]+#i', $url, $m) === 1 ? $m[0] : 'https://invalid.invalid';
    }
}
