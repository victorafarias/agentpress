<?php

declare(strict_types=1);

namespace AgentPress\Members;

use AgentPress\Kernel\Config;
use AgentPress\Settings\Settings;

/** Endereços da área de membros, no idioma do site. Os dois idiomas funcionam sempre. */
final readonly class MemberUrls
{
    private const PATHS = [
        'login' => ['membro/entrar', 'member/login'], 'logout' => ['membro/sair', 'member/logout'], 'register' => ['membro/cadastro', 'member/register'], 'forgot' => ['membro/esqueci', 'member/forgot'],
        'reset' => ['membro/senha', 'member/password'], 'verify' => ['membro/confirmar', 'member/verify'], 'account' => ['membro/conta', 'member/account'],
    ];

    public function __construct(private Config $config, private Settings $settings)
    {
    }

    public function path(string $name, string $extra = ''): string
    {
        return '/_ap/' . self::PATHS[$name][$this->settings->str('site.locale') === 'en' ? 1 : 0] . ($extra === '' ? '' : '/' . $extra);
    }

    /** Para links dentro das páginas. */
    public function href(string $name, string $extra = ''): string
    {
        return $this->config->basePath() . $this->path($name, $extra);
    }

    /** Para e-mails. */
    public function absolute(string $name, string $extra = ''): string
    {
        return $this->config->url() . $this->path($name, $extra);
    }
}
