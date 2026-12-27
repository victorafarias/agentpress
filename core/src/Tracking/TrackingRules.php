<?php

declare(strict_types=1);

namespace AgentPress\Tracking;

use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/**
 * Confere a lista de integrações escrita no painel ou por um agente. Nada daqui é código: são números de conta, endereços https://
 * e valores, que os arquivos do próprio sistema leem no navegador.
 */
final class TrackingRules
{
    public const CATEGORIES = ['statistics', 'marketing'];
    private const KEYS = ['id', 'provider', 'enabled', 'category', 'hosts', 'routes', 'config', 'events'];
    private const HOST = '([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]';
    private const NAME = '/^[A-Za-z][A-Za-z0-9_ .-]{0,59}$/D';
    private const MAX_ITEMS = 20;

    /** @var list<array{field: string, problem: string}> */
    private array $problems = [];

    private function __construct(private readonly string $host)
    {
    }

    /**
     * @param string $host o domínio configurado deste site, que vale quando o item não diz onde funciona
     *
     * @return array{list<array<string, mixed>>, list<array{field: string, problem: string}>}
     */
    public static function read(mixed $given, string $host): array
    {
        $me = new self($host);
        if ($given === null) {
            return [[], []];
        }
        if (!is_array($given) || !array_is_list($given) || count($given) > self::MAX_ITEMS) {
            $me->bad('', 'use a list of up to ' . self::MAX_ITEMS . ' integrations. It replaces the whole list: read it first with settings_get');

            return [[], $me->problems];
        }
        $out = [];
        foreach ($given as $i => $item) {
            $item = is_array($item) ? $me->item((string) $i, Data::toMap($item)) : $me->bad((string) $i, 'use an object with id, provider and config');
            if ($item !== null) {
                isset($out[Data::str($item, 'id')]) ? $me->bad("$i.id", 'another integration of the list already uses it') : $out[Data::str($item, 'id')] = $item;
            }
        }

        return [array_values($out), $me->problems];
    }

    private function bad(string $field, string $problem): null
    {
        $this->problems[] = ['field' => rtrim('integrations.tracking.' . $field, '.'), 'problem' => $problem];

        return null;
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>|null
     */
    private function item(string $at, array $in): ?array
    {
        $before = count($this->problems);
        foreach (array_diff(array_keys($in), self::KEYS) as $k) {
            $this->bad("$at.$k", 'unknown. Use: ' . implode(', ', self::KEYS));
        }
        $id = Data::str($in, 'id');
        if (preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/D', $id) !== 1) {
            $this->bad("$at.id", 'required: a short name with lowercase letters, numbers and -, for example main-ads');
        }
        $provider = Data::str($in, 'provider');
        $def = Providers::find($provider);
        if ($def === null) {
            return $this->bad("$at.provider", 'use one of: ' . implode(', ', array_keys(Providers::ALL)));
        }
        // A tag do Google também serve ao anúncio: o número diz qual dos dois é.
        $only = $def['category'] ?? ($provider === 'google_tag' && preg_match('/^(AW|DC)-/', trim(Data::str($in, 'config.measurement_id'))) === 1 ? 'marketing' : '');
        $category = Data::str($in, 'category', $only !== '' ? $only : ($def['suggested'] ?? 'marketing'));
        if (!in_array($category, self::CATEGORIES, true)) {
            $this->bad("$at.category", 'use one of: ' . implode(', ', self::CATEGORIES));
        } elseif ($only !== '' && $category !== $only) {
            $this->bad("$at.category", "$provider is advertising, and the visitor is told so: use $only");
        }
        if (isset($in['enabled']) && !is_bool($in['enabled'])) {
            $this->bad("$at.enabled", 'use true or false');
        }
        $given = $in['config'] ?? [];
        if (!is_array($given) || ($given !== [] && array_is_list($given))) {
            return $this->bad("$at.config", 'use an object');
        }
        $config = $this->config("$at.config", $provider, $def, Data::toMap($given));
        $hosts = $this->hosts("$at.hosts", $in['hosts'] ?? null);
        $routes = $this->routes("$at.routes", $in['routes'] ?? null);
        $events = $this->events("$at.events", $in['events'] ?? []);

        return count($this->problems) > $before ? null : ['id' => $id, 'provider' => $provider, 'enabled' => Data::bool($in, 'enabled', true), 'category' => $category, 'hosts' => $hosts, 'routes' => $routes, 'config' => $config, 'events' => $events];
    }

    /** @return list<string> */
    private function hosts(string $at, mixed $given): array
    {
        $given ??= [$this->host];
        $out = [];
        foreach (is_array($given) ? $given : [] as $h) {
            $h = mb_strtolower(trim(Data::toStr($h)));
            // Sem a parte "todos": um item que vale em qualquer domínio dispararia também na cópia de teste.
            if ($h !== $this->host && $h !== 'localhost' && preg_match('/^(\*\.)?' . self::HOST . '$/D', $h) !== 1) {
                $this->bad($at, 'use domains without https:// nor path, such as example.com or *.example.com');

                return [];
            }
            $out[] = $h;
        }
        if ($out === [] || count($out) > 20) {
            $this->bad($at, 'list 1 to 20 domains where it runs. Leave it out for the domain of this site');
        }

        return array_values(array_unique($out));
    }

    /** @return list<string> */
    private function routes(string $at, mixed $given): array
    {
        $given ??= ['/*'];
        $out = [];
        foreach (is_array($given) ? $given : [] as $r) {
            $r = Data::toStr($r);
            if (preg_match('#^/[^\s?\#<>"\'\\\\]{0,199}$#Du', $r) !== 1 || substr_count($r, '*') > 5) {
                $this->bad($at, 'use paths of this site such as /*, /thank-you* or /pricing');

                return [];
            }
            $out[] = mb_strtolower($r);
        }
        if ($out === [] || count($out) > 50) {
            $this->bad($at, 'list 1 to 50 paths, or leave it out for the whole site');
        }

        return array_values(array_unique($out));
    }

    /**
     * @param array{id?: string, pattern?: string, example?: string} $def
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    private function config(string $at, string $provider, array $def, array $in): array
    {
        $known = match ($provider) {
            'plausible' => ['domain', 'script_url'],
            'matomo' => ['url', 'site_id', 'script_url'],
            Providers::CUSTOM => ['name', 'script_url', 'attributes', 'data', 'origins', 'cookies'],
            default => [$def['id'] ?? 'id', ...($provider === 'google_tag' || $provider === 'google_ads' ? ['params'] : [])],
        };
        foreach (array_diff(array_keys($in), $known) as $k) {
            $this->bad("$at.$k", 'unknown. Use: ' . implode(', ', $known));
        }
        if (isset($def['id'], $def['pattern'])) {
            $id = trim(Data::str($in, $def['id']));
            if (str_starts_with($id, 'GTM-')) {
                $this->bad("$at.{$def['id']}", 'a Tag Manager container runs scripts written inside it, which the content policy of this site blocks. Use the ID of each service (G-, AW-) and one integration for each');
            } elseif (preg_match($def['pattern'], $id) !== 1) {
                $this->bad("$at.{$def['id']}", 'required: the ID that the service gives you, such as ' . ($def['example'] ?? ''));
            }

            return [$def['id'] => $id] + (isset($in['params']) ? ['params' => $this->values("$at.params", $in['params'])] : []);
        }
        if ($provider === 'plausible') {
            $domain = mb_strtolower(trim(Data::str($in, 'domain', $this->host)));
            if (preg_match('/^' . self::HOST . '(,' . self::HOST . '){0,4}$/D', $domain) !== 1 && $domain !== $this->host) {
                $this->bad("$at.domain", 'use the domain registered in Plausible, such as example.com');
            }

            return ['domain' => $domain, 'script_url' => $this->url("$at.script_url", Data::str($in, 'script_url', 'https://plausible.io/js/script.js'))];
        }
        if ($provider === 'matomo') {
            $site = Data::str($in, 'site_id');
            if (preg_match('/^\d{1,9}$/D', $site) !== 1) {
                $this->bad("$at.site_id", 'required: the number of the site in Matomo');
            }
            $url = rtrim($this->url("$at.url", Data::str($in, 'url')), '/') . '/';

            return ['url' => $url, 'site_id' => $site, 'script_url' => $this->url("$at.script_url", Data::str($in, 'script_url', $url === '/' ? 'https://example.com/matomo.js' : $url . 'matomo.js'))];
        }

        return $this->custom($at, $in);
    }

    /**
     * Script de fora que o sistema não conhece. Tudo que ele chama precisa ser dito: o que faltar, a política de conteúdo barra.
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    private function custom(string $at, array $in): array
    {
        $attributes = [];
        foreach (Data::map($in, 'attributes') as $k => $v) {
            if (preg_match('/^data-[a-z0-9][a-z0-9-]{0,59}$/D', $k) !== 1 || !is_scalar($v) || mb_strlen((string) $v) > 500 || count($attributes) >= 20) {
                $this->bad("$at.attributes.$k", 'up to 20 attributes that start with data-, each a text of up to 500 characters');
                continue;
            }
            $attributes[$k] = Text::clean(is_bool($v) ? ($v ? 'true' : 'false') : (string) $v, 500);
        }
        $origins = [];
        foreach (Data::map($in, 'origins') as $k => $list) {
            if (!isset(Providers::DIRECTIVES[$k])) {
                $this->bad("$at.origins.$k", 'use: ' . implode(', ', array_keys(Providers::DIRECTIVES)));
                continue;
            }
            foreach (is_array($list) ? array_slice($list, 0, 20) : [''] as $o) {
                $o = mb_strtolower(rtrim(Data::toStr($o), '/'));
                preg_match('#^https://(\*\.)?' . self::HOST . '$#D', $o) === 1 ? $origins[$k][] = $o : $this->bad("$at.origins.$k", 'use a list of addresses such as https://api.example.com, without path');
            }
        }
        $cookies = [];
        foreach (array_slice(Data::maps($in, 'cookies'), 0, 20) as $i => $c) {
            $name = Data::str($c, 'name');
            $purpose = Text::clean(Data::str($c, 'purpose'), 200);
            preg_match('/^[A-Za-z0-9_.*-]{1,60}$/D', $name) === 1 && $purpose !== '' ? $cookies[] = ['name' => $name, 'purpose' => $purpose, 'days' => max(0, min(400, Data::int($c, 'days')))] : $this->bad("$at.cookies.$i", 'use {"name", "purpose", "days"}, with the purpose in the language of the site');
        }
        $name = Text::clean(Data::str($in, 'name'), 60);
        if ($name === '') {
            $this->bad("$at.name", 'required: the company that receives the data. The visitor reads it in the cookie notice');
        }

        return ['name' => $name, 'script_url' => $this->url("$at.script_url", Data::str($in, 'script_url')), 'attributes' => $attributes, 'data' => isset($in['data']) ? $this->values("$at.data", $in['data']) : [], 'origins' => $origins, 'cookies' => $cookies];
    }

    private function url(string $at, string $url): string
    {
        $url = trim($url);
        if (strlen($url) > 500 || preg_match('#^https://' . self::HOST . '(/[A-Za-z0-9._~%!$&()*+,;=:@/-]*)?(\?[A-Za-z0-9._~%!$&()*+,;=:@/?-]*)?$#Di', $url) !== 1) {
            $this->bad($at, 'use a full https:// address');

            return '';
        }

        return $url;
    }

    /** @return list<array<string, mixed>> */
    private function events(string $at, mixed $given): array
    {
        if (!is_array($given) || !array_is_list($given) || count($given) > 30) {
            $this->bad($at, 'use a list of up to 30 events');

            return [];
        }
        $out = [];
        foreach ($given as $i => $e) {
            $e = Data::toMap($e);
            foreach (array_diff(array_keys($e), ['on', 'routes', 'name', 'params']) as $k) {
                $this->bad("$at.$i.$k", 'unknown. Use: on, routes, name, params');
            }
            if (Data::str($e, 'on', 'pageview') !== 'pageview') {
                $this->bad("$at.$i.on", 'use pageview: the event is sent when a page of routes opens');
            }
            if (preg_match(self::NAME, Data::str($e, 'name')) !== 1) {
                $this->bad("$at.$i.name", 'required: the name of the event in the service, such as conversion or Lead');
            }
            $out[] = ['on' => 'pageview', 'routes' => $this->routes("$at.$i.routes", $e['routes'] ?? null), 'name' => Data::str($e, 'name'), 'params' => $this->values("$at.$i.params", $e['params'] ?? [])];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private function values(string $at, mixed $given): array
    {
        if (!is_array($given) || ($given !== [] && array_is_list($given)) || strlen(Json::encode($given)) > 3000 || !self::plain($given, 1)) {
            $this->bad($at, 'use an object with names and simple values (text, number, true or false, or short lists of them), up to 3 KB');

            return [];
        }

        return Data::toMap($given);
    }

    /** @param array<array-key, mixed> $v */
    private static function plain(array $v, int $depth): bool
    {
        foreach ($v as $k => $x) {
            if (is_string($k) && (preg_match('/^[A-Za-z_][A-Za-z0-9_.-]{0,59}$/D', $k) !== 1 || in_array($k, ['__proto__', 'constructor', 'prototype'], true))) {
                return false;
            }
            if (is_array($x) ? $depth >= 3 || !self::plain($x, $depth + 1) : ($x !== null && !is_scalar($x))) {
                return false;
            }
        }

        return true;
    }
}
