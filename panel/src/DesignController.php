<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Content\ObjectStore;
use AgentPress\Http\Headers;
use AgentPress\Http\Route;
use AgentPress\Site\ComponentPreviewController;
use AgentPress\Support\Data;
use AgentPress\Theme\Components;
use AgentPress\Theme\DesignEditor;
use AgentPress\Theme\Themes;
use Symfony\Component\HttpFoundation\Response;

/** Tema em vigor e catálogo de componentes, com prévia e lista de onde cada um é usado. */
final class DesignController extends PanelController
{
    public function __construct(private readonly Themes $themes, private readonly Components $components, private readonly DesignEditor $editor, private readonly ComponentPreviewController $preview, private readonly ObjectStore $store)
    {
    }

    #[Route('GET', '/painel/aparencia', 'panel', 'viewer')]
    public function index(): Response
    {
        $theme = $this->themes->current();
        $list = [];
        foreach ($this->components->all() as $h => $c) {
            $list[] = ['nome' => $h, 'rotulo' => $c['label'], 'descricao' => $c['description'], 'origem' => $c['source'], 'previa' => $this->preview->url($h), 'usos' => $this->editor->usedIn($h, 6)];
        }
        usort($list, static fn (array $a, array $b): int => [count($b['usos']) > 0, $a['origem'] === 'core', $a['nome']] <=> [count($a['usos']) > 0, $b['origem'] === 'core', $b['nome']]);
        $r = $this->view->page('aparencia.twig', ['tema' => $theme, 'cores' => Data::map($theme, 'color'), 'contrastes' => Themes::measure($theme), 'componentes' => $list, 'modelos' => array_keys($this->store->all('template'))]);
        $r->headers->set('Content-Security-Policy', Headers::PANEL_CSP . "; frame-src 'self'");

        return $r;
    }
}
