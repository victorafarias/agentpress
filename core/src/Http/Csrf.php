<?php

declare(strict_types=1);

namespace AgentPress\Http;

use AgentPress\Security\Crypto;
use AgentPress\Support\Ids;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Response;

/** Token por formulário, amarrado à sessão. Antes do login, a um cookie aleatório próprio. */
final class Csrf
{
    private ?string $anon = null;

    private bool $newAnon = false;

    public function __construct(private readonly Crypto $crypto, private readonly Context $ctx)
    {
    }

    public function token(): string
    {
        return $this->crypto->sign($this->subject(), 'csrf');
    }

    public function check(): void
    {
        $sent = $this->ctx->post('_csrf');
        if ($sent === '' || !$this->crypto->verify($this->subject(), $sent, 'csrf')) {
            throw new HttpError(419, 'error.csrf');
        }
    }

    public function attach(Response $r): void
    {
        if ($this->newAnon && $this->anon !== null) {
            $r->headers->setCookie(Cookie::create('ap_form', $this->anon, 0, '/', null, Https::secure($this->ctx->request), true, false, Cookie::SAMESITE_STRICT));
        }
    }

    private function subject(): string
    {
        if ($this->ctx->session !== null) {
            return 's' . bin2hex($this->ctx->session->idHash);
        }
        if ($this->anon === null) {
            $c = $this->ctx->request->cookies->get('ap_form');
            $this->newAnon = !is_string($c) || strlen($c) !== 43;
            $this->anon = is_string($c) && !$this->newAnon ? $c : Ids::secret();
        }

        return 'a' . $this->anon;
    }
}
