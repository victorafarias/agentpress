<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\Support\Data;
use AgentPress\Support\Text;

/** Regras próprias de um campo: formato, tamanho, máscara e o texto do erro. Valem no servidor; o navegador só adianta o aviso. */
final class FieldRules
{
    /** Tipos com texto digitado e o tamanho máximo de cada um. */
    public const LIMITS = ['text' => 300, 'long_text' => 5000, 'email' => 190, 'phone' => 40, 'password' => 200];
    private const PATTERN = ['text', 'email', 'phone', 'password'];
    private const MASK = ['text', 'phone'];
    private const NO_AUTOCOMPLETE = ['choice', 'choices', 'checkbox'];
    public const AUTOCOMPLETE = [
        'on', 'off', 'name', 'given-name', 'additional-name', 'family-name', 'nickname', 'username', 'new-password', 'current-password', 'one-time-code', 'email', 'tel', 'tel-national', 'url', 'organization', 'organization-title',
        'street-address', 'address-line1', 'address-line2', 'address-level1', 'address-level2', 'postal-code', 'country', 'country-name', 'bday', 'sex', 'language',
    ];

    /**
     * @param array<string, mixed> $f
     * @param list<array<string, mixed>> $problems
     *
     * @return array<string, mixed> só as regras dadas
     */
    public static function read(array $f, string $type, string $at, array &$problems): array
    {
        $bad = static function (string $problem) use ($at, &$problems): void {
            $problems[] = ['field' => $at, 'problem' => $problem];
        };
        $out = [];
        $limit = self::LIMITS[$type] ?? 0;
        foreach (['min_length', 'max_length'] as $k) {
            $n = Data::int($f, $k);
            if ($n === 0) {
                continue;
            }
            if ($limit === 0) {
                $bad("$k: only for " . implode(', ', array_keys(self::LIMITS)));
            } elseif ($n < 1 || $n > $limit) {
                $bad("$k: use 1 to $limit for $type");
            } else {
                $out[$k] = $n;
            }
        }
        if (isset($out['min_length'], $out['max_length']) && $out['min_length'] > $out['max_length']) {
            $bad('min_length is greater than max_length');
        }
        $pattern = Data::str($f, 'pattern');
        if ($pattern !== '') {
            if (!in_array($type, self::PATTERN, true)) {
                $bad('pattern: only for ' . implode(', ', self::PATTERN));
            } elseif (mb_strlen($pattern) > 200 || preg_match('/[\x00-\x1F\x7F]/', $pattern) === 1 || str_contains($pattern, '(*')
                // Sozinho e dentro do grupo: "a)|(b" só fecharia por acaso.
                || @preg_match("\x01" . $pattern . "\x01u", '') === false || @preg_match(self::regex($pattern), '') === false) {
                $bad('pattern: not a valid regular expression. Write it as in the HTML pattern attribute, without delimiters, up to 200 characters. It must match the whole value');
            } else {
                $out['pattern'] = $pattern;
            }
        }
        $mask = Data::str($f, 'mask');
        if ($mask !== '') {
            if (!in_array($type, self::MASK, true)) {
                $bad('mask: only for ' . implode(', ', self::MASK));
            } elseif (preg_match('~^[0A*() .+/_|-]{2,80}$~D', $mask) !== 1 || array_filter(explode('|', $mask), static fn (string $m): bool => preg_match('/[0A*]/', $m) !== 1) !== []) {
                $bad('mask: use 0 for a digit, A for a letter, * for either and ( ) . - / + _ or space as separators. Separate alternatives with |, for example (00) 0000-0000|(00) 00000-0000');
            } else {
                $out['mask'] = $mask;
            }
        }
        $auto = Data::str($f, 'autocomplete');
        if ($auto !== '') {
            if (in_array($type, self::NO_AUTOCOMPLETE, true) || !in_array($auto, self::AUTOCOMPLETE, true)) {
                $bad('autocomplete: use one of ' . implode(', ', self::AUTOCOMPLETE) . '. Not for ' . implode(', ', self::NO_AUTOCOMPLETE));
            } else {
                $out['autocomplete'] = $auto;
            }
        }
        if (Data::bool($f, 'toggle')) {
            if ($type !== 'password') {
                $bad('toggle: only for password');
            } else {
                $out['toggle'] = true;
            }
        }

        return $out + array_filter(['error_message' => Text::clean(Data::str($f, 'error_message'), 200)]);
    }

    /**
     * O texto confere com o formato e o tamanho pedidos?
     *
     * @param array<string, mixed> $f
     *
     * @return array{string, array<string, int>}|null chave do erro e parâmetros
     */
    public static function problem(array $f, #[\SensitiveParameter] string $v): ?array
    {
        $n = mb_strlen($v);
        $min = Data::int($f, 'min_length');
        $max = Data::int($f, 'max_length');
        $pattern = Data::str($f, 'pattern');

        return match (true) {
            $n < $min => ['site.form_short', ['n' => $min]],
            $max > 0 && $n > $max => ['site.form_max', ['n' => $max]],
            // false é uma expressão que gastou o limite de tentativas: na dúvida, não passa.
            $pattern !== '' && @preg_match(self::regex($pattern), $v) !== 1 => ['site.form_pattern', []],
            default => null,
        };
    }

    /** O valor escrito como a máscara manda, ou null se não couber nela. Quem está sem script digita como quiser. */
    public static function format(string $mask, string $v): ?string
    {
        $chars = mb_str_split((string) preg_replace('/[^\p{L}\p{N}]+/u', '', $v));
        foreach (explode('|', $mask) as $m) {
            if (preg_match_all('/[0A*]/', $m) !== count($chars)) {
                continue;
            }
            $out = '';
            $i = 0;
            foreach (str_split($m) as $c) {
                $slot = ['0' => '/^[0-9]$/D', 'A' => '/^\p{L}$/uD', '*' => '/^[\p{L}\p{N}]$/uD'][$c] ?? null;
                if ($slot === null) {
                    $out .= $c;
                } elseif (preg_match($slot, $chars[$i]) === 1) {
                    $out .= $chars[$i++];
                } else {
                    continue 2;
                }
            }

            return $out;
        }

        return null;
    }

    /** O delimitador é um caractere que o padrão não pode ter. Sem JIT, o limite de tentativas vale: um padrão ruim falha em vez de travar. */
    private static function regex(string $pattern): string
    {
        return "\x01(*NO_JIT)(*LIMIT_MATCH=100000)^(?:" . $pattern . ")$\x01uD";
    }
}
