<?php

declare(strict_types=1);

namespace AgentPress\Support;

/**
 * Cookies de atribuição, como _fbc, que um formulário ou um link pode repassar. Os de sessão, os do próprio sistema
 * e os que parecem chave nunca saem daqui: quem os recebesse entraria no lugar da pessoa.
 */
final class VisitCookies
{
    public const MAX_VALUE = 1000;
    private const NAME = '/^[A-Za-z_][A-Za-z0-9_.-]{0,59}$/D';
    /** Os do AgentPress começam com "ap_", com o prefixo do navegador ou sem. */
    private const OWN = '/^(__host-|__secure-)|^ap_|phpsessid/i';
    private const KEYS = '/sess|(^|[^a-z])(sid|ssid|jwt|otp|pin)([^a-z]|$)|sid$|auth|token|secret|passw|senha|csrf|xsrf|jwt|login|logged|remember|credential|api[-_.]?key|access[-_.]?key|private/i';

    /** @return string o problema deste nome, ou vazio */
    public static function wrong(string $name): string
    {
        if (preg_match(self::NAME, $name) !== 1) {
            return "\"$name\" is not a cookie name this site can pass on";
        }

        return preg_match(self::OWN, $name) === 1 || preg_match(self::KEYS, $name) === 1 ? "the cookie \"$name\" looks like a session or a key, and those never leave this site. Only attribution cookies such as _fbc, _fbp or _ga can be used" : '';
    }

    /**
     * O valor de um cookie da visita, limpo, ou vazio. O nome é conferido de novo: uma definição antiga ou mexida por fora não abre exceção.
     *
     * @param array<array-key, mixed> $cookies
     */
    public static function value(array $cookies, string $name): string
    {
        // Um nome com ponto chega do PHP com "_".
        $v = $cookies[$name] ?? $cookies[strtr($name, '.', '_')] ?? '';

        return is_string($v) && self::wrong($name) === '' && strlen($v) <= self::MAX_VALUE ? Text::clean($v, self::MAX_VALUE) : '';
    }

    /**
     * Lê "gclid=meusite_gclid, ttclid=meusite_ttclid": o parâmetro que o link leva e o cookie de onde ele vem.
     *
     * @return array{array<string, string>, string} parâmetro => cookie, e o problema, se houver
     */
    public static function pairs(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $pair) {
            [$param, $cookie] = explode('=', $pair, 2) + ['', ''];
            $cookie = $cookie === '' ? $param : $cookie;
            $wrong = Query::wrongNames([$param]);
            $wrong = $wrong !== '' ? $wrong : self::wrong($cookie);
            if ($wrong !== '') {
                return [[], $wrong];
            }
            $out[$param] = $cookie;
        }

        return count($out) > 20 ? [[], 'up to 20 cookies'] : [$out, ''];
    }
}
