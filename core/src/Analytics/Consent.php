<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Database\Db;
use AgentPress\Http\Https;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Plugins\Versions;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Tracking\Tracking;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/** Escolha da pessoa sobre cookies: aviso, leitura, registro e retirada. */
final readonly class Consent
{
    public const COOKIE = 'ap_consent';

    public const VISITOR = 'ap_vid';

    public const SESSION = 'ap_sid';

    private const DAYS = 180;

    public function __construct(private Settings $settings, private Config $config, private Translator $t, private Db $db, private Tracking $tracking, private Versions $plugins)
    {
    }

    /**
     * O que a pessoa aceitou, ou null se ainda não decidiu sobre o texto atual do aviso.
     * O quinto campo só existe quando a categoria de preferências está ligada: sem ele, ela não foi aceita.
     *
     * @return array{statistics: bool, marketing: bool, preferences: bool, id: string}|null
     */
    public function choice(Request $r): ?array
    {
        $c = $r->cookies->get(self::COOKIE);
        if (!$this->settings->bool('consent.enabled') || !is_string($c) || preg_match('/^([A-Za-z0-9_-]{1,20})\.([0-9A-HJKMNP-TV-Z]{26})\.([01])\.([01])(?:\.([01]))?$/D', $c, $m) !== 1 || $m[1] !== $this->settings->str('consent.version')) {
            return null;
        }

        return ['statistics' => $m[3] === '1', 'marketing' => $m[4] === '1', 'preferences' => ($m[5] ?? '') === '1' && $this->settings->bool('consent.preferences'), 'id' => $m[2]];
    }

    /** Registra a decisão e grava o cookie. Recusar uma categoria apaga na hora os cookies dela que são do site: os do sistema e os que os plugins declaram. */
    public function decide(Request $r, Response $s, string $action, bool $statistics, bool $marketing, string $id, bool $preferences = false): void
    {
        [$statistics, $marketing, $preferences] = match ($action) {
            'accept_all' => [true, true, true],
            'reject_all', 'withdraw' => [false, false, false],
            default => [$statistics, $marketing, $preferences],
        };
        // Com a categoria desligada, a página não perguntou por ela: o registro e o cookie ficam como eram.
        $asked = $this->settings->bool('consent.preferences') ? ['preferences' => $preferences] : [];
        $id = Ids::isUlid($id) ? $id : Ids::ulid();
        $version = $this->settings->str('consent.version');
        $this->db->insert('consents', ['consent_id' => $id, 'policy_version' => $version, 'categories' => Json::encode(['statistics' => $statistics, 'marketing' => $marketing] + $asked), 'action' => $action, 'decided_at' => Clock::sql()]);
        $s->headers->setCookie($this->cookie($r, self::COOKIE, implode('.', [$version, $id, (int) $statistics, (int) $marketing, ...array_map(intval(...), array_values($asked))]), '+' . self::DAYS . ' days', false));
        if ($statistics && !$r->cookies->has(self::VISITOR)) {
            // Já sai com o identificador: quem aceita e muda de página em seguida continua sendo a mesma visita.
            // ".0" diz que ainda não houve nenhuma.
            $s->headers->setCookie($this->cookie($r, self::VISITOR, bin2hex(random_bytes(16)) . '.0', '+' . self::DAYS . ' days'));
        }
        if (!$statistics) {
            foreach ([self::VISITOR, self::SESSION] as $name) {
                $s->headers->clearCookie($name, $this->path(), null, Https::secure($r), true, Cookie::SAMESITE_LAX);
            }
        }
        if (!$statistics || !$marketing || !$preferences) {
            $this->forget($r, $s, ['necessary' => true, 'statistics' => $statistics, 'marketing' => $marketing, 'preferences' => $preferences]);
        }
    }

    /**
     * Quem apaga é o servidor, e não o script que gravou: depois da recusa ele não carrega mais, e a pessoa pode retirar o aceite em uma página onde ele nunca esteve.
     *
     * @param array<string, bool> $accepted por categoria
     */
    private function forget(Request $r, Response $s, array $accepted): void
    {
        // Do cabeçalho, e não de $r->cookies: ali o PHP troca por "_" o ponto que houver no nome.
        preg_match_all('/(?:^|;)\s*([^=;,\s]+)=/', (string) $r->headers->get('Cookie'), $sent);
        foreach ($this->plugins->cookies() as $c) {
            // Um plugin não encerra sessões nem apaga a escolha: os nomes do sistema ficam de fora.
            if (($accepted[$c['category']] ?? true) || !in_array($c['name'], $sent[1], true) || preg_match('/^(?:__Host-|__Secure-)?ap_/', $c['name']) === 1) {
                continue;
            }
            foreach (array_unique(['/', $this->path()]) as $path) {
                $s->headers->clearCookie($c['name'], $path, null, Https::secure($r), false, Cookie::SAMESITE_LAX);
            }
        }
    }

    public function cookie(Request $r, string $name, string $value, string $ttl, bool $httpOnly = true): Cookie
    {
        return Cookie::create($name, $value, Clock::now()->modify($ttl), $this->path(), null, Https::secure($r), $httpOnly, false, Cookie::SAMESITE_LAX);
    }

    /**
     * Aviso escondido: só o script o mostra, porque sem script nenhum cookie é gravado.
     * Aceitar e recusar têm o mesmo tamanho e aparecem juntos, e as categorias opcionais começam desligadas.
     *
     * @param bool $preview para quem revisa um pacote: aparece sempre, e a escolha só o fecha
     */
    public function banner(bool $preview = false): string
    {
        if (!$this->settings->bool('consent.enabled')) {
            return '';
        }
        $l = $this->settings->str('site.locale');
        $h = fn (string $k, string $own = ''): string => htmlspecialchars($own !== '' ? $own : $this->t->t('site.' . $k, [], $l));
        $own = ConsentNotice::text($this->settings->get('consent.text'));
        $labels = $this->settings->map('consent.button_labels');
        $label = static fn (string $k, string $system): string => $h($system, Data::str($labels, $k));
        $who = $this->settings->str('privacy.controller');
        $text = $own['description'] !== '' ? nl2br(htmlspecialchars($own['description'])) : htmlspecialchars($this->t->t('site.consent_text', ['who' => $who !== '' ? $who : $this->settings->str('site.name')], $l));
        $policy = $this->settings->str('privacy.policy_path');
        $companies = $this->tracking->companies();
        $about = fn (string $k): string => $own['categories'][$k] !== '' ? $h('', $own['categories'][$k]) : ($companies[$k] === [] ? $h("consent_{$k}_text") : htmlspecialchars($this->t->t("site.consent_{$k}_shared", ['who' => implode(', ', $companies[$k])], $l)));
        $option = static fn (string $name, string $label, string $text, string $extra): string => '<label class="opcao"><input type="checkbox" name="' . $name . '"' . $extra . '><b>' . $label . '<span>' . $text . '</span></b></label>';
        $buttons = ConsentNotice::buttons($this->settings->get('consent.buttons'));
        $blocks = $this->settings->bool('consent.blocking');
        $closes = $this->settings->bool('consent.close_button');
        [$class, $kind] = match ($this->settings->str('consent.layout')) {
            'card_bottom_right' => [' consentimento-cartao', 'cartao'],
            'card_bottom_left' => [' consentimento-cartao consentimento-esquerda', 'cartao'],
            'modal_center' => [' consentimento-centro', 'centro'],
            default => ['', 'barra'],
        };
        $class .= ($kind === 'cartao' && ConsentNotice::card($this->settings->get('consent.card'))['mobile'] === 'full_width' ? ' consentimento-largo' : '')
            . ($buttons['order'] === ConsentNotice::BUTTONS['order'] ? '' : ' consentimento-ordem') . ($blocks ? ' consentimento-bloqueia' : '') . ($closes ? ' consentimento-fecha' : '');
        $texts = ['accept_all' => 'consent_accept', 'reject_all' => 'consent_reject', 'customize' => 'consent_choose'];
        $button = static fn (string $k): string => '<button type="button" data-decidir="' . ConsentNotice::DECIDES[$k] . '"' . ($k === 'customize' ? ' data-salvar="' . $label('save', 'consent_save') . '"' : '') . '>' . $label($k, $texts[$k]) . '</button>';

        return '<section class="consentimento' . $class . '"' . ($kind === 'centro' || $blocks ? ' role="dialog" aria-modal="true"' : '') . ' aria-labelledby="consentimento-titulo" data-consentimento-caixa data-lugar="' . $kind . '" data-versao="' . htmlspecialchars($this->settings->str('consent.version')) . '" data-base="' . htmlspecialchars($this->config->basePath()) . '"' . ($blocks ? ' data-bloqueia' : '') . ($preview ? ' data-previa' : '') . ' hidden><div class="consentimento-dentro">'
            . '<div><h2 id="consentimento-titulo"' . ($this->settings->bool('consent.hide_title') ? ' class="so-leitor"' : '') . ' tabindex="-1">' . $h('consent_title', $own['title']) . '</h2><p>' . $text . ($policy === '' ? '' : ' <a href="' . htmlspecialchars($this->config->basePath() . $policy) . '">' . $h('privacy_policy', $own['policy_link_label']) . '</a>') . '</p></div>'
            . '<p class="consentimento-falha" role="alert" data-aviso-falha="' . $h('consent_failed') . '" hidden></p>'
            . '<fieldset data-escolhas hidden><legend class="so-leitor">' . $label('customize', 'consent_choose') . '</legend>'
            . $option('necessarios', $h('consent_necessary'), $h('consent_necessary_text'), ' checked disabled')
            . $option('estatisticas', $h('consent_statistics'), $about('statistics'), '')
            . $option('marketing', $h('consent_marketing'), $about('marketing'), '')
            . ($this->settings->bool('consent.preferences') ? $option('preferencias', $h('consent_preferences'), $about('preferences'), '') : '') . '</fieldset>'
            . '<div class="consentimento-acoes">' . implode('', array_map($button, $buttons['order'])) . '</div></div>'
            . ($closes ? '<button type="button" class="consentimento-fechar" data-fechar-aviso aria-label="' . $h('consent_close') . '" data-manter="' . $h('consent_close_keep') . '"><span aria-hidden="true">×</span></button>' : '') . '</section>';
    }

    private function path(): string
    {
        return $this->config->basePath() . '/';
    }
}
