<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Analytics\Consent;
use AgentPress\Analytics\ConsentNotice;
use AgentPress\Audit\AuditLog;
use AgentPress\Forms\Submissions;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\I18n\Translator;
use AgentPress\Mcp\ToolError;
use AgentPress\Plugins\Versions;
use AgentPress\Settings\Settings;
use AgentPress\Settings\SettingsEditor;
use AgentPress\Support\Data;
use AgentPress\Theme\Themes;
use AgentPress\Tracking\Providers;
use AgentPress\Tracking\ServiceList;
use AgentPress\Tracking\Tracking;
use AgentPress\Tracking\TrackingRules;
use Symfony\Component\HttpFoundation\Response;

/** O aviso de cookies, os serviços de medição e anúncio e os cookies que cada um declara. Vale na hora, como na ferramenta do agente. */
final class CookiesController extends PanelController
{
    /** Campos com lugar próprio na tela. Os outros do config ficam em "outras opções", em JSON. */
    private const OWN = ['measurement_id', 'pixel_id', 'domain', 'url', 'site_id', 'name', 'script_url'];

    /** Os que têm lugar, mas não são um texto só: o número da conta, que muda de nome a cada serviço, o que vai dentro do contêiner e os domínios ligados. */
    private const APART = ['container_id', 'services', 'linker_domains'];

    /** O que se liga e desliga no aviso, além dele mesmo. Desligado é como ele sempre foi. */
    private const SWITCHES = ['hide_title', 'close_button', 'blocking', 'preferences'];

    public function __construct(private readonly Settings $settings, private readonly SettingsEditor $editor, private readonly Tracking $tracking, private readonly ServiceList $services, private readonly Versions $plugins, private readonly AuditLog $audit, private readonly Submissions $submissions, private readonly Translator $t, private readonly Themes $themes)
    {
    }

    #[Route('GET', '/painel/pessoas/cookies', 'panel', 'admin')]
    public function index(): Response
    {
        return $this->screen();
    }

    /**
     * @param array<string, mixed>|null $notice o que preenche o formulário do aviso
     * @param array<string, mixed>|null $service o que preenche o do serviço
     * @param array{chave: string, params: array<string, mixed>}|null $error
     */
    private function screen(?array $notice = null, ?array $service = null, ?array $error = null): Response
    {
        $edit = $this->ctx->query('servico');
        $items = $this->tracking->items();
        if ($service === null && $edit !== '') {
            $found = array_values(array_filter($items, static fn (array $i): bool => $i['id'] === $edit))[0] ?? throw new HttpError(404, 'error.not_found');
            $service = self::fields($found);
        }

        return $this->view->page('pessoas_cookies.twig', [
            'aba' => 'cookies', 'novas' => $this->submissions->unread(), 'ok' => $this->ctx->query('ok'), 'erro' => $error,
            'aviso' => $notice ?? ['enabled' => $this->settings->bool('consent.enabled'), 'layout' => $this->settings->str('consent.layout'), 'surface' => $this->settings->str('consent.surface'), 'text' => ConsentNotice::text($this->settings->get('consent.text')), 'labels' => $this->settings->map('consent.button_labels'), 'colors' => $this->settings->map('consent.colors'), 'fonts' => $this->settings->map('consent.fonts'), 'card' => ConsentNotice::card($this->settings->get('consent.card')), 'buttons' => ConsentNotice::buttons($this->settings->get('consent.buttons'))]
                + array_combine(self::SWITCHES, array_map(fn (string $k): bool => $this->settings->bool('consent.' . $k), self::SWITCHES)),
            'ordens' => ConsentNotice::orders(), 'celular' => ConsentNotice::MOBILE, 'partes' => array_keys(ConsentNotice::BUTTON), 'desigual' => $this->editor->uneven(), 'esperando' => array_merge(...array_values($this->editor->waiting())),
            'proprias' => $own = Data::map($this->themes->current(), 'fonts'), 'letras' => array_merge(array_keys(Themes::FONTS), array_keys($own)),
            'lugares' => ConsentNotice::LAYOUTS, 'fundos' => ConsentNotice::SURFACES, 'botoes' => array_keys(ConsentNotice::LABELS), 'cores' => array_keys(ConsentNotice::COLORS),
            'servicos' => array_map(static fn (array $i): array => $i + ['empresa' => implode(', ', Tracking::names($i)), 'categorias' => Tracking::needs($i)], $items), 'dobrados' => $this->tracking->doubled(), 'antigos' => array_keys($this->editor->outdated()), 'semsenha' => $this->editor->unmeasured(), 'desligado' => !$this->settings->bool('consent.enabled'),
            'form' => $service ?? ['enabled' => true, 'routes' => '/*'], 'provedores' => array_keys(Providers::ALL), 'categorias' => TrackingRules::CATEGORIES, 'dentro' => Providers::MANAGED,
            'cookies' => [...array_map(static fn (string $n, string $c): array => ['name' => $n, 'company' => '', 'category' => $c, 'purpose' => '', 'days' => 180], [Consent::COOKIE, Consent::VISITOR, Consent::SESSION], ['necessary', 'statistics', 'statistics']), ...$this->tracking->cookies(), ...$this->plugins->cookies()],
        ], $error === null ? 200 : 422);
    }

    /**
     * Um serviço guardado, como os campos da tela o mostram.
     *
     * @param array<string, mixed> $i
     *
     * @return array<string, mixed>
     */
    private static function fields(array $i): array
    {
        $config = Data::map($i, 'config');

        return ['antes' => Data::str($i, 'id'), 'id' => Data::str($i, 'id'), 'provider' => Data::str($i, 'provider'), 'enabled' => Data::bool($i, 'enabled'), 'password_pages' => Data::bool($i, 'password_pages'), 'category' => Data::str($i, 'category'), 'account' => Data::str($config, Providers::find(Data::str($i, 'provider'))['id'] ?? ''), 'services' => Data::strings($config, 'services'), 'linker' => implode(', ', Data::strings($config, 'linker_domains'))]
            + array_map(static fn (string $k): string => Data::str($config, $k), array_combine(self::OWN, self::OWN))
            + ['hosts' => implode(', ', Data::strings($i, 'hosts')), 'routes' => implode("\n", Data::strings($i, 'routes')), 'events' => AdjustFields::jsonText($i['events'] ?? null), 'options' => AdjustFields::jsonText(array_filter(array_diff_key($config, array_flip([...self::OWN, ...self::APART])), static fn (mixed $v): bool => $v !== []))];
    }

    #[Route('POST', '/painel/pessoas/cookies', 'panel', 'admin')]
    public function saveNotice(): Response
    {
        $c = $this->ctx;
        $form = ['enabled' => $c->post('enabled') === '1', 'layout' => $c->post('layout'), 'surface' => $c->post('surface'),
            'text' => ['title' => $c->post('title'), 'description' => $c->post('description'), 'categories' => ['statistics' => $c->post('statistics'), 'marketing' => $c->post('marketing'), 'preferences' => $c->post('preferences_text')], 'policy_link_label' => $c->post('policy_link_label')],
            'labels' => $this->posted('label_', array_keys(ConsentNotice::LABELS)), 'colors' => $this->posted('color_', array_keys(ConsentNotice::COLORS)),
            'fonts' => $this->posted('font_', array_keys(ConsentNotice::FONTS)),
            'card' => ['width' => self::pixels($c->post('card_width'), 'width'), 'offset' => self::pixels($c->post('card_offset'), 'offset'), 'mobile' => $c->post('card_mobile') ?: ConsentNotice::CARD['mobile']],
            'buttons' => ['order' => SettingsEditor::names($c->post('order')) ?: ConsentNotice::BUTTONS['order'], 'colors' => array_combine(array_keys(ConsentNotice::BUTTONS['colors']), array_map(fn (string $k): array => $this->posted("button_{$k}_", array_keys(ConsentNotice::BUTTON)), array_keys(ConsentNotice::BUTTONS['colors'])))]]
            + array_combine(self::SWITCHES, array_map(static fn (string $k): bool => $c->post($k) === '1', self::SWITCHES));
        try {
            $this->store(['consent.enabled' => $form['enabled'], 'consent.layout' => $form['layout'], 'consent.surface' => $form['surface'], 'consent.text' => $form['text'], 'consent.button_labels' => $form['labels'], 'consent.colors' => $form['colors'], 'consent.fonts' => $form['fonts'], 'consent.card' => $form['card'], 'consent.buttons' => $form['buttons']]
                + array_combine(array_map(static fn (string $k): string => 'consent.' . $k, self::SWITCHES), array_map(static fn (string $k): bool => $form[$k], self::SWITCHES)));
        } catch (ToolError $e) {
            return $this->screen($form, null, $this->problem($e));
        }

        return $this->redirect('/painel/pessoas/cookies', 'saved');
    }

    /** O número escrito, o de sempre quando o campo está vazio, ou o próprio texto, que a conferência recusa. */
    private static function pixels(string $given, string $which): int|string
    {
        $given = trim($given);

        return $given === '' ? ConsentNotice::CARD[$which] : (ctype_digit($given) && strlen($given) < 6 ? (int) $given : $given);
    }

    /**
     * @param list<string> $names
     *
     * @return array<string, string>
     */
    private function posted(string $prefix, array $names): array
    {
        return array_combine($names, array_map(fn (string $k): string => trim($this->ctx->post($prefix . $k)), $names));
    }

    #[Route('POST', '/painel/pessoas/cookies/servicos', 'panel', 'admin', true)]
    public function saveService(): Response
    {
        $c = $this->ctx;
        $before = $c->post('antes');
        try {
            $this->audit->write($c->actor(), 'settings.updated', 'ok', $c->post('acao') === 'tirar' ? $this->services->remove($before) : $this->services->put($this->service(), $before));
        } catch (ToolError $e) {
            if ($e->error === 'tracking_not_found') {
                throw new HttpError(404, 'error.not_found');
            }
            $form = ['enabled' => $c->post('enabled') === '1', 'password_pages' => $c->post('password_pages') === '1'];
            $form['services'] = $this->inside();
            foreach (['antes', 'id', 'provider', 'category', 'account', 'linker', ...self::OWN, 'hosts', 'routes', 'events', 'options'] as $k) {
                $form[$k] = $c->post($k);
            }

            return $this->screen(null, $form, $this->problem($e));
        }

        return $this->redirect('/painel/pessoas/cookies', 'saved');
    }

    /** @return list<string> os serviços marcados como parte do contêiner */
    private function inside(): array
    {
        return array_values(array_filter(Providers::MANAGED, fn (string $s): bool => $this->ctx->post('dentro_' . $s) === '1'));
    }

    /** @return array<string, mixed> no formato de integrations.tracking */
    private function service(): array
    {
        $c = $this->ctx;
        $provider = $c->post('provider');
        // Só o que o serviço escolhido usa: sem script a tela mostra os campos de todos.
        $own = match ($provider) {
            'plausible' => ['domain', 'script_url'],
            'matomo' => ['url', 'site_id', 'script_url'],
            Providers::CUSTOM => ['name', 'script_url'],
            default => [],
        };
        $config = array_filter(array_combine($own, array_map(static fn (string $k): string => trim($c->post($k)), $own)), static fn (string $v): bool => $v !== '');
        $account = Providers::find($provider)['id'] ?? '';
        if ($provider === Providers::MANAGER) {
            $config['services'] = $this->inside();
        }
        $linked = $provider === 'google_tag' || $provider === 'google_ads' ? SettingsEditor::names($c->post('linker')) : [];
        if ($linked !== []) {
            $config['linker_domains'] = $linked;
        }
        $options = AdjustFields::readJson($c->post('options'));
        if (is_string($options)) {
            throw new ToolError('invalid_settings', ['n' => 1], ['problems' => [['field' => 'config', 'problem' => 'not JSON']]]);
        }
        $hosts = SettingsEditor::names($c->post('hosts'));
        $routes = SettingsEditor::names($c->post('routes'));

        return ['id' => trim($c->post('id')), 'provider' => $provider, 'enabled' => $c->post('enabled') === '1', 'password_pages' => $c->post('password_pages') === '1', 'config' => ($account === '' ? [] : [$account => trim($c->post('account'))]) + $config + Data::toMap($options), 'events' => AdjustFields::readJson($c->post('events')) ?? []]
            + ($c->post('category') === '' || $provider === Providers::MANAGER ? [] : ['category' => $c->post('category')]) + ($hosts === [] ? [] : ['hosts' => $hosts]) + ($routes === [] ? [] : ['routes' => $routes]);
    }

    /**
     * @param array<string, mixed> $in
     *
     * @throws ToolError
     */
    private function store(array $in): void
    {
        $this->audit->write($this->ctx->actor(), 'settings.updated', 'ok', $this->editor->save($in));
    }

    /**
     * O erro em palavras de quem está na tela: os detalhes da conferência estão em inglês, para o agente.
     *
     * @return array{chave: string, params: array<string, mixed>}
     */
    private function problem(ToolError $e): array
    {
        foreach (Data::maps($e->details, 'problems') as $p) {
            foreach (array_reverse(explode('.', Data::str($p, 'field'))) as $part) {
                if ($this->t->has('cookies.e_' . $part)) {
                    return ['chave' => 'cookies.e_' . $part, 'params' => []];
                }
            }
        }

        return ['chave' => 'tool.' . $e->error, 'params' => $e->params];
    }
}
