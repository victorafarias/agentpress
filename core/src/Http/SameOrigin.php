<?php

declare(strict_types=1);

namespace AgentPress\Http;

use Symfony\Component\HttpFoundation\Request;

/**
 * Envio feito por uma página deste site. Serve aos formulários públicos, que ficam em páginas em cache
 * e por isso não podem levar um token por visitante.
 */
final class SameOrigin
{
    /** @param bool $strict recusa também quem não informa a origem (navegador muito antigo ou programa) */
    public static function ok(Request $r, bool $strict = true): bool
    {
        $site = $r->headers->get('Sec-Fetch-Site');
        if ($site !== null) {
            return $site === 'same-origin';
        }
        $origin = $r->headers->get('Origin');
        if ($origin === null) {
            return !$strict;
        }

        return parse_url($origin, PHP_URL_HOST) === $r->getHost();
    }
}
