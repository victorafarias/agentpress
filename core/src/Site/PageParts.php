<?php

declare(strict_types=1);

namespace AgentPress\Site;

use AgentPress\Analytics\Consent;
use AgentPress\Content\Changeset;
use AgentPress\Forms\RemoteAction;
use AgentPress\Http\Context;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Plugins\Scripts;
use AgentPress\Settings\CampaignLinks;
use AgentPress\Settings\Settings;
use AgentPress\Settings\SettingsEditor;
use AgentPress\Support\VisitCookies;
use AgentPress\Theme\Fonts;
use AgentPress\Theme\Frame;
use AgentPress\Theme\PageState;
use AgentPress\Theme\Renderer;
use AgentPress\Theme\Themes;
use AgentPress\Tracking\Tracking;
use Symfony\Component\HttpFoundation\Request;

/** O que o sistema acrescenta a toda página do site, fora do alcance dos templates. */
final readonly class PageParts
{
    public function __construct(private Config $config, private Settings $settings, private Translator $t, private Consent $consent, private Renderer $renderer, private Scripts $scripts, private Tracking $tracking, private Context $ctx, private Themes $themes)
    {
    }

    private function text(string $key): string
    {
        return htmlspecialchars($this->t->t($key, [], $this->settings->str('site.locale')));
    }

    /**
     * Só scripts e estilos de arquivos do próprio sistema executam. Um template ou HTML livre que traga
     * <script>, onclick ou style="" não tem efeito.
     */
    public function csp(Request $r, PageState $s): string
    {
        $base = $r->getSchemeAndHttpHost() . $this->config->basePath();
        $more = static fn (string $d): string => implode('', array_map(static fn (string $o): string => ' ' . $o, array_keys($s->origins[$d] ?? [])));
        $frames = trim(implode(' ', array_keys($s->frames)) . $more('frame-src'));

        return "default-src 'none'; script-src $base/assets/ $base/_ap/plugin/{$more('script-src')}; style-src $base/assets/ $base/media/_estilo/{$more('style-src')}; img-src 'self' data:{$more('img-src')}; font-src 'self'{$more('font-src')}; connect-src 'self'{$more('connect-src')}; media-src 'self'; "
            . ($frames === '' ? '' : 'frame-src ' . $frames . '; ') . "form-action 'self'{$more('form-action')}; frame-ancestors 'self'; base-uri 'none'";
    }

    /**
     * O que roda antes de a página aparecer: a escolha de tema, que mudaria a cor na frente da pessoa, e os blocos interativos.
     * O segundo só entra na página que o usa, ou em todas quando o proprietário configurou os links de campanha.
     */
    public function first(PageState $s): string
    {
        $h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES);
        $out = '';
        $schemes = $this->renderer->schemes();
        if ($schemes !== []) {
            $out .= '<script src="' . $h($this->renderer->asset('tema.js')) . '" data-claro="' . $h($schemes['light']) . '" data-escuro="' . $h($schemes['dark']) . '" data-inicio="' . $h($schemes['start']) . '"></script>';
        }
        $hosts = $this->settings->str('links.campaign_hosts');
        $names = $this->settings->str('links.campaign_params');
        $domain = $this->settings->str('links.campaign_cookie_domain');
        if ($s->interactive || $schemes !== [] || $hosts !== '' || $names !== '' || $domain !== '') {
            [$cookies] = VisitCookies::pairs($this->settings->str('links.campaign_cookies'));
            $out .= '<script src="' . $h($this->renderer->asset('interativo.js')) . '" data-dominios="' . $h(implode(',', RemoteAction::parseHosts($hosts))) . '" data-parametros="' . $h(implode(',', SettingsEditor::names($names))) . '" data-cookies="' . $h(http_build_query($cookies)) . '"'
                . ($domain === '' ? '' : ' data-dominio="' . $h($domain) . '" data-guardar="' . $h(http_build_query(CampaignLinks::kept(SettingsEditor::names($names), $this->settings->str('links.campaign_cookies')))) . '"') . ' defer blocking="render"></script>';
        }

        return $out;
    }

    public function head(PageState $s): string
    {
        // Sem script não há contagem nem botão de ficar: a própria página leva. Na prévia, ninguém sai do lugar.
        $go = $s->refresh === '' || $s->preview ? '' : '<noscript><meta http-equiv="refresh" content="' . htmlspecialchars($s->refresh) . '"></noscript>';
        $scripts = '';
        foreach (array_keys($s->scripts) as $src) {
            $scripts .= '<script src="' . htmlspecialchars($src) . '" async defer></script>';
        }

        return Fonts::links($s) . $go . $scripts;
    }

    /**
     * Aviso de cookies, o botão que o reabre e coletor. Na prévia só o botão entra, sem função: quem revisa não é visita.
     *
     * @param string $body a página já montada, para saber se ela pede uma senha
     */
    public function end(PageState $s, string $kind, string $body): string
    {
        // Telas do sistema, como a de trocar a senha, podem ter um segredo no endereço: nenhum serviço de fora carrega nelas.
        $scripts = $this->scripts->html($s, $kind === 'system');
        $reopen = $this->settings->bool('consent.enabled') ? Frame::reopen($this->themes->current(), $this->t->t('site.cookie_choices', [], $this->settings->str('site.locale')), $s->preview) : '';
        if ($s->preview) {
            return $reopen . $scripts;
        }
        $collector = !$this->settings->bool('analytics.enabled') ? '' : '<script src="' . htmlspecialchars($this->renderer->asset('coletor.js')) . '" data-base="' . htmlspecialchars($this->config->basePath()) . '" data-versao="' . ($this->settings->bool('consent.enabled') ? htmlspecialchars($this->settings->str('consent.version')) : '') . '"'
            . ($kind === 'not-found' ? ' data-tipo="nao-encontrada"' : '') . ' defer></script>';

        $password = preg_match('/<input\b[^>]*\btype\s*=\s*["\']?password\b/i', $body) === 1;
        $tracking = $kind === 'system' ? '' : $this->tracking->html($s, $this->ctx->request->getHost(), $this->ctx->path, $password);

        return $reopen . $this->consent->banner() . $collector . $scripts . $tracking;
    }

    /** @param list<string> $errors */
    public function previewBar(Changeset $c, array $errors): string
    {
        return '<aside class="previa" aria-label="' . $this->text('site.preview') . '"><p><strong>' . $this->text('site.preview') . '</strong> ' . htmlspecialchars($c->title) . '</p>'
            . ($errors === [] ? '' : '<p>' . htmlspecialchars(implode(' · ', array_slice(array_unique($errors), 0, 3))) . '</p>')
            . '<a href="' . htmlspecialchars($this->config->basePath()) . '/_ap/previa/sair">' . $this->text('site.preview_leave') . '</a></aside>';
    }
}
