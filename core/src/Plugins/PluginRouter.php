<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Http\HttpError;
use AgentPress\Http\Https;
use AgentPress\Http\SameOrigin;
use AgentPress\Kernel\Config;
use AgentPress\Members\Members;
use AgentPress\Plugin\PluginError;
use AgentPress\Plugin\Request as PluginRequest;
use AgentPress\Plugin\Response as PluginResponse;
use AgentPress\Site\Document;
use AgentPress\Site\Preview;
use AgentPress\Support\Data;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Liga as rotas dos plugins ao endereço pedido, com as mesmas proteções das rotas do sistema. */
final readonly class PluginRouter
{
    private const MAX_BODY = 5_000_000;

    public function __construct(private Host $host, private Document $document, private Members $members, private Preview $preview, private Config $config)
    {
    }

    public function dispatch(Request $r, string $path): ?Response
    {
        // Antes de carregar: na prévia de um pacote, vale a versão que está nele.
        $changeset = $this->preview->open($r);
        $m = $this->host->match($r->getMethod(), $path);
        if ($m === null) {
            return null;
        }
        if ($m === false) {
            if (in_array($r->getMethod(), ['GET', 'HEAD'], true)) {
                // O plugin só recebe envios aqui. A página que tem o formulário costuma ficar no mesmo endereço.
                return null;
            }
            throw new HttpError(405, 'error.method');
        }
        if (!$r->isMethodSafe() && !$m['route']['cross_site'] && !SameOrigin::ok($r, false)) {
            throw new HttpError(403, 'error.forbidden');
        }
        $viewer = $this->members->viewer($r);
        $request = $this->request($r, $path, $m['params']);
        try {
            $out = $this->host->respond($m['plugin'], $m['route'], $request);
        } catch (PluginError $e) {
            $out = $request->wantsJson() ? PluginResponse::form($request, false, $e->getMessage()) : PluginResponse::page($e->getMessage(), '', $e->status);
        } catch (PluginFailure $e) {
            if ($e->action !== 'logged' && $r->isMethodSafe()) {
                // A versão que falhou já saiu do ar: o mesmo endereço, pedido de novo, é atendido pela anterior.
                return new RedirectResponse($r->getRequestUri(), 302, ['Cache-Control' => 'no-store']);
            }
            throw new HttpError(500, 'error.plugin');
        }
        $res = $this->response($out, $viewer);
        if ($changeset !== null || $m['plugin']->trial) {
            $res->headers->set('X-Robots-Tag', 'noindex');
        }

        return $res;
    }

    /** @param array<string, mixed>|null $viewer */
    private function response(PluginResponse $o, ?array $viewer): Response
    {
        if ($o->title !== null) {
            $res = $this->document->system($o->title, '', static fn (): string => $o->body, $viewer, $o->status);
        } else {
            $res = new Response($o->body, $o->status, ['Cache-Control' => 'no-store, private', 'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'self'"]);
        }
        foreach ($o->headers as $k => $v) {
            $res->headers->set($k, $k === 'Location' && str_starts_with($v, '/') && !str_starts_with($v, '//') ? $this->config->basePath() . $v : $v);
        }

        return $res;
    }

    /** @param array<string, string> $params */
    private function request(Request $r, string $path, array $params): PluginRequest
    {
        $body = (string) stream_get_contents($r->getContent(true), self::MAX_BODY + 1);
        if (strlen($body) > self::MAX_BODY) {
            throw new HttpError(413, 'error.too_big');
        }
        $json = str_contains((string) $r->headers->get('Content-Type'), 'json') ? json_decode($body, true) : null;
        $headers = [];
        foreach ($r->headers->all() as $k => $v) {
            // O cookie traz a sessão de membros e da equipe, e a autorização de ensaio é do sistema: não são assunto de plugin.
            if ($k !== 'cookie' && $k !== strtolower(Trials::HEADER)) {
                $headers[(string) $k] = (string) ($v[0] ?? '');
            }
        }
        $m = $this->members->current($r);
        $viewer = $m === null ? null : $this->members->viewer($r);

        return new PluginRequest(
            $r->getMethod(),
            $path,
            array_map(rawurldecode(...), $params),
            Data::toMap($r->query->all()),
            Data::toMap(is_array($json) ? $json : $r->request->all()),
            $headers,
            $body,
            Https::ip($r),
            $m === null || $viewer === null ? null : ['id' => $m->publicId, 'name' => $m->name, 'email' => $m->email, 'groups' => $viewer['groups']],
        );
    }
}
