<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Http\Context;
use AgentPress\Kernel\Config;
use AgentPress\View\View;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** O que toda tela do painel usa. */
abstract class PanelController
{
    protected Context $ctx;

    protected View $view;

    protected Config $config;

    #[\Symfony\Contracts\Service\Attribute\Required]
    public function setPanel(Context $ctx, View $view, Config $config): void
    {
        $this->ctx = $ctx;
        $this->view = $view;
        $this->config = $config;
    }

    protected function redirect(string $path, string $notice = ''): Response
    {
        return new RedirectResponse($this->config->basePath() . $path . ($notice === '' ? '' : (str_contains($path, '?') ? '&' : '?') . 'ok=' . rawurlencode($notice)), 303);
    }

    /** Destino interno e seguro para "voltar". Nunca sai do painel. */
    protected function back(string $to): string
    {
        $base = $this->config->basePath();
        if ($base !== '' && str_starts_with($to, $base)) {
            $to = substr($to, strlen($base));
        }

        return preg_match('#^/painel(/[A-Za-z0-9/_-]*)?(\?p=[A-Za-z0-9_-]{1,6000})?$#D', $to) === 1 && !str_contains($to, '//') ? $to : '/painel';
    }
}
