<?php

declare(strict_types=1);

namespace AgentPress\Tracking;

use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Settings\CampaignLinks;
use AgentPress\Settings\Settings;
use AgentPress\Settings\SettingsEditor;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Theme\PageState;

/**
 * Medição e anúncios de outras empresas, ligados por configuração. A página leva só os dados e a marca de cada serviço:
 * quem os inicia é um arquivo do próprio sistema, e só no navegador de quem aceitou a categoria.
 */
final readonly class Tracking
{
    public const SETTING = 'integrations.tracking';

    /** Como em themes/base/assets/visita.ts, menos "ref", que só é gravado quando o proprietário diz em qual cookie. */
    private const CAMPAIGN = ['utm_*', 'gclid', 'fbclid', 'ttclid', 'msclkid', 'gbraid', 'wbraid'];

    public function __construct(private Settings $settings, private Config $config, private Paths $paths, private Translator $t)
    {
    }

    /** @return list<array<string, mixed>> */
    public function items(): array
    {
        return array_values(array_filter(Data::maps([self::SETTING => $this->settings->get(self::SETTING)], self::SETTING), static fn (array $i): bool => Providers::find(Data::str($i, 'provider')) !== null));
    }

    /**
     * As marcas para o fim da página. As origens entram na política de conteúdo só das páginas em que o serviço vale.
     *
     * @param string $host domínio por onde a página foi pedida: a cópia de teste do site não dispara nada
     */
    public function html(PageState $s, string $host, string $path): string
    {
        $out = '';
        $data = [];
        foreach ($this->items() as $i) {
            $def = Providers::find(Data::str($i, 'provider'));
            if ($def === null || !Data::bool($i, 'enabled') || !self::onHost(Data::strings($i, 'hosts'), $host) || !self::onRoute(Data::strings($i, 'routes'), $path)) {
                continue;
            }
            $config = Data::map($i, 'config');
            $events = [];
            foreach (Data::maps($i, 'events') as $e) {
                if (self::onRoute(Data::strings($e, 'routes'), $path)) {
                    $events[] = ['name' => Data::str($e, 'name'), 'params' => (object) Data::map($e, 'params')];
                }
            }
            foreach (self::origins($i) as $directive => $list) {
                foreach ($list as $o) {
                    $s->allow($o, $directive);
                }
            }
            $data[] = ['id' => Data::str($i, 'id'), 'provider' => Data::str($i, 'provider'), 'config' => (object) array_diff_key($config, ['origins' => 1, 'cookies' => 1]), 'events' => $events];
            $out .= '<template data-script="' . htmlspecialchars($this->config->basePath() . '/assets/' . $def['script'] . '?v=' . Version::asset($this->paths->public . '/assets/' . $def['script'])) . '" data-categoria="' . (Data::str($i, 'category') === 'statistics' ? 'estatisticas' : 'marketing') . '" data-item="' . htmlspecialchars(Data::str($i, 'id')) . '"></template>';
        }

        return $data === [] ? '' : '<script type="application/json" data-ap-tracking>' . Json::encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . $out;
    }

    /** @param list<string> $hosts */
    private static function onHost(array $hosts, string $host): bool
    {
        $host = mb_strtolower($host);
        foreach ($hosts as $h) {
            if ($h === $host || (str_starts_with($h, '*.') && str_ends_with($host, substr($h, 1)))) {
                return true;
            }
        }

        return false;
    }

    /** @param list<string> $routes */
    private static function onRoute(array $routes, string $path): bool
    {
        foreach ($routes as $r) {
            if (preg_match('#^' . str_replace('\*', '.*', preg_quote($r, '#')) . '$#Dsu', mb_strtolower($path)) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $i
     *
     * @return array<string, list<string>> diretiva => endereços
     */
    public static function origins(array $i): array
    {
        $out = Providers::find(Data::str($i, 'provider'))['origins'] ?? [];
        foreach (['script_url' => ['script-src', 'connect-src'], 'url' => ['script-src', 'connect-src', 'img-src']] as $k => $directives) {
            if (preg_match('#^https://[a-z0-9.-]+#i', Data::str($i, 'config.' . $k), $m) === 1) {
                foreach ($directives as $d) {
                    $out[$d][] = strtolower($m[0]);
                }
            }
        }
        foreach (Data::map($i, 'config.origins') as $k => $list) {
            $d = Providers::DIRECTIVES[$k] ?? 'connect-src';
            $out[$d] = [...$out[$d] ?? [], ...array_values(array_filter(is_array($list) ? $list : [], is_string(...)))];
        }

        return array_map(static fn (array $l): array => array_values(array_unique($l)), $out);
    }

    /** @param array<string, mixed> $i */
    public static function company(array $i): string
    {
        $c = Providers::find(Data::str($i, 'provider'))['company'] ?? '';

        return $c === '' ? Data::str($i, 'config.name') : $c;
    }

    /**
     * Quem recebe dados em cada categoria, para o aviso de cookies.
     *
     * @param list<array<string, mixed>>|null $items a lista ainda não gravada, para comparar
     *
     * @return array{statistics: list<string>, marketing: list<string>}
     */
    public function companies(?array $items = null): array
    {
        $out = ['statistics' => [], 'marketing' => []];
        foreach ($items ?? $this->items() as $i) {
            if (Data::bool($i, 'enabled')) {
                $out[Data::str($i, 'category') === 'statistics' ? 'statistics' : 'marketing'][] = self::company($i);
            }
        }

        return array_map(static function (array $l): array {
            sort($l);

            return array_values(array_unique($l));
        }, $out);
    }

    /**
     * Os cookies que os serviços ligados declaram gravar, e os de campanha, quando o site os grava.
     *
     * @return list<array{name: string, company: string, category: string, purpose: string, days: int}>
     */
    public function cookies(): array
    {
        $l = $this->settings->str('site.locale');
        $out = [];
        $domain = $this->settings->str('links.campaign_cookie_domain');
        if ($domain !== '') {
            // Os do próprio site, quando a campanha fica guardada no domínio.
            $own = CampaignLinks::kept(SettingsEditor::names($this->settings->str('links.campaign_params')), $this->settings->str('links.campaign_cookies'));
            $names = array_values(array_unique(array_values($own + array_combine(self::CAMPAIGN, self::CAMPAIGN))));
            $out[] = ['name' => implode(', ', $names), 'company' => $domain, 'category' => 'marketing', 'purpose' => $this->t->t('site.tracking_campaign', [], $l), 'days' => 90];
        }
        foreach ($this->items() as $i) {
            if (!Data::bool($i, 'enabled')) {
                continue;
            }
            $about = ['company' => self::company($i), 'category' => Data::str($i, 'category')];
            foreach (Providers::find(Data::str($i, 'provider'))['cookies'] ?? [] as [$name, $purpose, $days]) {
                $out[$about['company'] . $name] = ['name' => $name] + $about + ['purpose' => $this->t->t('site.tracking_' . $purpose, [], $l), 'days' => $days];
            }
            foreach (Data::maps($i, 'config.cookies') as $c) {
                $out[$about['company'] . Data::str($c, 'name')] = ['name' => Data::str($c, 'name')] + $about + ['purpose' => Data::str($c, 'purpose'), 'days' => Data::int($c, 'days')];
            }
        }

        return array_values($out);
    }
}
