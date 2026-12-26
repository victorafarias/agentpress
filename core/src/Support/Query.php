<?php

declare(strict_types=1);

namespace AgentPress\Support;

/** Parâmetros de um endereço (?a=b), lidos e juntados sem confiar em quem os mandou. */
final class Query
{
    /** Parâmetros de campanha: dizem de onde a visita veio e não mudam a página. */
    private const CAMPAIGN = '/^(utm_[a-z_]+|gclid|fbclid|msclkid|gbraid|wbraid|ref)$/D';
    /** O link de uma prévia abre o site antes da publicação: nunca segue para outro endereço. */
    private const PRIVATE = ['previa'];
    private const MAX_BYTES = 2000;

    /** @return list<array{string, string}> nome e valor, na ordem em que vieram */
    public static function pairs(string $query): array
    {
        $out = [];
        foreach (array_slice(explode('&', substr(ltrim($query, '?'), 0, self::MAX_BYTES)), 0, 40) as $pair) {
            [$name, $value] = array_map(static fn (string $s): string => Text::clean(rawurldecode(strtr($s, '+', ' ')), 500), explode('=', $pair, 2) + ['', '']);
            if ($name !== '' && !in_array($name, self::PRIVATE, true)) {
                $out[] = [$name, $value];
            }
        }

        return $out;
    }

    public static function value(string $query, string $name): string
    {
        foreach (self::pairs($query) as [$n, $v]) {
            if ($n === $name) {
                return $v;
            }
        }

        return '';
    }

    /** Só os parâmetros de campanha. */
    public static function campaign(string $query): string
    {
        return self::write(array_values(array_filter(self::pairs($query), static fn (array $p): bool => preg_match(self::CAMPAIGN, $p[0]) === 1)));
    }

    /**
     * Os parâmetros que seguem para outro endereço: os de campanha, se pedidos, e os que a pessoa nomeou.
     *
     * @param list<string> $names
     */
    public static function passed(string $query, bool $campaign, array $names): string
    {
        return self::write(array_values(array_filter(self::pairs($query), static fn (array $p): bool => in_array($p[0], $names, true) || ($campaign && preg_match(self::CAMPAIGN, $p[0]) === 1))));
    }

    /**
     * Confere nomes de parâmetro escolhidos para seguir viagem.
     *
     * @param list<string> $names
     *
     * @return string o problema, ou vazio
     */
    public static function wrongNames(array $names): string
    {
        foreach ($names as $n) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9_.-]{0,59}$/D', $n) !== 1 || in_array(strtolower($n), self::PRIVATE, true)) {
                return "\"$n\" cannot be used. Give names such as oppref, with letters, numbers, _, - and .";
            }
        }

        return count($names) > 20 ? 'up to 20 names' : '';
    }

    /** Junta os parâmetros a um endereço. O que o endereço já define não é trocado. */
    public static function add(string $url, string $query): string
    {
        [$base, $anchor] = explode('#', $url, 2) + ['', null];
        [$path, $own] = explode('?', $base, 2) + ['', ''];
        $have = array_column(self::pairs($own), 0);
        $new = self::write(array_values(array_filter(self::pairs($query), static fn (array $p): bool => !in_array($p[0], $have, true))));
        $all = implode('&', array_filter([$own, $new], static fn (string $s): bool => $s !== ''));

        return $path . ($all === '' ? '' : '?' . $all) . ($anchor === null ? '' : '#' . $anchor);
    }

    /** @param list<array{string, string}> $pairs */
    private static function write(array $pairs): string
    {
        return implode('&', array_map(static fn (array $p): string => rawurlencode($p[0]) . '=' . rawurlencode($p[1]), $pairs));
    }
}
