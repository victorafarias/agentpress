<?php

declare(strict_types=1);

namespace AgentPress\Http;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class Headers
{
    public const PANEL_CSP = "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'";

    public static function apply(Request $r, Response $s, string $area): void
    {
        $h = $s->headers;
        $h->set('X-Content-Type-Options', 'nosniff');
        $h->set('Referrer-Policy', $area === 'public' ? 'strict-origin-when-cross-origin' : 'same-origin');
        $h->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), browsing-topics=()');
        $h->remove('X-Powered-By');
        if (Https::secure($r)) {
            $h->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if ($area === 'public') {
            return;
        }
        $h->set('X-Frame-Options', 'DENY');
        $h->set('Cross-Origin-Opener-Policy', 'same-origin');
        if ($area === 'panel') {
            $h->set('Cross-Origin-Resource-Policy', 'same-origin');
            if (!$h->has('Content-Security-Policy')) {
                $h->set('Content-Security-Policy', self::PANEL_CSP);
            }
        } elseif (!$h->has('Content-Security-Policy')) {
            $h->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        }
        $h->set('Cache-Control', 'no-store, private');
    }

    /**
     * O painel só abre por navegação da própria pessoa: nunca em quadro, nem por script de outra página,
     * inclusive do próprio site público (que roda no mesmo domínio).
     */
    public static function panelRequestAllowed(Request $r): bool
    {
        $dest = $r->headers->get('Sec-Fetch-Dest');
        $site = $r->headers->get('Sec-Fetch-Site');
        $mode = $r->headers->get('Sec-Fetch-Mode');
        if ($dest === null || $site === null) {
            // Navegador antigo: resta a origem, obrigatória em envio de formulário.
            $origin = $r->headers->get('Origin');

            return $r->isMethodSafe() || $origin === null || $origin === $r->getSchemeAndHttpHost()
                || preg_replace('#^https?://#', '', $origin) === $r->headers->get('Host');
        }
        if ($dest !== 'document' || $mode !== 'navigate') {
            return false;
        }

        return $r->isMethodSafe() || $site === 'same-origin';
    }
}
