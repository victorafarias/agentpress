<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Content\ObjectStore;
use AgentPress\Http\Https;
use AgentPress\Kernel\Config;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Data;
use AgentPress\Users\OneTimeTokens;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Prévia: link temporário que mostra o site com um pacote aplicado, sem tocar no que está no ar. */
final class Preview
{
    public const COOKIE = 'ap_previa';
    private const PARAM = 'previa';
    private const HOURS = 24;

    private ?string $token = null;

    public function __construct(private readonly OneTimeTokens $tokens, private readonly Changesets $changesets, private readonly ObjectStore $store, private readonly Config $config)
    {
    }

    /** @return array{url: string, token: string, hours: int} */
    public function issue(Changeset $c, string $path): array
    {
        $raw = $this->tokens->issue('preview', 'panel', $c->id, '+' . self::HOURS . ' hours', ['changeset' => $c->publicId]);

        return ['url' => $this->config->url() . $path . '?' . self::PARAM . '=' . $raw, 'token' => $raw, 'hours' => self::HOURS];
    }

    /** Liga a prévia se a requisição trouxer um link válido. Devolve o pacote em exibição. */
    public function open(Request $r): ?Changeset
    {
        $raw = $r->query->all()[self::PARAM] ?? $r->cookies->get(self::COOKIE);
        $found = is_string($raw) && $raw !== '' ? $this->tokens->find('preview', 'panel', $raw) : null;
        if ($found === null || !is_string($raw)) {
            return null;
        }
        try {
            $c = $this->changesets->find(Data::str($found['payload'], 'changeset'));
        } catch (ToolError) {
            return null;
        }
        if ($c->status !== 'open') {
            return null;
        }
        $this->store->overlay($c->id);
        $this->token = $raw;

        return $c;
    }

    /** Guarda a prévia em um cookie, para a navegação pelo site continuar nela. */
    public function keep(Request $r, Response $s): void
    {
        if ($this->token !== null) {
            $s->headers->setCookie(new Cookie(self::COOKIE, $this->token, 0, $this->config->basePath() . '/', null, Https::secure($r), true, false, Cookie::SAMESITE_LAX));
        }
    }

    public function leave(Request $r, Response $s): void
    {
        $s->headers->clearCookie(self::COOKIE, $this->config->basePath() . '/', null, Https::secure($r), true, Cookie::SAMESITE_LAX);
    }
}
