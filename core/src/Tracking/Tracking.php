<?php

declare(strict_types=1);

namespace AgentPress\Tracking;

use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Plugins\Scripts;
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
     * @param bool $password a página tem um campo de senha
     */
    public function html(PageState $s, string $host, string $path, bool $password = false): string
    {
        // Na prévia ficam só os dados, com uma marca que nenhum script lê: quem revisa confere os serviços e os eventos, e nada é enviado.
        $live = !$s->preview;
        $out = '';
        $data = [];
        $names = SettingsEditor::names($this->settings->str('links.campaign_params'));
        foreach ($this->items() as $i) {
            $def = Providers::find(Data::str($i, 'provider'));
            // O script de fora vê a página inteira, e com ela o que se digita. Onde há senha, só entra o que o dono do site liberou.
            if ($password && !Data::bool($i, 'password_pages')) {
                continue;
            }
            if ($def === null || !Data::bool($i, 'enabled') || !self::onHost(Data::strings($i, 'hosts'), $host) || !self::onRoute(Data::strings($i, 'routes'), $path)) {
                continue;
            }
            $config = Data::map($i, 'config');
            $events = [];
            foreach (Data::maps($i, 'events') as $e) {
                if (self::onRoute(Data::strings($e, 'routes'), $path)) {
                    $events[] = ['on' => Data::str($e, 'on', 'pageview'), 'name' => Data::str($e, 'name'), 'params' => (object) Markers::current(Data::map($e, 'params'), $names)] + array_intersect_key($e, ['selector' => 1, 'depths' => 1, 'form' => 1, 'once' => 1]);
                }
            }
            foreach ($live ? self::origins($i) : [] as $directive => $list) {
                foreach ($list as $o) {
                    $s->allow($o, $directive);
                }
            }
            $data[] = ['id' => Data::str($i, 'id'), 'provider' => Data::str($i, 'provider'), 'config' => (object) array_diff_key($config, ['origins' => 1, 'cookies' => 1, 'services' => 1, 'others' => 1]), 'events' => $events];
            $out .= !$live ? '' : '<template data-script="' . htmlspecialchars($this->config->basePath() . '/assets/' . $def['script'] . '?v=' . Version::asset($this->paths->public . '/assets/' . $def['script'])) . '" data-categoria="' . implode(' ', array_map(static fn (string $c): string => Scripts::CATEGORIES[$c] ?? 'marketing', self::needs($i))) . '" data-item="' . htmlspecialchars(Data::str($i, 'id')) . '"></template>';
        }

        return $data === [] ? '' : '<script type="application/json" ' . ($live ? 'data-ap-tracking' : 'data-ap-tracking-previa') . '>' . Json::encode($data, JSON_HEX_TAG | JSON_HEX_AMP) . '</script>' . $out;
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
    public static function onRoute(array $routes, string $path): bool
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
        foreach (Data::strings($i, 'config.services') as $service) {
            foreach (Providers::find($service)['origins'] ?? [] as $d => $list) {
                $out[$d] = [...$out[$d] ?? [], ...$list];
            }
        }
        foreach ([Data::map($i, 'config.origins'), ...array_map(static fn (array $o): array => Data::map($o, 'origins'), Data::maps($i, 'config.others'))] as $own) {
            foreach ($own as $k => $list) {
                $d = Providers::DIRECTIVES[$k] ?? 'connect-src';
                $out[$d] = [...$out[$d] ?? [], ...array_values(array_filter(is_array($list) ? $list : [], is_string(...)))];
            }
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
     * As categorias que a pessoa precisa ter aceitado, todas, para o item carregar. Um contêiner não separa o que traz: com um serviço de cada
     * categoria, ele só entra para quem aceitou as duas.
     *
     * @param array<string, mixed> $i
     *
     * @return list<string>
     */
    public static function needs(array $i): array
    {
        if (Data::str($i, 'provider') !== Providers::MANAGER) {
            return [in_array(Data::str($i, 'category'), TrackingRules::CATEGORIES, true) ? Data::str($i, 'category') : 'marketing'];
        }
        $found = [...array_map(static fn (string $s): string => Providers::find($s)['category'] ?? 'statistics', Data::strings($i, 'config.services')), ...array_map(static fn (array $o): string => Data::str($o, 'category', 'marketing'), Data::maps($i, 'config.others'))];

        return array_values(array_intersect(TrackingRules::CATEGORIES, $found)) ?: ['marketing'];
    }

    /**
     * Quem recebe dados por meio do item, em que categoria e com que cookies. Um serviço ligado direto é uma empresa só. Um contêiner são as que ele traz,
     * e o Google, que entrega o próprio contêiner.
     *
     * @param array<string, mixed> $i
     *
     * @return list<array{company: string, category: string, known: list<array{string, string, int}>, own: list<array<string, mixed>>}>
     */
    private static function parts(array $i): array
    {
        $def = Providers::find(Data::str($i, 'provider'));
        $out = [];
        foreach (self::needs($i) as $c) {
            $out[] = ['company' => self::company($i), 'category' => $c, 'known' => $def['cookies'] ?? [], 'own' => Data::maps($i, 'config.cookies')];
        }
        foreach (Data::strings($i, 'config.services') as $s) {
            $def = Providers::find($s);
            if ($def !== null) {
                $out[] = ['company' => $def['company'], 'category' => $def['category'] ?? 'statistics', 'known' => $def['cookies'], 'own' => []];
            }
        }
        foreach (Data::maps($i, 'config.others') as $o) {
            $out[] = ['company' => Data::str($o, 'name'), 'category' => Data::str($o, 'category', 'marketing'), 'known' => [], 'own' => Data::maps($o, 'cookies')];
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $i
     *
     * @return list<string> todas as empresas do item
     */
    public static function names(array $i): array
    {
        return array_values(array_unique(array_column(self::parts($i), 'company')));
    }

    /**
     * Serviços ligados direto que também foram declarados em um contêiner, nas mesmas páginas: cada visita seria contada duas vezes.
     *
     * @return list<array{manager: string, id: string, provider: string}>
     */
    public function doubled(): array
    {
        $on = array_filter($this->items(), static fn (array $i): bool => Data::bool($i, 'enabled'));
        $out = [];
        foreach ($on as $m) {
            foreach ($on as $i) {
                if (in_array(Data::str($i, 'provider'), Data::strings($m, 'config.services'), true) && self::meet($m, $i)) {
                    $out[] = ['manager' => Data::str($m, 'id'), 'id' => Data::str($i, 'id'), 'provider' => Data::str($i, 'provider')];
                }
            }
        }

        return $out;
    }

    /** @return list<string> os itens ligados com um evento que lê do endereço um nome que saiu de links.campaign_params */
    public function orphans(): array
    {
        $names = SettingsEditor::names($this->settings->str('links.campaign_params'));

        return array_values(array_map(static fn (array $i): string => Data::str($i, 'id'), array_filter($this->items(), static fn (array $i): bool => Data::bool($i, 'enabled') && array_filter(Data::maps($i, 'events'), static fn (array $e): bool => Markers::current(Data::map($e, 'params'), $names) !== Data::map($e, 'params')) !== [])));
    }

    /**
     * Se o Google descarta um evento deste item. "GT-" é o nome da tag, e não de uma conta que recebe: chega só o que a tag mede sozinha
     * e o evento que diz outro destino em send_to.
     *
     * @param array<string, mixed> $i
     * @param array<string, mixed> $e
     */
    public static function drops(array $i, array $e): bool
    {
        $id = Data::str($i, 'config.measurement_id');
        $to = Data::map($e, 'params')['send_to'] ?? $id;

        return str_starts_with($id, 'GT-') && array_filter(is_array($to) ? $to : [$to], static fn (mixed $t): bool => !str_starts_with(Data::toStr($t), 'GT-')) === [];
    }

    /** @return array<string, list<string>> os itens ligados => os eventos deles que o Google descarta */
    public function dropped(): array
    {
        $out = [];
        foreach ($this->items() as $i) {
            $lost = array_filter(Data::bool($i, 'enabled') ? Data::maps($i, 'events') : [], static fn (array $e): bool => self::drops($i, $e));
            if ($lost !== []) {
                $out[Data::str($i, 'id')] = array_values(array_unique(array_map(static fn (array $e): string => Data::str($e, 'name'), $lost)));
            }
        }

        return $out;
    }

    /** @return list<string> os itens ligados que recebem um evento pedido por window.agentpress.track() */
    public function receiving(string $event): array
    {
        return array_values(array_map(static fn (array $i): string => Data::str($i, 'id'), array_filter($this->items(), static fn (array $i): bool => Data::bool($i, 'enabled') && array_filter(Data::maps($i, 'events'), static fn (array $e): bool => Data::str($e, 'on') === 'custom' && Data::str($e, 'name') === $event && !self::drops($i, $e)) !== [])));
    }

    /** @return list<string> os itens ligados que pedem uma categoria */
    public function needing(string $category): array
    {
        return array_values(array_map(static fn (array $i): string => Data::str($i, 'id'), array_filter($this->items(), static fn (array $i): bool => Data::bool($i, 'enabled') && in_array($category, self::needs($i), true))));
    }

    /**
     * Se dois itens podem valer na mesma página. Na dúvida, sim: é só um aviso.
     *
     * @param array<string, mixed> $a
     * @param array<string, mixed> $b
     */
    private static function meet(array $a, array $b): bool
    {
        $any = static function (string $field, \Closure $same) use ($a, $b): bool {
            foreach (Data::strings($a, $field) as $x) {
                foreach (Data::strings($b, $field) as $y) {
                    if ($same($x, $y)) {
                        return true;
                    }
                }
            }

            return false;
        };
        $path = static fn (string $r): string => strstr($r, '*', true) ?: $r;

        return $any('hosts', static fn (string $x, string $y): bool => self::onHost([$x], ltrim($y, '*.')) || self::onHost([$y], ltrim($x, '*.')) || $x === $y)
            && $any('routes', static fn (string $x, string $y): bool => self::onRoute([$x], $y) || self::onRoute([$y], $x) || (str_contains($x, '*') && str_contains($y, '*') && (str_starts_with($path($x), $path($y)) || str_starts_with($path($y), $path($x)))));
    }

    /**
     * Quem recebe dados em cada categoria, para o aviso de cookies.
     *
     * @param list<array<string, mixed>>|null $items a lista ainda não gravada, para comparar
     *
     * @return array{statistics: list<string>, marketing: list<string>, preferences: list<string>}
     */
    public function companies(?array $items = null): array
    {
        $out = ['statistics' => [], 'marketing' => [], 'preferences' => []];
        foreach ($items ?? $this->items() as $i) {
            if (Data::bool($i, 'enabled')) {
                foreach (self::parts($i) as $p) {
                    $out[isset($out[$p['category']]) ? $p['category'] : 'marketing'][] = $p['company'];
                }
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
            foreach (self::parts($i) as $p) {
                $about = ['company' => $p['company'], 'category' => $p['category']];
                foreach ($p['known'] as [$name, $purpose, $days]) {
                    $out[$about['company'] . $name] = ['name' => $name] + $about + ['purpose' => $this->t->t('site.tracking_' . $purpose, [], $l), 'days' => $days];
                }
                foreach ($p['own'] as $c) {
                    $out[$about['company'] . Data::str($c, 'name')] = ['name' => Data::str($c, 'name')] + $about + ['purpose' => Data::str($c, 'purpose'), 'days' => Data::int($c, 'days')];
                }
            }
        }

        return array_values($out);
    }
}
