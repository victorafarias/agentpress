<?php

declare(strict_types=1);

namespace AgentPress\Tracking;

use AgentPress\Settings\CampaignLinks;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/**
 * Confere a lista de integrações escrita no painel ou por um agente. Nada daqui é código: são números de conta, endereços https://
 * e valores, que os arquivos do próprio sistema leem no navegador.
 */
final class TrackingRules
{
    public const CATEGORIES = ['statistics', 'marketing', 'preferences'];
    private const KEYS = ['id', 'provider', 'enabled', 'category', 'hosts', 'routes', 'password_pages', 'config', 'events'];
    private const HOST = '([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]';
    private const NAME = '/^[A-Za-z][A-Za-z0-9_ .-]{0,59}$/D';
    private const MAX_ITEMS = 20;
    private const NOT_A_WAY_IN = 'the scripts of Google Tag Manager have their own provider. Use google_tag_manager with config.container_id for a container, or google_tag and google_ads for a tag. See guide_read "tracking"';

    private const NAME_OF_THE_TAG = 'GT- is the name of the tag, not of an account that receives, and Google drops every event sent to it. Use the ID that starts with G-, in Google Analytics, Admin, Data streams. To keep GT- and only count visits, send "events": []';

    /** O que faz um evento sair => os campos próprios de cada gatilho. */
    public const TRIGGERS = ['pageview' => [], 'click' => ['selector'], 'scroll' => ['depths'], 'form_start' => ['form'], 'form_submit' => ['form'], 'form_error' => ['form'], 'custom' => []];

    /** Endereços em que qualquer pessoa publica um script. Liberar um deles para um contêiner seria liberar qualquer código. */
    private const ANYONE = ['cdn.jsdelivr.net', 'unpkg.com', 'cdnjs.cloudflare.com', 'esm.sh', 'cdn.skypack.dev', 'ga.jspm.io', 'cdn.statically.io', 'rawcdn.githack.com', 'raw.githack.com', 'raw.githubusercontent.com', 'gist.githubusercontent.com', 'storage.googleapis.com', 'firebasestorage.googleapis.com', 'ajax.googleapis.com', 's3.amazonaws.com', 'pastebin.com', 'script.google.com', 'script.googleusercontent.com'];

    /** Domínios de nuvem em que cada cliente tem o próprio nome: só o nome inteiro diz de quem é. */
    private const CLOUDS = ['amazonaws.com', 'googleapis.com', 'googleusercontent.com', 'appspot.com', 'run.app', 'windows.net', 'azureedge.net', 'azurefd.net', 'akamaihd.net', 'akamaized.net', 'fastly.net', 'b-cdn.net', 'r2.dev', 'digitaloceanspaces.com'];

    /** @var list<array{field: string, problem: string}> */
    private array $problems = [];

    /** @param list<string> $names */
    private function __construct(private readonly string $host, private readonly array $names)
    {
    }

    /**
     * @param string $host o domínio configurado deste site, que vale quando o item não diz onde funciona
     * @param list<string> $names os parâmetros de links.campaign_params, que um evento pode levar
     * @param list<array<string, mixed>> $stored o que já está gravado: um item igual a um destes passa sem conferência, para uma regra nova sobre um
     *                                           serviço não impedir de mudar os outros. SettingsEditor::warnings fala dele
     *
     * @return array{list<array<string, mixed>>, list<array{field: string, problem: string}>}
     */
    public static function read(mixed $given, string $host, array $names = [], array $stored = []): array
    {
        $me = new self($host, $names);
        if ($given === null) {
            return [[], []];
        }
        if (!is_array($given) || !array_is_list($given) || count($given) > self::MAX_ITEMS) {
            $me->bad('', 'use a list of up to ' . self::MAX_ITEMS . ' integrations. It replaces the whole list: read it first with settings_get');

            return [[], $me->problems];
        }
        $out = [];
        $kept = array_column(array_map(static fn (array $s): array => [Json::canonical($s), $s], $stored), 1, 0);
        foreach ($given as $i => $item) {
            $item = is_array($item) ? $kept[Json::canonical($item)] ?? $me->item((string) $i, Data::toMap($item)) : $me->bad((string) $i, 'use an object with id, provider and config');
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
        if ($provider === Providers::MANAGER) {
            // A do contêiner sai do que ele traz: abaixo, depois de lido o config.
        } elseif (!in_array($category, self::CATEGORIES, true)) {
            $this->bad("$at.category", 'use one of: ' . implode(', ', self::CATEGORIES));
        } elseif ($only !== '' && $category !== $only) {
            $this->bad("$at.category", "$provider is advertising, and the visitor is told so: use $only");
        }
        foreach (['enabled', 'password_pages'] as $k) {
            if (isset($in[$k]) && !is_bool($in[$k])) {
                $this->bad("$at.$k", 'use true or false');
            }
        }
        $given = $in['config'] ?? [];
        if (!is_array($given) || ($given !== [] && array_is_list($given))) {
            return $this->bad("$at.config", 'use an object');
        }
        $config = $this->config("$at.config", $provider, $def, Data::toMap($given));
        if ($provider === Providers::MANAGER) {
            $needs = Tracking::needs(['provider' => $provider, 'config' => $config]);
            $category = in_array('marketing', $needs, true) ? 'marketing' : $needs[0];
            if (Data::str($in, 'category', $category) !== $category) {
                $this->bad("$at.category", 'leave it out: it comes from config.services and config.others, and here it is ' . $category);
            }
        }
        $hosts = $this->hosts("$at.hosts", $in['hosts'] ?? null);
        $routes = $this->routes("$at.routes", $in['routes'] ?? null);
        $events = $this->events("$at.events", $in['events'] ?? []);
        if (array_filter($events, static fn (array $e): bool => Tracking::drops(['config' => $config], $e)) !== []) {
            $this->bad("$at.config.measurement_id", self::NAME_OF_THE_TAG);
        }
        foreach ($provider === Providers::MANAGER ? $events : [] as $n => $e) {
            foreach ([Data::str($e, 'name') => 'name', ...array_fill_keys(array_keys(Data::map($e, 'params')), 'params')] as $name => $where) {
                // Esses nomes são do próprio Tag Manager, e um deles é a lista do que ele não pode rodar.
                if (preg_match('/^(gtm(\.|$)|_clear$|eventModel$|event$)/i', (string) $name) === 1) {
                    $this->bad("$at.events.$n.$where", "\"$name\" belongs to Tag Manager itself. Use another name");
                }
            }
        }

        return count($this->problems) > $before ? null : ['id' => $id, 'provider' => $provider, 'enabled' => Data::bool($in, 'enabled', true), 'category' => $category, 'hosts' => $hosts, 'routes' => $routes, 'config' => $config, 'events' => $events]
            // Só quando foi pedido: os itens de antes continuam iguais.
            + (Data::bool($in, 'password_pages') ? ['password_pages' => true] : []);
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
            // Escrito como o endereço público, com a barra no fim, é a mesma página.
            $out[] = rtrim(mb_strtolower($r), '/') ?: '/';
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
            Providers::MANAGER => ['container_id', 'services', 'others'],
            default => [$def['id'] ?? 'id', ...($provider === 'google_tag' || $provider === 'google_ads' ? ['params', 'linker_domains'] : [])],
        };
        foreach (array_diff(array_keys($in), $known) as $k) {
            $this->bad("$at.$k", 'unknown. Use: ' . implode(', ', $known));
        }
        if (isset($def['id'], $def['pattern'])) {
            $id = trim(Data::str($in, $def['id']));
            if (str_starts_with($id, 'GTM-') && $provider !== Providers::MANAGER) {
                $this->bad("$at.{$def['id']}", 'this is a Tag Manager container. Use provider ' . Providers::MANAGER . ' with config.container_id and config.services. See guide_read "tracking"');
            } elseif (preg_match($def['pattern'], $id) !== 1) {
                $this->bad("$at.{$def['id']}", 'required: the ID that the service gives you, such as ' . ($def['example'] ?? ''));
            }

            if ($provider === Providers::MANAGER) {
                return [$def['id'] => $id] + $this->inside($at, $in);
            }

            return [$def['id'] => $id] + (isset($in['params']) ? ['params' => $this->values("$at.params", $in['params'])] : []) + $this->linker("$at.linker_domains", $in['linker_domains'] ?? []);
        }
        if ($provider === 'plausible') {
            $domain = mb_strtolower(trim(Data::str($in, 'domain', $this->host)));
            if (preg_match('/^' . self::HOST . '(,' . self::HOST . '){0,4}$/D', $domain) !== 1 && $domain !== $this->host) {
                $this->bad("$at.domain", 'use the domain registered in Plausible, such as example.com');
            }

            return ['domain' => $domain, 'script_url' => $this->script("$at.script_url", Data::str($in, 'script_url', 'https://plausible.io/js/script.js'))];
        }
        if ($provider === 'matomo') {
            $site = Data::str($in, 'site_id');
            if (preg_match('/^\d{1,9}$/D', $site) !== 1) {
                $this->bad("$at.site_id", 'required: the number of the site in Matomo');
            }
            $url = rtrim($this->url("$at.url", Data::str($in, 'url')), '/') . '/';

            return ['url' => $url, 'site_id' => $site, 'script_url' => $this->script("$at.script_url", Data::str($in, 'script_url', $url === '/' ? 'https://example.com/matomo.js' : $url . 'matomo.js'))];
        }

        return $this->custom($at, $in);
    }

    /**
     * Os domínios que recebem a visita do Google pelo link, para ela continuar a mesma do outro lado.
     *
     * @return array{linker_domains?: list<string>}
     */
    private function linker(string $at, mixed $given): array
    {
        $out = [];
        foreach (is_array($given) ? $given : [''] as $d) {
            $d = mb_strtolower(trim(Data::toStr($d)));
            if (preg_match('/^' . self::HOST . '$/D', $d) !== 1) {
                $this->bad($at, 'use a list of domains without https://, path nor *, such as example.com');

                return [];
            }
            $out[] = $d;
        }
        if (count($out) > 10) {
            $this->bad($at, 'up to 10 domains');
        }

        return $out === [] ? [] : ['linker_domains' => array_values(array_unique($out))];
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
        $name = Text::clean(Data::str($in, 'name'), 60);
        if ($name === '') {
            $this->bad("$at.name", 'required: the company that receives the data. The visitor reads it in the cookie notice');
        }

        $origins = $this->origins($at, $in);
        foreach ($origins['script'] ?? [] as $address) {
            if (self::managerHost(substr($address, 8))) {
                $this->bad("$at.origins.script", "$address: " . self::NOT_A_WAY_IN);
            }
        }

        return ['name' => $name, 'script_url' => $this->script("$at.script_url", Data::str($in, 'script_url')), 'attributes' => $attributes, 'data' => isset($in['data']) ? $this->values("$at.data", $in['data']) : [], 'origins' => $origins, 'cookies' => $this->cookies($at, $in)];
    }

    /**
     * O que o contêiner pode trazer. O conteúdo dele muda no Google sem passar por aqui, então vale o contrário do resto: só carrega o que foi dito,
     * porque são estes endereços, e nenhum outro, que entram na política de conteúdo.
     *
     * @param array<string, mixed> $in
     *
     * @return array{services: list<string>, others: list<array<string, mixed>>}
     */
    private function inside(string $at, array $in): array
    {
        $services = [];
        $given = $in['services'] ?? [];
        foreach (is_array($given) ? $given : [''] as $s) {
            in_array($s, Providers::MANAGED, true) ? $services[] = $s : $this->bad("$at.services", 'use a list with: ' . implode(', ', Providers::MANAGED) . '. Any other company goes in config.others');
        }
        $others = [];
        $given = $in['others'] ?? [];
        if (!is_array($given) || !array_is_list($given) || count($given) > 10) {
            $this->bad("$at.others", 'use a list of up to 10 companies');
            $given = [];
        }
        foreach ($given as $i => $o) {
            $o = Data::toMap($o);
            foreach (array_diff(array_keys($o), ['name', 'category', 'origins', 'cookies']) as $k) {
                $this->bad("$at.others.$i.$k", 'unknown. Use: name, category, origins, cookies');
            }
            $name = Text::clean(Data::str($o, 'name'), 60);
            if ($name === '') {
                $this->bad("$at.others.$i.name", 'required: the company that receives the data. The visitor reads it in the cookie notice');
            }
            $category = Data::str($o, 'category', 'marketing');
            if (!in_array($category, self::CATEGORIES, true)) {
                $this->bad("$at.others.$i.category", 'use one of: ' . implode(', ', self::CATEGORIES));
            }
            $origins = $this->origins("$at.others.$i", $o);
            if ($origins === []) {
                $this->bad("$at.others.$i.origins", 'required: the addresses this company uses, such as {"script": ["https://tag.example.com"]}. Without them the page blocks it');
            }
            foreach ($origins as $k => $list) {
                foreach ($list as $address) {
                    $why = $this->tooWide($k, substr($address, 8));
                    if ($why !== '') {
                        $this->bad("$at.others.$i.origins.$k", "$address: $why");
                    }
                }
            }
            $others[] = ['name' => $name, 'category' => $category, 'origins' => $origins, 'cookies' => $this->cookies("$at.others.$i", $o)];
        }
        if ($services === [] && $others === []) {
            $this->bad("$at.services", 'required: what is inside the container, because the cookie notice has to name who receives data and the page blocks everything else. Use: ' . implode(', ', Providers::MANAGED) . ', and config.others for any other company');
        }

        return ['services' => array_values(array_unique($services)), 'others' => $others];
    }

    /** Por que um endereço deixaria entrar mais do que a empresa declarada, ou vazio. */
    private function tooWide(string $kind, string $host): string
    {
        $wild = str_starts_with($host, '*.');
        $host = $wild ? substr($host, 2) : $host;
        if ($wild && (CampaignLinks::shared($host) || in_array($host, self::CLOUDS, true) || preg_match('/(^|\.)amazonaws\.com$/D', $host) === 1)) {
            return 'sites of other people live there too. Write the full name, without *';
        }
        if ($kind !== 'script') {
            return '';
        }
        $covers = static fn (string $other): bool => $host === $other || ($wild && str_ends_with($other, '.' . $host));
        if (array_filter(self::ANYONE, $covers) !== [] || preg_match('/^s3[a-z0-9.-]*\.amazonaws\.com$/D', $host) === 1) {
            return 'anyone can publish a script there, so the container could run any code. Use the address of the company itself';
        }

        return $covers($this->host) ? 'it is this site. The files sent to it are not scripts for the container to run' : '';
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, list<string>>
     */
    private function origins(string $at, array $in): array
    {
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

        return $origins;
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return list<array{name: string, purpose: string, days: int}>
     */
    private function cookies(string $at, array $in): array
    {
        $cookies = [];
        foreach (array_slice(Data::maps($in, 'cookies'), 0, 20) as $i => $c) {
            $name = Data::str($c, 'name');
            $purpose = Text::clean(Data::str($c, 'purpose'), 200);
            preg_match('/^[A-Za-z0-9_.*-]{1,60}$/D', $name) === 1 && $purpose !== '' ? $cookies[] = ['name' => $name, 'purpose' => $purpose, 'days' => max(0, min(400, Data::int($c, 'days')))] : $this->bad("$at.cookies.$i", 'use {"name", "purpose", "days"}, with the purpose in the language of the site');
        }

        return $cookies;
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

    /**
     * O endereço de um script. O do Tag Manager não entra por aqui: por outro caminho, o contêiner carregaria sem dizer ao visitante quem recebe os
     * dados e sem as travas do código escrito no Google. Um contêiner servido de outro endereço, com outro nome, não dá para reconhecer.
     */
    private function script(string $at, string $url): string
    {
        $url = $this->url($at, $url);
        if ($url !== '' && (self::managerHost(strtolower((string) parse_url($url, PHP_URL_HOST))) || preg_match('#/gtm\.js(\?|$)|[?&]id=GTM-#i', $url) === 1)) {
            $this->bad($at, self::NOT_A_WAY_IN);
        }

        return $url;
    }

    private static function managerHost(string $host): bool
    {
        return preg_match('/(^|\.)googletagmanager\.com$/D', $host) === 1;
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
            $on = Data::toStr($e['on'] ?? 'pageview');
            if (!isset(self::TRIGGERS[$on])) {
                $this->bad("$at.$i.on", 'use one of: ' . implode(', ', array_keys(self::TRIGGERS)));
                continue;
            }
            foreach (array_diff(array_keys($e), ['on', 'routes', 'name', 'params', 'once', ...self::TRIGGERS[$on]]) as $k) {
                $of = array_keys(array_filter(self::TRIGGERS, static fn (array $own): bool => in_array($k, $own, true)));
                $this->bad("$at.$i.$k", $of === [] ? 'unknown. Use: ' . implode(', ', ['on', 'routes', 'name', 'params', 'once', ...self::TRIGGERS[$on]]) : 'only when on is ' . implode(' or ', $of));
            }
            if (preg_match(self::NAME, Data::str($e, 'name')) !== 1) {
                $this->bad("$at.$i.name", 'required: the name of the event in the service, such as conversion or Lead');
            }
            $params = $this->values("$at.$i.params", $e['params'] ?? []);
            $why = Markers::problem($params, $on, $this->names);
            if ($why !== '') {
                $this->bad("$at.$i.params", $why);
            }
            $out[] = ['on' => $on, 'routes' => $this->routes("$at.$i.routes", $e['routes'] ?? null), 'name' => Data::str($e, 'name'), 'params' => $params] + $this->trigger("$at.$i", $on, $e);
        }

        return $out;
    }

    /**
     * Os campos que dizem quando o evento sai.
     *
     * @param array<string, mixed> $e
     *
     * @return array{selector?: string, depths?: list<int>, form?: string, once?: true}
     */
    private function trigger(string $at, string $on, array $e): array
    {
        $out = [];
        if ($on === 'click') {
            $out['selector'] = trim(Data::str($e, 'selector'));
            if (!self::selects($out['selector'])) {
                $this->bad("$at.selector", 'required: a CSS selector of up to 200 characters for what is clicked, such as [data-cta] or #plans a');
            }
        }
        if ($on === 'scroll') {
            $depths = is_array($e['depths'] ?? null) ? array_values(array_unique($e['depths'], SORT_REGULAR)) : [];
            $out['depths'] = array_values(array_filter($depths, static fn (mixed $d): bool => is_int($d) && $d >= 1 && $d <= 100));
            if ($depths === [] || count($depths) > 10 || $out['depths'] !== $depths) {
                $this->bad("$at.depths", 'required: 1 to 10 whole numbers from 1 to 100, the percentages of the page, such as [25, 50, 75, 100]');
            }
            sort($out['depths']);
        }
        if (isset($e['form']) && in_array('form', self::TRIGGERS[$on], true)) {
            $out['form'] = Data::toStr($e['form']);
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,59}$/D', $out['form']) !== 1) {
                $this->bad("$at.form", 'use the id of the form, as in form_save, or the data-enviar of a form made by a plugin. Leave it out for every form');
            }
        }
        if (isset($e['once']) && !is_bool($e['once'])) {
            $this->bad("$at.once", 'use true or false');
        }

        return $out + (($e['once'] ?? false) === true ? ['once' => true] : []);
    }

    /** Se parece um seletor inteiro: aspas e colchetes que fecham, sem sobra nas pontas. Quem dá a palavra final é o navegador. */
    private static function selects(string $s): bool
    {
        if ($s === '' || mb_strlen($s) > 200 || preg_match('/[\x00-\x1f\x7f]|^[>+~,]|[>+~,\\\\]$|::|\[\s*\]|\(\s*\)/u', $s) !== 0) {
            return false;
        }
        // Fora as aspas e o que foi escapado, só sobra a estrutura.
        $plain = (string) preg_replace(['/\\\\./su', '/"[^"]*"|\'[^\']*\'/u'], ['x', 'x'], $s);
        $open = [];
        foreach (str_split($plain) as $c) {
            if (in_array($c, ['"', "'", '{', '}', ';', '@', '<', '!', '&'], true) || (($c === ')' || $c === ']') && array_pop($open) !== $c)) {
                return false;
            }
            if ($c === '(' || $c === '[') {
                $open[] = $c === '(' ? ')' : ']';
            }
        }

        return $open === [];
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
