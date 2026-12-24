<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Kernel\Config;
use AgentPress\Support\Data;
use AgentPress\Theme\PageState;

/**
 * Scripts dos plugins em cada página. Os necessários entram direto; os de estatísticas e marketing
 * vão marcados e só são carregados pelo navegador de quem aceitou a categoria.
 */
final readonly class Scripts
{
    public const CATEGORIES = ['necessary' => 'necessarios', 'statistics' => 'estatisticas', 'marketing' => 'marketing'];
    private const DIRECTIVES = ['script' => 'script-src', 'connect' => 'connect-src', 'frame' => 'frame-src', 'image' => 'img-src', 'style' => 'style-src', 'font' => 'font-src'];

    public function __construct(private Catalog $catalog, private Config $config)
    {
    }

    /** Marcas para o fim da página. As origens externas usadas ficam em $s->origins. */
    public function html(PageState $s): string
    {
        $out = '';
        foreach ($this->catalog->plugins() as $p) {
            $used = false;
            foreach (Data::maps($p->manifest, 'scripts') as $x) {
                $on = Data::str($x, 'on', 'all');
                if ($on !== 'all' && !isset($s->components[$p->slug . '/' . substr($on, strlen('component:'))])) {
                    continue;
                }
                $used = true;
                $src = htmlspecialchars(Data::str($x, 'src') !== '' ? Data::str($x, 'src') : $this->config->basePath() . '/_ap/plugin/' . $p->slug . '/' . rawurlencode($p->version) . '/' . Data::str($x, 'file'));
                $category = self::CATEGORIES[Data::str($x, 'category')] ?? 'marketing';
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

    /** Só o que cabe em uma política de conteúdo: https://dominio, sem caminho. */
    private static function origin(string $url): string
    {
        return preg_match('#^https://(\*\.)?[a-z0-9.-]+#i', $url, $m) === 1 ? $m[0] : 'https://invalid.invalid';
    }
}
