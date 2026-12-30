<?php

declare(strict_types=1);

namespace AgentPress\Settings;

use AgentPress\Analytics\ConsentNotice;
use AgentPress\Content\StagedWrites;
use AgentPress\Database\Db;
use AgentPress\Log\Redactor;
use AgentPress\Security\Crypto;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/** Configurações do site. As marcadas como segredo são cifradas e nunca saem por MCP, log ou painel. */
final class Settings
{
    /** Padrões e tipos. As que começam com "_" são internas. */
    public const DEFAULTS = [
        'site.name' => 'Meu site',
        'site.description' => '',
        'site.locale' => 'pt-BR',
        'site.timezone' => 'America/Sao_Paulo',
        'site.logo' => '',
        'site.logo_dark' => '',
        'site.social_image' => '',
        'site.favicon' => '',
        'site.header_menu' => 'principal',
        'site.footer_menu' => 'rodape',
        'site.footer_text' => '',
        'seo.title_pattern' => '{title} | {site}',
        'seo.index' => true,
        'seo.organization' => ['type' => 'Organization', 'name' => '', 'phone' => '', 'email' => '', 'address' => ''],
        'privacy.controller' => '',
        'privacy.contact' => '',
        'privacy.policy_path' => '',
        'privacy.audit_months' => 12,
        'consent.enabled' => true,
        'consent.version' => '1',
        'consent.text' => ConsentNotice::TEXT,
        'consent.button_labels' => ConsentNotice::LABELS,
        'consent.layout' => 'bar',
        'consent.surface' => 'auto',
        'consent.colors' => ConsentNotice::COLORS,
        'consent.fonts' => ConsentNotice::FONTS,
        'consent.card' => ConsentNotice::CARD,
        'consent.hide_title' => false,
        'consent.buttons' => ConsentNotice::BUTTONS,
        'consent.close_button' => false,
        'consent.blocking' => false,
        'consent.preferences' => false,
        'analytics.enabled' => true,
        'analytics.count_without_consent' => true,
        'analytics.retention_days' => 90,
        'forms.retention_days' => 180,
        'forms.notify_to' => '',
        'forms.remote_hosts' => '',
        'forms.turnstile_site_key' => '',
        'forms.turnstile_secret' => '',
        'links.campaign_hosts' => '',
        'links.campaign_params' => '',
        'links.campaign_cookies' => '',
        'links.campaign_cookie_domain' => '',
        'integrations.tracking' => [],
        'fonts.provider' => '',
        'members.registration' => false,
        'members.after_login' => '/',
        'mail.transport' => 'hosting',
        'mail.from_name' => '',
        'mail.from_address' => '',
        'mail.smtp_host' => '',
        'mail.smtp_port' => 587,
        'mail.smtp_user' => '',
        'mail.smtp_password' => '',
        'mail.per_minute' => 10,
        'mail.per_day' => 100,
        'system.auto_security_updates' => true,
        'system.update_url' => 'https://github.com/victorafarias/agentpress/releases/latest/download/agentpress-atualizacao.json',
    ];
    public const SECRETS = ['mail.smtp_password', 'forms.turnstile_secret'];

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function __construct(private readonly Db $db, private readonly Crypto $crypto, private readonly StagedWrites $staged)
    {
    }

    /** O valor que vale agora: o do pacote em prévia, se ele muda este, ou o do site. */
    public function get(string $name): mixed
    {
        $staged = $this->staged->visible(StagedWrites::SETTING)[$name] ?? null;

        return $staged === null ? $this->live($name) : ($staged['value'] ?? null);
    }

    /** O valor no ar, também durante a prévia. */
    public function live(string $name): mixed
    {
        $this->cache ??= $this->load();

        return array_key_exists($name, $this->cache) ? $this->cache[$name] : (self::DEFAULTS[$name] ?? null);
    }

    public function str(string $name): string
    {
        return Data::toStr($this->get($name));
    }

    public function int(string $name): int
    {
        return Data::toInt($this->get($name));
    }

    public function bool(string $name): bool
    {
        return (bool) $this->get($name);
    }

    /** @return array<string, mixed> */
    public function map(string $name): array
    {
        return Data::toMap($this->get($name));
    }

    public function set(string $name, mixed $value): void
    {
        $secret = in_array($name, self::SECRETS, true);
        $stored = $secret ? ['c' => base64_encode($this->crypto->encrypt(Data::toStr($value), 'config'))] : $value;
        $this->db->exec(
            'INSERT INTO {settings} (name, value, is_secret, autoload, updated_at) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
            [$name, Json::encode($stored), $secret ? 1 : 0, str_starts_with($name, '_') ? 0 : 1, Clock::sql()],
        );
        if ($this->cache !== null) {
            $this->cache[$name] = $value;
        }
    }

    /**
     * Lê de novo uma configuração e segura a linha dela até o fim da transação: quem muda só uma parte do valor não grava por cima de uma mudança
     * que chegou no meio.
     */
    public function hold(string $name): void
    {
        $read = fn (): mixed => $this->db->value('SELECT value FROM {settings} WHERE name = ? FOR UPDATE', [$name]);
        $v = $read();
        if ($v === null) {
            // Nunca gravada: sem linha não há o que travar.
            $this->db->exec('INSERT IGNORE INTO {settings} (name, value, is_secret, autoload, updated_at) VALUES (?, ?, 0, 1, ?)', [$name, Json::encode(self::DEFAULTS[$name] ?? null), Clock::sql()]);
            $v = $read();
        }
        $this->cache ??= $this->load();
        $this->cache[$name] = is_string($v) ? json_decode($v, true) : null;
    }

    /** Valor interno (nome com "_"), lido direto do banco. */
    public function internal(string $name): mixed
    {
        $v = $this->db->value('SELECT value FROM {settings} WHERE name = ?', ['_' . $name]);

        return is_string($v) ? json_decode($v, true) : null;
    }

    public function setInternal(string $name, mixed $value): void
    {
        $this->set('_' . $name, $value);
    }

    /**
     * O que pode ser mostrado a um agente ou no painel. Segredo vira só "definido ou não".
     *
     * @return array<string, mixed>
     */
    public function visible(): array
    {
        $out = [];
        foreach (array_keys(self::DEFAULTS) as $k) {
            $out[$k] = in_array($k, self::SECRETS, true) ? ['is_set' => $this->str($k) !== ''] : ($k === 'consent.text' ? ConsentNotice::text($this->get($k)) : $this->get($k));
        }

        return $out;
    }

    public function forget(): void
    {
        $this->cache = null;
    }

    /** @return array<string, mixed> */
    private function load(): array
    {
        $out = [];
        foreach ($this->db->rows('SELECT name, value, is_secret FROM {settings} WHERE autoload = 1') as $r) {
            $v = json_decode(Data::str($r, 'value'), true);
            if (Data::int($r, 'is_secret') === 1) {
                $v = $this->crypto->decrypt((string) base64_decode(Data::str(Data::toMap($v), 'c'), true), 'config') ?? '';
                Redactor::register($v);
            }
            $out[Data::str($r, 'name')] = $v;
        }

        return $out;
    }
}
