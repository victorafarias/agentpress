<?php

declare(strict_types=1);

namespace AgentPress\Support;

/** Parâmetros de um endereço (?a=b), lidos e juntados sem confiar em quem os mandou. */
final class Query
{
    /** Parâmetros de campanha: dizem de onde a visita veio e não mudam a página. */
    private const CAMPAIGN = '/^(utm_[a-z_]+|gclid|fbclid|ttclid|msclkid|gbraid|wbraid|ref)$/D';
    /** O link de uma prévia abre o site antes da publicação: nunca segue para outro endereço. */
    private const PRIVATE = ['previa'];
    /** Palavras que, em qualquer parte do nome de um parâmetro, dizem que ele traz um dado da pessoa ou um segredo. */
    private const PERSONAL = ['email', 'emails', 'mail', 'phone', 'telephone', 'telefone', 'celular', 'whatsapp', 'cpf', 'cnpj', 'rg', 'cnh', 'ssn', 'passport', 'passaporte', 'password', 'passwd', 'pwd', 'senha', 'token', 'jwt', 'otp', 'secret', 'birthdate', 'birthday', 'nascimento'];
    /** As que só dizem isso sozinhas: product_name e coupon_code são outra coisa. */
    private const PERSONAL_WHOLE = ['name', 'firstname', 'lastname', 'fullname', 'surname', 'nome', 'nomecompleto', 'sobrenome', 'user', 'username', 'usuario', 'login', 'tel', 'fone', 'mobile', 'address', 'endereco', 'cep', 'zip', 'zipcode', 'dob', 'code', 'auth', 'session', 'sid', 'key', 'apikey', 'accesskey'];
    private const MAX_BYTES = 2000;
    /** Quantos parâmetros um mapa pode montar. */
    public const MAX_MAPPED = 10;
    private const HOLE = '/\{([A-Za-z_][A-Za-z0-9_.-]{0,59})\}/';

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
            if (preg_match('/^[A-Za-z_][A-Za-z0-9_.-]{0,59}$/D', $n) !== 1 || in_array(strtolower($n), self::PRIVATE, true)) {
                return "\"$n\" cannot be used. Give names such as oppref, with letters, numbers, _, - and .";
            }
        }

        return count($names) > 20 ? 'up to 20 names' : '';
    }

    /**
     * O primeiro nome que é de um dado da pessoa ou de um segredo, como email ou token, e não diz de onde a visita veio.
     * Confere só o nome: serve para ninguém mandar esse dado para fora por engano, não para adivinhar o que há em um parâmetro qualquer.
     *
     * @param list<string> $names
     */
    public static function personal(array $names): string
    {
        foreach ($names as $n) {
            $parts = array_map(strtolower(...), preg_split('/[_.-]+|(?<=[a-z0-9])(?=[A-Z])/', $n, -1, PREG_SPLIT_NO_EMPTY) ?: []);
            if (array_intersect($parts, self::PERSONAL) !== [] || in_array(implode('', $parts), self::PERSONAL_WHOLE, true)) {
                return $n;
            }
        }

        return '';
    }

    /**
     * Confere um mapa de parâmetros, como {"referrer": "oppref={oppref}"}: o nome no destino e o texto dele, com espaços para os parâmetros da visita.
     *
     * @param array<string, mixed> $map
     *
     * @return string o problema, ou vazio
     */
    public static function wrongMap(array $map): string
    {
        if (count($map) > self::MAX_MAPPED) {
            return 'up to ' . self::MAX_MAPPED . ' parameters';
        }
        foreach ($map as $name => $text) {
            $wrong = self::wrongNames([(string) $name]);
            if ($wrong !== '') {
                return $wrong;
            }
            if (!is_string($text) || $text === '' || strlen($text) > 500 || preg_match('/[\x00-\x1F\x7F]/', $text) === 1) {
                return "\"$name\": write one line of text, up to 500 characters";
            }
            preg_match_all(self::HOLE, $text, $holes, PREG_SET_ORDER);
            if ($holes === [] || preg_match('/[{}]/', (string) preg_replace(self::HOLE, '', $text)) === 1) {
                return "\"$name\": use {name} for a parameter of the visit, for example oppref={oppref}. For a fixed value, write it in the address";
            }
            $wrong = self::wrongNames(array_column($holes, 1));
            if ($wrong !== '') {
                return "\"$name\": $wrong";
            }
        }

        return '';
    }

    /**
     * Monta os parâmetros de um mapa com os da visita. Um texto com um espaço sem valor não vai: "oppref=" sozinho enganaria o destino.
     *
     * @param array<string, mixed> $map
     */
    public static function mapped(string $query, array $map): string
    {
        $out = [];
        foreach ($map as $name => $text) {
            $empty = false;
            $value = (string) preg_replace_callback(self::HOLE, static function (array $m) use ($query, &$empty): string {
                $v = self::value($query, $m[1]);
                $empty = $empty || $v === '';

                return $v;
            }, Data::toStr($text));
            if (!$empty) {
                $out[] = [$name, $value];
            }
        }

        return self::write($out);
    }

    /** Os parâmetros de um endereço, limpos e escritos de novo. O da prévia nunca aparece. */
    public static function tidy(string $query): string
    {
        return self::write(self::pairs($query));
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
