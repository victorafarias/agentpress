<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Http\Route;
use Symfony\Component\HttpFoundation\Response;

final class OverviewController extends PanelController
{
    #[Route('GET', '/painel', 'panel', 'viewer')]
    public function home(): Response
    {
        return $this->view->page('visao.twig');
    }

    #[Route('GET', '/painel/{secao}', 'panel', 'viewer')]
    public function section(string $secao): Response
    {
        $s = ['audiencia' => 'audience', 'velocidade' => 'speed', 'conteudo' => 'content', 'aparencia' => 'design', 'plugins' => 'plugins', 'pessoas' => 'people', 'historico' => 'history'][$secao]
            ?? throw new \AgentPress\Http\HttpError(404, 'error.not_found');

        return $this->view->page('vazia.twig', ['secao' => $s]);
    }
}
