<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Kernel\Config;
use AgentPress\Settings\Settings;
use Symfony\Component\HttpFoundation\Request;

/** Quem está vendo o site e o que essa pessoa pode abrir. */
final readonly class Access
{
    public function __construct(private Config $config, private Settings $settings)
    {
    }

    /** @return array<string, mixed>|null membro conectado */
    public function viewer(Request $r): ?array
    {
        return null;
    }

    /**
     * @param array<string, mixed>|null $viewer
     * @param list<string> $groups
     */
    public function allows(?array $viewer, array $groups): bool
    {
        return false;
    }

    public function loginUrl(string $path): string
    {
        return $this->config->basePath() . ($this->settings->str('site.locale') === 'en' ? '/_ap/member/login' : '/_ap/membro/entrar') . '?para=' . rawurlencode($path);
    }
}
