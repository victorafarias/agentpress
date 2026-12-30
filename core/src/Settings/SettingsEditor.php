<?php

declare(strict_types=1);

namespace AgentPress\Settings;

use AgentPress\Analytics\ConsentNotice;
use AgentPress\Content\Changeset;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\StagedWrites;
use AgentPress\Database\Db;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Mcp\ToolError;
use AgentPress\Media\MediaLibrary;
use AgentPress\Plugins\Scripts;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Site\PageCache;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\Theme\Themes;
use AgentPress\Tracking\Targets;
use AgentPress\Tracking\Tracking;
use AgentPress\Tracking\TrackingRules;

/** Alterações de configuração feitas por agentes: só as que não mexem em acesso, envio de e-mail ou sistema. */
final readonly class SettingsEditor
{
    /** Só o proprietário muda, pelo painel: senha de e-mail e atualização automática não são decisão do agente. */
    public const OWNER_ONLY = ['mail.transport', 'mail.smtp_host', 'mail.smtp_port', 'mail.smtp_user', 'mail.smtp_password', 'mail.per_minute', 'mail.per_day', 'mail.from_address', 'system.auto_security_updates', 'system.update_url', 'privacy.audit_months', 'forms.notify_to', 'forms.remote_hosts', 'forms.turnstile_site_key', 'forms.turnstile_secret', 'fonts.provider'];
    private const ICONS = ['image/svg+xml', 'image/png', 'image/x-icon', 'image/webp'];
    private const RANGES = ['analytics.retention_days' => [7, 400], 'forms.retention_days' => [1, 1825]];

    public function __construct(private Settings $settings, private MediaLibrary $media, private PageCache $cache, private Db $db, private Config $config, private Themes $themes, private Tracking $tracking, private Targets $targets, private Scripts $scripts, private ObjectStore $store, private StagedWrites $staged)
    {
    }

    /**
     * Confere e grava. Com um pacote, a mudança espera a publicação dele, e o que é lido para conferir já conta com o resto do pacote.
     *
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed> valores novos
     */
    public function save(array $in, ?Changeset $c = null): array
    {
        if ($c === null) {
            return $this->apply($this->read($in));
        }

        return $this->store->with($c->id, function () use ($in, $c): array {
            $new = $this->read($in);
            foreach ($new as $k => $v) {
                $this->staged->put($c, StagedWrites::SETTING, $k, ['value' => $this->settings->live($k)], ['value' => $v]);
            }

            return $new;
        });
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    private function read(array $in): array
    {
        $new = [];
        $problems = [];
        foreach ($in as $k => $v) {
            if (!array_key_exists($k, Settings::DEFAULTS)) {
                $problems[] = ['field' => $k, 'problem' => 'unknown setting. See settings_get'];
                continue;
            }
            if (in_array($k, self::OWNER_ONLY, true)) {
                $problems[] = ['field' => $k, 'problem' => 'only the owner changes this one, in the panel'];
                continue;
            }
            if ($k === Tracking::SETTING) {
                [$new[$k], $bad] = TrackingRules::read($v, $this->config->host(), self::names(Data::toStr($in['links.campaign_params'] ?? $this->settings->str('links.campaign_params'))), $this->tracking->items());
                array_push($problems, ...$bad);
                continue;
            }
            [$ok, $value] = $this->check($k, $v);
            if ($ok) {
                $new[$k] = $value;
            } else {
                $problems[] = ['field' => $k, 'problem' => is_string($value) ? $value : 'invalid value'];
            }
        }
        if ($problems === [] && (isset($new['consent.colors']) || isset($new['consent.surface']) || isset($new['consent.buttons']))) {
            // Só juntas dá para saber se as cores se leem.
            $problems = ConsentNotice::problems($this->themes->current(), Data::toStr($new['consent.surface'] ?? $this->settings->str('consent.surface')), Data::toMap($new['consent.colors'] ?? $this->settings->map('consent.colors')), $new['consent.buttons'] ?? $this->settings->get('consent.buttons'));
        }
        if ($problems !== []) {
            throw new ToolError('invalid_settings', ['n' => count($problems)], ['problems' => array_slice($problems, 0, 20)]);
        }

        return $new;
    }

    /**
     * Põe no ar valores já conferidos.
     *
     * @param array<string, mixed> $new
     *
     * @return array<string, mixed> os mesmos, e a versão do aviso de cookies, se ele mudou
     */
    public function apply(array $new): array
    {
        if (!isset($new['consent.version']) && $this->asksAgain($new)) {
            // Quem aceitou outro texto precisa ser perguntado de novo: a escolha vale para a versão que a pessoa leu.
            $version = Clock::now()->format('YmdHis');
            // Duas mudanças no mesmo segundo também são dois textos.
            while ($version === $this->settings->str('consent.version') || isset(Data::toMap($this->settings->internal('consent_texts'))[$version])) {
                $version .= 'b';
            }
            $new['consent.version'] = $version;
        }
        foreach ($new as $k => $v) {
            $this->settings->set($k, $v);
        }
        if (isset($new['consent.version'])) {
            // Guarda o texto de cada versão: o registro de consentimento aponta para ele.
            $this->settings->setInternal('consent_texts', array_slice([$this->settings->str('consent.version') => Json::encode($this->notice([]))] + Data::toMap($this->settings->internal('consent_texts')), 0, 50, true));
        }
        // Configuração aparece em toda página (nome, menus, idioma): o cache recomeça.
        $this->db->afterCommit(fn () => $this->cache->clear());

        return $new;
    }

    /**
     * Tudo que a pessoa lê antes de escolher, com o que está para ser gravado: os textos, os rótulos e as empresas que recebem dados.
     * Da categoria de preferências, só quando ela está ligada.
     *
     * @param array<string, mixed> $new
     *
     * @return array{text: array<string, mixed>, buttons: array<string, mixed>, companies: array<string, list<string>>, preferences: bool}
     */
    private function notice(array $new): array
    {
        $asked = ($new['consent.preferences'] ?? $this->settings->bool('consent.preferences')) === true;
        $text = ConsentNotice::text($new['consent.text'] ?? $this->settings->get('consent.text'));
        $companies = $this->tracking->companies(isset($new[Tracking::SETTING]) ? Data::maps($new, Tracking::SETTING) : null);
        if (!$asked) {
            unset($text['categories']['preferences'], $companies['preferences']);
        }

        return ['text' => $text, 'buttons' => array_replace(ConsentNotice::LABELS, Data::toMap($new['consent.button_labels'] ?? $this->settings->map('consent.button_labels'))), 'companies' => $companies, 'preferences' => $asked];
    }

    /**
     * Se publicar o pacote faz o aviso de cookies aparecer de novo para todos.
     */
    public function willAskAgain(Changeset $c): bool
    {
        $new = [];
        foreach ($this->staged->in($c) as $w) {
            if ($w->kind === StagedWrites::SETTING) {
                $new[$w->handle] = $w->after['value'] ?? null;
            }
        }

        return isset($new['consent.version']) || $this->store->with(null, fn (): bool => $this->asksAgain($new));
    }

    /**
     * Outro texto, uma empresa a mais ou uma categoria a mais pedem uma escolha nova. Uma empresa ou uma categoria a menos, não.
     *
     * @param array<string, mixed> $new
     */
    private function asksAgain(array $new): bool
    {
        [$was, $is] = [$this->notice([]), $this->notice($new)];
        if ($is['preferences'] !== $was['preferences']) {
            if ($is['preferences']) {
                return true;
            }
            $was = $this->notice(['consent.preferences' => false]);
        }
        foreach ($is['companies'] as $category => $list) {
            if (array_diff($list, $was['companies'][$category] ?? []) !== []) {
                return true;
            }
        }

        return Json::canonical([$was['text'], $was['buttons']]) !== Json::canonical([$is['text'], $is['buttons']]);
    }

    /** Se quem visita vê aceitar e recusar com cores diferentes. */
    public function uneven(): bool
    {
        return ConsentNotice::uneven($this->themes->current(), $this->settings->str('consent.surface'), $this->settings->map('consent.colors'), $this->settings->get('consent.buttons'));
    }

    /**
     * O que espera pela categoria de preferências enquanto ela está desligada, e por isso nunca carrega.
     *
     * @return array{services: list<string>, plugins: list<string>}
     */
    public function waiting(): array
    {
        $off = !$this->settings->bool('consent.preferences');

        return ['services' => $off ? $this->tracking->needing('preferences') : [], 'plugins' => $off ? $this->scripts->needing('preferences') : []];
    }

    /**
     * O que foi gravado e não vai funcionar como parece.
     *
     * @param array<string, mixed> $new
     * @param Changeset|null $c o pacote em que a mudança espera: os avisos são os de quando ele for publicado
     *
     * @return list<string>
     */
    public function warnings(array $new, ?Changeset $c = null): array
    {
        if ($c !== null) {
            return $this->store->with($c->id, fn (): array => $this->warnings($new));
        }
        $on = array_filter($this->tracking->items(), static fn (array $i): bool => Data::bool($i, 'enabled'));
        $out = [];
        if ($on !== [] && (isset($new[Tracking::SETTING]) || isset($new['consent.enabled'])) && !$this->settings->bool('consent.enabled')) {
            $out[] = 'the cookie notice is off (consent.enabled), so nobody can accept and no tracking service ever loads';
        }
        foreach (isset($new[Tracking::SETTING]) ? $on : [] as $i) {
            $host = $this->config->host();
            if (!in_array($host, Data::strings($i, 'hosts'), true) && array_filter(Data::strings($i, 'hosts'), static fn (string $h): bool => str_starts_with($h, '*.') && str_ends_with($host, substr($h, 1))) === []) {
                $out[] = 'integration "' . Data::str($i, 'id') . "\" does not list $host, the domain of this site, so it does not run here";
            }
        }
        foreach (isset($new[Tracking::SETTING]) ? $this->tracking->doubled() : [] as $d) {
            $out[] = "{$d['provider']} is on by itself (integration \"{$d['id']}\") and inside the container of \"{$d['manager']}\". On a page with both, each visit counts twice: keep one of them";
        }
        if (isset($new[Tracking::SETTING])) {
            foreach ($on as $i) {
                array_push($out, ...$this->targets->missing($i));
            }
            foreach ($this->outdated() as $id => $problem) {
                $out[] = "integration \"$id\" was saved before a rule changed and stays as it was, but it cannot be saved like this again: $problem";
            }
            foreach ($this->unmeasured() as $id => $pages) {
                $out[] = "integration \"$id\" does not load on " . implode(', ', array_slice($pages, 0, 5)) . ', because a form there asks for a password and the script of the company sees what is typed. If the owner agrees with that, send "password_pages": true for it';
            }
        }
        foreach (isset($new['links.campaign_params']) ? $this->tracking->orphans() : [] as $id) {
            $out[] = "an event of integration \"$id\" reads with {query:...} a name that is no longer in links.campaign_params, so that parameter is left out";
        }
        if ((isset($new['consent.buttons']) || isset($new['consent.colors']) || isset($new['consent.surface'])) && $this->uneven()) {
            $out[] = 'accept_all and reject_all have different colors. A person pushed to accept did not choose freely, and a data protection authority may not take it as consent: tell the owner, and prefer the same colors for both';
        }
        $waiting = isset($new[Tracking::SETTING]) || isset($new['consent.preferences']) ? $this->waiting() : ['services' => [], 'plugins' => []];
        foreach ($waiting['services'] as $id) {
            $out[] = "integration \"$id\" is in the preferences category, which is off (consent.preferences), so it never loads";
        }
        foreach ($waiting['plugins'] as $slug) {
            $out[] = "plugin \"$slug\" has a script in the preferences category, which is off (consent.preferences), so it never loads";
        }

        return $out;
    }

    /**
     * Os serviços ligados que valeriam em uma página com campo de senha, e por isso não carregam nela.
     *
     * @return array<string, list<string>> id do serviço => endereços das páginas
     */
    public function unmeasured(): array
    {
        $out = [];
        $pages = null;
        foreach ($this->tracking->items() as $i) {
            if (Data::bool($i, 'enabled') && !Data::bool($i, 'password_pages')) {
                $pages ??= $this->targets->passwordPages();
                $here = array_values(array_filter($pages, static fn (string $p): bool => Tracking::onRoute(Data::strings($i, 'routes'), $p)));
                if ($here !== []) {
                    $out[Data::str($i, 'id')] = $here;
                }
            }
        }

        return $out;
    }

    /** @return array<string, string> os serviços gravados antes de uma regra que hoje os recusaria: id => o problema */
    public function outdated(): array
    {
        $out = [];
        foreach ($this->tracking->items() as $i) {
            [, $problems] = TrackingRules::read([$i], $this->config->host(), self::names($this->settings->str('links.campaign_params')));
            if ($problems !== []) {
                $out[Data::str($i, 'id')] = str_replace('integrations.tracking.0.', '', $problems[0]['field']) . ': ' . $problems[0]['problem'];
            }
        }

        return $out;
    }

    /** @return list<string> nomes separados por vírgula ou espaço */
    public static function names(string $s): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', trim($s), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /** @return array{bool, mixed} */
    private function check(string $k, mixed $v): array
    {
        $stored = $this->settings->get($k);
        switch ($k) {
            case 'consent.text':
                return ConsentNotice::readText($v, $stored);
            case 'consent.button_labels':
                return ConsentNotice::readLabels($v, Data::toMap($stored));
            case 'consent.colors':
                return ConsentNotice::readColors($v, Data::toMap($stored));
            case 'consent.fonts':
                return ConsentNotice::readFonts($v, Data::toMap($stored), $this->themes->current());
            case 'consent.card':
                return ConsentNotice::readCard($v, $stored);
            case 'consent.buttons':
                return ConsentNotice::readButtons($v, $stored);
        }
        $default = Settings::DEFAULTS[$k];
        if (is_bool($default)) {
            return is_bool($v) ? [true, $v] : [false, 'use true or false'];
        }
        if (is_int($default)) {
            [$min, $max] = self::RANGES[$k] ?? [0, PHP_INT_MAX];

            return is_int($v) && $v >= $min && $v <= $max ? [true, $v] : [false, "use a whole number from $min to $max"];
        }
        if (is_array($default)) {
            $m = Data::toMap($v);
            $extra = array_diff(array_keys($m), array_keys($default));

            return $extra === [] ? [true, array_map(static fn (mixed $x): string => Text::clean(Data::toStr($x), 300), array_replace($this->settings->map($k), $m))] : [false, 'unknown keys: ' . implode(', ', $extra) . '. Use: ' . implode(', ', array_keys($default))];
        }
        if (!is_string($v)) {
            return [false, 'use text'];
        }
        $s = Text::clean($v, 500);

        return match ($k) {
            'site.name' => $s === '' ? [false, 'cannot be empty'] : [true, mb_substr($s, 0, 120)],
            'site.locale' => in_array($s, Translator::LOCALES, true) ? [true, $s] : [false, 'use one of: ' . implode(', ', Translator::LOCALES)],
            'site.timezone' => in_array($s, \DateTimeZone::listIdentifiers(), true) ? [true, $s] : [false, 'use a name such as America/Sao_Paulo'],
            'site.logo', 'site.logo_dark', 'site.social_image' => $s === '' || $this->media->exists($s) ? [true, $s] : [false, 'no image with this id. Use media_search or media_upload'],
            'site.favicon' => $s === '' || (in_array($this->media->find($s)->mime ?? '', self::ICONS, true) && !($this->media->find($s)?->restricted() ?? true)) ? [true, $s] : [false, 'use the id of a public image in SVG, PNG, WebP or ICO. A square PNG of 512 by 512 works everywhere, iPhone included'],
            'consent.layout' => in_array($s, ConsentNotice::LAYOUTS, true) ? [true, $s] : [false, 'use one of: ' . implode(', ', ConsentNotice::LAYOUTS)],
            'consent.surface' => in_array($s, ConsentNotice::SURFACES, true) ? [true, $s] : [false, 'use one of: ' . implode(', ', ConsentNotice::SURFACES)],
            'links.campaign_hosts' => self::normal(CampaignLinks::hosts($s)),
            'links.campaign_params' => self::normal(CampaignLinks::params($s, Data::toStr($stored))),
            'links.campaign_cookies' => self::normal(CampaignLinks::cookies($s)),
            'links.campaign_cookie_domain' => self::normal(CampaignLinks::domain($s, $this->config->host())),
            'seo.title_pattern' => str_contains($s, '{title}') ? [true, $s] : [false, 'must contain {title}'],
            'consent.version' => preg_match('/^[A-Za-z0-9_-]{1,20}$/D', $s) === 1 ? [true, $s] : [false, 'use up to 20 letters, numbers, - or _'],
            'privacy.policy_path', 'members.after_login' => $s === '' || (str_starts_with($s, '/') && HtmlCleaner::safeLink($s)) ? [true, $s] : [false, 'use a path of this site, for example /privacy'],
            default => [true, $s],
        };
    }

    /**
     * @param array{string, string} $read
     *
     * @return array{bool, string}
     */
    private static function normal(array $read): array
    {
        return $read[1] === '' ? [true, $read[0]] : [false, $read[1]];
    }
}
