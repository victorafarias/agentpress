<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Database\Db;
use AgentPress\Http\Https;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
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

    public function __construct(private Settings $settings, private Config $config, private Translator $t, private Db $db)
    {
    }

    /**
     * O que a pessoa aceitou, ou null se ainda não decidiu sobre o texto atual do aviso.
     *
     * @return array{statistics: bool, marketing: bool, id: string}|null
     */
    public function choice(Request $r): ?array
    {
        $c = $r->cookies->get(self::COOKIE);
        if (!$this->settings->bool('consent.enabled') || !is_string($c) || preg_match('/^([A-Za-z0-9_-]{1,20})\.([0-9A-HJKMNP-TV-Z]{26})\.([01])\.([01])$/D', $c, $m) !== 1 || $m[1] !== $this->settings->str('consent.version')) {
            return null;
        }

        return ['statistics' => $m[3] === '1', 'marketing' => $m[4] === '1', 'id' => $m[2]];
    }

    /** Registra a decisão e grava o cookie. Recusar estatísticas apaga na hora os cookies delas. */
    public function decide(Request $r, Response $s, string $action, bool $statistics, bool $marketing, string $id): void
    {
        [$statistics, $marketing] = match ($action) {
            'accept_all' => [true, true],
            'reject_all', 'withdraw' => [false, false],
            default => [$statistics, $marketing],
        };
        $id = Ids::isUlid($id) ? $id : Ids::ulid();
        $version = $this->settings->str('consent.version');
        $this->db->insert('consents', ['consent_id' => $id, 'policy_version' => $version, 'categories' => Json::encode(['statistics' => $statistics, 'marketing' => $marketing]), 'action' => $action, 'decided_at' => Clock::sql()]);
        $s->headers->setCookie($this->cookie($r, self::COOKIE, implode('.', [$version, $id, (int) $statistics, (int) $marketing]), '+' . self::DAYS . ' days', false));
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
    }

    public function cookie(Request $r, string $name, string $value, string $ttl, bool $httpOnly = true): Cookie
    {
        return Cookie::create($name, $value, Clock::now()->modify($ttl), $this->path(), null, Https::secure($r), $httpOnly, false, Cookie::SAMESITE_LAX);
    }

    /**
     * Aviso escondido: só o script o mostra, porque sem script nenhum cookie é gravado.
     * Os três botões têm o mesmo peso, e a segunda e a terceira categorias começam desligadas.
     */
    public function banner(): string
    {
        if (!$this->settings->bool('consent.enabled')) {
            return '';
        }
        $l = $this->settings->str('site.locale');
        $h = fn (string $k): string => htmlspecialchars($this->t->t('site.' . $k, [], $l));
        $own = $this->settings->str('consent.text');
        $who = $this->settings->str('privacy.controller');
        $text = $own !== '' ? nl2br(htmlspecialchars($own)) : htmlspecialchars($this->t->t('site.consent_text', ['who' => $who !== '' ? $who : $this->settings->str('site.name')], $l));
        $policy = $this->settings->str('privacy.policy_path');
        $option = static fn (string $name, string $label, string $text, string $extra): string => '<label class="opcao"><input type="checkbox" name="' . $name . '"' . $extra . '><b>' . $label . '<span>' . $text . '</span></b></label>';

        return '<section class="consentimento" aria-labelledby="consentimento-titulo" data-consentimento-caixa data-versao="' . htmlspecialchars($this->settings->str('consent.version')) . '" data-base="' . htmlspecialchars($this->config->basePath()) . '" hidden><div class="consentimento-dentro">'
            . '<div><h2 id="consentimento-titulo" tabindex="-1">' . $h('consent_title') . '</h2><p>' . $text . ($policy === '' ? '' : ' <a href="' . htmlspecialchars($this->config->basePath() . $policy) . '">' . $h('privacy_policy') . '</a>') . '</p></div>'
            . '<fieldset data-escolhas hidden><legend class="so-leitor">' . $h('consent_choose') . '</legend>'
            . $option('necessarios', $h('consent_necessary'), $h('consent_necessary_text'), ' checked disabled')
            . $option('estatisticas', $h('consent_statistics'), $h('consent_statistics_text'), '')
            . $option('marketing', $h('consent_marketing'), $h('consent_marketing_text'), '') . '</fieldset>'
            . '<div class="consentimento-acoes"><button type="button" data-decidir="aceitar">' . $h('consent_accept') . '</button><button type="button" data-decidir="recusar">' . $h('consent_reject') . '</button><button type="button" data-decidir="escolher" data-salvar="' . $h('consent_save') . '">' . $h('consent_choose') . '</button></div></div></section>';
    }

    private function path(): string
    {
        return $this->config->basePath() . '/';
    }
}
