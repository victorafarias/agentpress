<?php

declare(strict_types=1);

namespace AgentPress\Http;

use Symfony\Component\HttpFoundation\Request;

/** Conexão segura, considerando os proxies comuns de hospedagem. */
final class Https
{
    public static function secure(Request $r): bool
    {
        if ($r->isSecure() || $r->server->get('REQUEST_SCHEME') === 'https' || $r->server->get('SERVER_PORT') === '443') {
            return true;
        }
        // CDN e balanceador da hospedagem. O cabeçalho pode ser forjado, mas quem o forja só engana a si mesmo:
        // o efeito é receber cookies Secure por uma conexão que ele próprio escolheu abrir sem proteção.
        if (strtolower(trim(explode(',', (string) $r->headers->get('X-Forwarded-Proto'))[0])) === 'https') {
            return true;
        }

        return str_contains((string) $r->headers->get('CF-Visitor'), '"https"');
    }

    /** Endereço da própria máquina: os navegadores tratam como contexto seguro mesmo sem certificado. */
    public static function local(Request $r): bool
    {
        $h = strtolower((string) preg_replace('/:\d+$/', '', (string) $r->headers->get('Host')));

        return in_array($h, ['localhost', '127.0.0.1', '[::1]'], true) || str_ends_with($h, '.localhost');
    }

    public static function ok(Request $r): bool
    {
        return self::secure($r) || self::local($r);
    }

    /** Endereço do cliente, só em memória. X-Forwarded-For não é aceito porque o visitante pode forjá-lo. */
    public static function ip(Request $r): string
    {
        $ip = $r->server->get('REMOTE_ADDR');

        return is_string($ip) ? $ip : '0.0.0.0';
    }
}
