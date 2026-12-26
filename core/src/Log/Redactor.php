<?php

declare(strict_types=1);

namespace AgentPress\Log;

/** Retira segredos e e-mails de qualquer texto ou estrutura antes de gravar em log, erro ou auditoria. */
final class Redactor
{
    private const KEYS = '/pass|senha|secret|segredo|token|authorization|cookie|chave|private|totp|code_verifier|refresh|api[-_]?key|dsn/i';

    /** @var list<string> */
    private static array $known = [];

    /** Valores que nunca podem aparecer, ex.: senha do banco. */
    public static function register(string ...$secrets): void
    {
        foreach ($secrets as $s) {
            if (strlen($s) >= 6 && !in_array($s, self::$known, true)) {
                self::$known[] = $s;
            }
        }
    }

    /** Só os segredos registrados. Para textos que precisam continuar inteiros no resto, como e-mails. */
    public static function secrets(string $s): string
    {
        return str_replace(self::$known, '[oculto]', $s);
    }

    public static function text(string $s): string
    {
        $s = self::secrets($s);
        $s = (string) preg_replace('/(ag[pr])_[0-9A-Z]{26}_[A-Za-z0-9_-]+/', '$1_[oculto]', $s);
        $s = (string) preg_replace('/\b(Bearer|Basic)\s+[A-Za-z0-9._~+\/=-]{8,}/i', '$1 [oculto]', $s);

        $s = (string) preg_replace('#(://[^:/\s]+:)[^@/\s]+@#', '$1[oculto]@', $s);

        // E-mail é dado pessoal: log e histórico guardam só o bastante para reconhecer de quem se fala.
        return (string) preg_replace('/([A-Za-z0-9])[A-Za-z0-9._%+-]*@((?:[A-Za-z0-9-]+\.)+[A-Za-z]{2,})/', '$1•••@$2', $s);
    }

    /**
     * @param array<array-key, mixed> $a
     *
     * @return array<array-key, mixed>
     */
    public static function data(array $a, int $maxString = 200, int $depth = 0): array
    {
        $out = [];
        foreach ($a as $k => $v) {
            if (is_string($k) && preg_match(self::KEYS, $k) === 1 && !is_bool($v) && $k !== 'idempotency_key') {
                $out[$k] = '[oculto]';
            } elseif (is_array($v)) {
                $out[$k] = $depth >= 5 ? '[…]' : self::data($v, $maxString, $depth + 1);
            } elseif (is_string($v)) {
                $t = self::text($v);
                $out[$k] = mb_strlen($t) > $maxString ? mb_substr($t, 0, $maxString) . '… (' . strlen($t) . ' bytes)' : $t;
            } elseif (is_scalar($v) || $v === null) {
                $out[$k] = $v;
            } else {
                $out[$k] = get_debug_type($v);
            }
        }

        return $out;
    }
}
