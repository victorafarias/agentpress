<?php

declare(strict_types=1);

namespace AgentPress\View;

use AgentPress\Http\Context;
use AgentPress\Http\Csrf;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Settings\Settings;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

final class View
{
    private ?Environment $twig = null;

    public function __construct(
        private readonly Paths $paths,
        private readonly Translator $t,
        private readonly Config $config,
        private readonly Settings $settings,
        private readonly Csrf $csrf,
        private readonly Context $ctx,
        private readonly \AgentPress\Agents\Agents $agents,
        private readonly \AgentPress\Kernel\Emergency $emergency,
    ) {
    }

    /** @param array<string, mixed> $vars */
    public function render(string $template, array $vars = []): string
    {
        if ($this->twig === null) {
            $this->twig = $this->create();
        }

        return $this->twig->render($template, $vars + ['usuario' => $this->ctx->user, 'site' => $this->settings->str('site.name'), 'caminho' => $this->ctx->path]);
    }

    private function create(): Environment
    {
        $twig = TwigFactory::create(
            [$this->paths->root . '/panel/templates'],
            $this->paths->storage('cache/twig-painel'),
            $this->t,
            $this->config->basePath(),
            $this->paths->public,
            $this->csrf->token(...),
            fn (): string => $this->settings->str('site.timezone'),
            $this->config->dev(),
        );
        $twig->addFunction(new \Twig\TwigFunction('agentes_info', fn (): array => ['ativos' => $this->agents->activeCount(), 'pausado' => $this->emergency->paused()]));

        return $twig;
    }

    /** @param array<string, mixed> $vars */
    public function page(string $template, array $vars = [], int $status = 200): Response
    {
        return new Response($this->render($template, $vars), $status, ['Content-Type' => 'text/html; charset=utf-8']);
    }
}
