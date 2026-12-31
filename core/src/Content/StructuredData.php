<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Site\HtmlCleaner;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * Dados estruturados (JSON-LD) que quem edita declara para uma página. São só dados: tipo de uma lista fechada, nomes simples,
 * textos sem HTML e endereços da web. O @context quem escreve é o sistema.
 */
final class StructuredData
{
    /** O que a página diz ser. Dentro de um item cabe qualquer tipo do schema.org, como Offer ou Question. */
    public const TYPES = ['SoftwareApplication', 'WebApplication', 'FAQPage', 'Product', 'Event', 'Course', 'HowTo', 'LocalBusiness'];
    private const MAX_ITEMS = 10;
    private const MAX_BYTES = 30_000;
    private const MAX_DEPTH = 8;
    private const MAX_TEXT = 5000;
    /** Nomes que uma página pode usar para mexer em objetos do JavaScript, se um dia ler este bloco. */
    private const REFUSED = ['__proto__', 'prototype', 'constructor'];

    /**
     * @param \Closure(string, string): void $bad campo e problema
     *
     * @return list<array<string, mixed>>
     */
    public static function read(mixed $given, \Closure $bad): array
    {
        if ($given === null || $given === []) {
            return [];
        }
        if (!is_array($given) || !array_is_list($given)) {
            $bad('', 'use a list of objects, each with its "@type"');

            return [];
        }
        if (count($given) > self::MAX_ITEMS || strlen(Json::encode($given)) > self::MAX_BYTES) {
            $bad('', 'up to ' . self::MAX_ITEMS . ' items and ' . intdiv(self::MAX_BYTES, 1000) . ' KB in total');

            return [];
        }
        $out = [];
        foreach ($given as $i => $item) {
            if (!is_array($item) || array_is_list($item)) {
                $bad((string) $i, 'use an object with "@type"');
                continue;
            }
            $item = Data::toMap($item);
            $context = $item['@context'] ?? null;
            if ($context !== null && (!is_string($context) || preg_match('~^https?://schema\.org/?$~D', $context) !== 1)) {
                $bad("$i.@context", 'leave it out: it is always https://schema.org');
            }
            unset($item['@context']);
            if (!in_array($item['@type'] ?? null, self::TYPES, true)) {
                $bad("$i.@type", 'use one of: ' . implode(', ', self::TYPES));
                continue;
            }
            $out[] = Data::toMap(self::clean($item, (string) $i, 1, $bad));
        }

        return $out;
    }

    /**
     * Muda valores pelo caminho, como offers.0.price, sem reenviar o resto. Nulo tira a propriedade ou o item da lista.
     *
     * @param list<array<string, mixed>> $data
     * @param list<array<string, mixed>> $edits path e value
     * @param \Closure(string, string): void $bad
     *
     * @return list<array<string, mixed>> ainda por conferir em read()
     */
    public static function edit(array $data, array $edits, \Closure $bad): array
    {
        foreach ($edits as $i => $e) {
            $path = explode('.', Data::str($e, 'path'));
            if (!ctype_digit($path[0])) {
                if (count($data) !== 1) {
                    $bad("$i.path", $data === [] ? 'this page has no structured data of its own yet. Send the list in seo.structured_data' : 'this page has ' . count($data) . ' items. Start with the number of the one to change: ' . implode(', ', array_map(static fn (int|string $n, mixed $x): string => "$n for " . Data::str(Data::toMap($x), '@type'), array_keys($data), $data)));
                    continue;
                }
                array_unshift($path, '0');
            }
            $problem = self::put($data, $path, $e['value'] ?? null, '');
            if ($problem !== '') {
                $bad("$i.path", $problem);
            }
        }

        return array_values(array_map(Data::toMap(...), $data));
    }

    /**
     * @param array<array-key, mixed> $in
     * @param list<string> $path
     */
    private static function put(array &$in, array $path, mixed $value, string $walked): string
    {
        $k = array_shift($path) ?? '';
        $here = $walked === '' ? 'the list' : $walked;
        $list = array_is_list($in) && $in !== [];
        $has = $list ? ctype_digit($k) && array_key_exists((int) $k, $in) : array_key_exists($k, $in);
        if (!$has && ($path !== [] || $value === null || ($list && $k !== (string) count($in)))) {
            return "there is no \"$k\" in $here, which has " . ($in === [] ? 'nothing' : ($list ? 'the numbers 0 to ' . (count($in) - 1) : implode(', ', array_keys($in)))) . '. See the current value in seo.structured_data of content_get';
        }
        if ($path !== []) {
            if (!is_array($in[$k])) {
                return ltrim("$walked.$k", '.') . ' is one value, with nothing inside it';
            }

            return self::put($in[$k], $path, $value, ltrim("$walked.$k", '.'));
        }
        if ($value === null) {
            unset($in[$k]);
            $in = $list ? array_values($in) : $in;
        } else {
            $in[$k] = $value;
        }

        return '';
    }

    /**
     * @param array<array-key, mixed> $v
     * @param \Closure(string, string): void $bad
     *
     * @return array<array-key, mixed>
     */
    private static function clean(array $v, string $at, int $depth, \Closure $bad): array
    {
        if ($depth > self::MAX_DEPTH) {
            $bad($at, 'nested too deep');

            return [];
        }
        $list = array_is_list($v);
        $out = [];
        foreach ($v as $k => $x) {
            $where = $at . '.' . (is_string($k) ? mb_substr($k, 0, 60) : $k);
            if (!$list && (preg_match('/^(@type|@id|[a-z][A-Za-z0-9]{0,59})$/D', (string) $k) !== 1 || in_array($k, self::REFUSED, true))) {
                $bad($where, 'not a property of schema.org. Use names such as name, offers or mainEntity, and @type or @id');
                continue;
            }
            if ($k === '@type' && (!is_string($x) || preg_match('/^[A-Z][A-Za-z0-9]{1,59}$/D', $x) !== 1)) {
                $bad($where, 'use one type of schema.org, for example Offer');
                continue;
            }
            if (is_array($x)) {
                $x = self::clean($x, $where, $depth + 1, $bad);
                if ($x === []) {
                    continue;
                }
            } elseif (is_string($x)) {
                $problem = self::text($x);
                if ($problem !== '') {
                    $bad($where, $problem);
                    continue;
                }
                $x = trim($x);
                if ($x === '') {
                    continue;
                }
            } elseif ($x === null) {
                continue;
            }
            $list ? $out[] = $x : $out[$k] = $x;
        }

        return $out;
    }

    private static function text(string $s): string
    {
        return match (true) {
            mb_strlen($s) > self::MAX_TEXT => 'up to ' . self::MAX_TEXT . ' characters',
            !mb_check_encoding($s, 'UTF-8') || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $s) === 1 => 'has characters that are not text',
            preg_match('~<[a-z/!?]~i', $s) === 1 => 'use plain text, without HTML',
            // Um endereço que executa algo não tem lugar em dados: a página do buscador pode transformá-lo em link.
            preg_match('/^\s*(javascript|data|vbscript|blob|file)\s*:/i', $s) === 1 => 'this kind of address is not allowed. Use https://',
            default => '',
        };
    }

    /** O endereço oficial de uma página, quando não é o dela: https:// de qualquer site, ou um caminho deste. */
    public static function canonical(string $url): bool
    {
        if (strlen($url) > 500 || preg_match('/[\s<>"\'\\\\#]/', $url) === 1) {
            return false;
        }
        if (str_starts_with($url, '/')) {
            return HtmlCleaner::safeLink($url);
        }

        return preg_match('~^https://([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9](:\d{1,5})?(/|\?|$)~iD', $url) === 1;
    }
}
