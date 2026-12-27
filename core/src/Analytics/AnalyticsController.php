<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Http\Context;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\Http\SameOrigin;
use AgentPress\Security\RateLimiter;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Endereços que o site do visitante chama: decisão sobre cookies e coleta. */
final readonly class AnalyticsController
{
    private const MAX_BODY = 4096;

    public function __construct(private Context $ctx, private Consent $consent, private Collector $collector, private RateLimiter $limits)
    {
    }

    #[Route('POST', '/_ap/consentimento', csrf: false)]
    public function consent(): Response
    {
        $r = $this->ctx->request;
        $res = self::quiet();
        $in = $this->body($r);
        $action = Data::str($in, 'acao');
        if (!in_array($action, ['accept_all', 'reject_all', 'custom', 'withdraw'], true)) {
            return $res->setStatusCode(400);
        }
        if ($this->limits->hit('consentimento', Https::ip($r), 30, 600) > 0) {
            return $res->setStatusCode(429);
        }
        $this->consent->decide($r, $res, $action, Data::bool($in, 'estatisticas'), Data::bool($in, 'marketing'), Data::str($in, 'id'), Data::bool($in, 'preferencias'));

        return $res;
    }

    /** Responde sempre igual: quem manda lixo não descobre por que foi descartado. */
    #[Route('POST', '/_ap/coletar', csrf: false)]
    public function collect(): Response
    {
        $res = self::quiet();
        $in = $this->body($this->ctx->request);
        if ($in !== []) {
            $this->collector->receive($this->ctx->request, $res, $in);
        }

        return $res;
    }

    /** @return array<string, mixed> */
    private function body(Request $r): array
    {
        if (!SameOrigin::ok($r) || (int) $r->headers->get('Content-Length') > self::MAX_BODY) {
            return [];
        }
        $body = $r->getContent();

        return strlen($body) > self::MAX_BODY ? [] : Json::map($body);
    }

    private static function quiet(): Response
    {
        return new Response('', 204, ['Cache-Control' => 'no-store']);
    }
}
