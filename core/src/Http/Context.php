<?php

declare(strict_types=1);

namespace AgentPress\Http;

use AgentPress\Audit\Actor;
use AgentPress\Users\Session;
use AgentPress\Users\User;
use Symfony\Component\HttpFoundation\Request;

/** Dados da requisição atual. Um objeto por requisição, preenchido pelo Kernel. */
final class Context
{
    public Request $request;
    /** Endereço pedido, já sem a subpasta da instalação. */
    public string $path = '/';
    public string $area = 'public';
    public ?User $user = null;
    public ?Session $session = null;

    public function __construct()
    {
        $this->request = new Request();
    }

    public function user(): User
    {
        return $this->user ?? throw new HttpError(403, 'error.forbidden');
    }

    public function session(): Session
    {
        return $this->session ?? throw new HttpError(403, 'error.forbidden');
    }

    public function actor(): Actor
    {
        return $this->user === null ? Actor::anonymous() : Actor::user($this->user->id, $this->user->name);
    }

    public function post(string $name): string
    {
        $v = $this->request->request->all()[$name] ?? null;

        return is_string($v) ? $v : '';
    }

    /** @return list<string> */
    public function postList(string $name): array
    {
        $v = $this->request->request->all()[$name] ?? null;

        return is_array($v) ? array_values(array_filter($v, is_string(...))) : [];
    }

    public function query(string $name): string
    {
        $v = $this->request->query->all()[$name] ?? null;

        return is_string($v) ? $v : '';
    }
}
