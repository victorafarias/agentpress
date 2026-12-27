<?php

declare(strict_types=1);

namespace AgentPress\Settings;

use AgentPress\Database\Db;
use AgentPress\I18n\Translator;
use AgentPress\Mcp\ToolError;
use AgentPress\Media\MediaLibrary;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Site\PageCache;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Query;
use AgentPress\Support\Text;

/** Alterações de configuração feitas por agentes: só as que não mexem em acesso, envio de e-mail ou sistema. */
final readonly class SettingsEditor
{
    /** Só o proprietário muda, pelo painel: senha de e-mail e atualização automática não são decisão do agente. */
    public const OWNER_ONLY = ['mail.transport', 'mail.smtp_host', 'mail.smtp_port', 'mail.smtp_user', 'mail.smtp_password', 'mail.per_minute', 'mail.per_day', 'mail.from_address', 'system.auto_security_updates', 'system.update_url', 'privacy.audit_months', 'forms.notify_to', 'forms.remote_hosts', 'forms.turnstile_site_key', 'forms.turnstile_secret', 'links.campaign_hosts', 'links.campaign_cookies', 'fonts.provider'];
    private const RANGES = ['analytics.retention_days' => [7, 400], 'forms.retention_days' => [1, 1825]];

    public function __construct(private Settings $settings, private MediaLibrary $media, private PageCache $cache, private Db $db)
    {
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed> valores novos
     */
    public function save(array $in): array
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
            [$ok, $value] = $this->check($k, $v);
            if ($ok) {
                $new[$k] = $value;
            } else {
                $problems[] = ['field' => $k, 'problem' => is_string($value) ? $value : 'invalid value'];
            }
        }
        if ($problems !== []) {
            throw new ToolError('invalid_settings', ['n' => count($problems)], ['problems' => $problems]);
        }
        if (array_key_exists('consent.text', $new) && $new['consent.text'] !== $this->settings->str('consent.text') && !isset($new['consent.version'])) {
            // Quem aceitou outro texto precisa ser perguntado de novo: a escolha vale para a versão que a pessoa leu.
            $new['consent.version'] = Clock::now()->format('YmdHis');
        }
        foreach ($new as $k => $v) {
            $this->settings->set($k, $v);
        }
        if (isset($new['consent.version']) || isset($new['consent.text'])) {
            // Guarda o texto de cada versão: o registro de consentimento aponta para ele.
            $this->settings->setInternal('consent_texts', array_slice([$this->settings->str('consent.version') => $this->settings->str('consent.text')] + Data::toMap($this->settings->internal('consent_texts')), 0, 50, true));
        }
        // Configuração aparece em toda página (nome, menus, idioma): o cache recomeça.
        $this->db->afterCommit(fn () => $this->cache->clear());

        return $new;
    }

    /** @return list<string> nomes separados por vírgula ou espaço */
    public static function names(string $s): array
    {
        return array_values(array_unique(preg_split('/[\s,;]+/', trim($s), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }

    /** @return array{bool, mixed} */
    private function check(string $k, mixed $v): array
    {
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
        $s = Text::clean($v, $k === 'consent.text' ? 1200 : 500);

        return match ($k) {
            'site.name' => $s === '' ? [false, 'cannot be empty'] : [true, mb_substr($s, 0, 120)],
            'site.locale' => in_array($s, Translator::LOCALES, true) ? [true, $s] : [false, 'use one of: ' . implode(', ', Translator::LOCALES)],
            'site.timezone' => in_array($s, \DateTimeZone::listIdentifiers(), true) ? [true, $s] : [false, 'use a name such as America/Sao_Paulo'],
            'site.logo', 'site.logo_dark', 'site.social_image' => $s === '' || $this->media->exists($s) ? [true, $s] : [false, 'no image with this id. Use media_search or media_upload'],
            'seo.title_pattern' => str_contains($s, '{title}') ? [true, $s] : [false, 'must contain {title}'],
            'consent.version' => preg_match('/^[A-Za-z0-9_-]{1,20}$/D', $s) === 1 ? [true, $s] : [false, 'use up to 20 letters, numbers, - or _'],
            'privacy.policy_path', 'members.after_login' => $s === '' || (str_starts_with($s, '/') && HtmlCleaner::safeLink($s)) ? [true, $s] : [false, 'use a path of this site, for example /privacy'],
            'links.campaign_params' => ($wrong = Query::wrongNames(self::names($s))) === '' ? [true, implode(', ', self::names($s))] : [false, $wrong],
            default => [true, $s],
        };
    }
}
