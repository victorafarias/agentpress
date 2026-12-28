<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\Analytics\Collector;
use AgentPress\Analytics\Consent;
use AgentPress\Http\Context;
use AgentPress\Http\HttpError;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\Http\SameOrigin;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Log\Redactor;
use AgentPress\Settings\Settings;
use AgentPress\Site\Addresses;
use AgentPress\Site\Document;
use AgentPress\Support\Data;
use AgentPress\Support\Query;
use AgentPress\Support\Text;
use AgentPress\Theme\PageState;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/** Recebe os formulários do site. Com script responde em JSON; sem script, com uma página. */
final readonly class FormController
{
    public function __construct(
        private Context $ctx,
        private Forms $forms,
        private Submissions $submissions,
        private FormRenderer $renderer,
        private Document $document,
        private Collector $collector,
        private Config $config,
        private Settings $settings,
        private Translator $t,
        private RemoteAction $remote,
        private LoggerInterface $log,
        private Captcha $captcha,
        private Consent $consent,
        private Addresses $addresses,
    ) {
    }

    /** @param array<string, string|int> $params */
    private function t(string $key, array $params = []): string
    {
        return $this->t->t($key, $params, $this->settings->str('site.locale'));
    }

    // Sem token: a página do formulário fica em cache e é igual para todos. Quem barra outro site é a origem.
    #[Route('POST', '/_ap/formulario/{nome}', csrf: false)]
    public function submit(string $nome): Response
    {
        $r = $this->ctx->request;
        $f = $this->forms->live($nome);
        if ($f === null) {
            throw new HttpError(404, 'error.not_found');
        }
        $in = $r->request->all();
        if (!SameOrigin::ok($r, false)) {
            throw new HttpError(403, 'error.forbidden');
        }
        $wait = $this->submissions->wait($nome, Https::ip($r), Data::map($f['revision']->payload, 'remote_action') !== []);
        if ($wait > 0) {
            return $this->fail($nome, $in, ['' => $this->t('site.form_wait', ['n' => (int) ceil($wait / 60)])], 429);
        }
        $shown = $this->forms->shown($f['object'], $f['revision'], Data::str($in, '_v'));
        if ($shown === null) {
            return $this->fail($nome, $in, ['' => $this->t('site.form_changed')], 409);
        }
        [$values, $errors, $passwords] = $this->submissions->check($shown->payload, $in);
        // Daqui em diante, qualquer registro desta requisição já sai sem elas.
        Redactor::register(...array_values($passwords));
        if ($errors !== []) {
            return $this->fail($nome, $in, $errors, 422);
        }
        $form = $shown->payload;
        // Vale o que o formulário pede agora: uma página antiga não serve para escapar da verificação.
        $token = Data::str($in, Captcha::FIELD);
        Redactor::register($token);
        // Uma resposta do Turnstile só vale uma conferência. Se é a API que confere, aqui só se vê que há uma.
        $forward = Data::str($form, 'captcha_mode') === 'forward' && Data::str($f['revision']->payload, 'captcha_mode') === 'forward';
        if (Data::str($f['revision']->payload, 'captcha') !== '' && !($forward ? Captcha::shaped($token) : $this->captcha->passed($token))) {
            return $this->fail($nome, $in, ['' => $this->t('site.form_captcha_failed')], 422);
        }
        $remote = Data::map($form, 'remote_action') !== [];
        $keep = Data::bool($form, 'store_submissions', true);
        $spam = $this->submissions->spam($values, $in, !$remote);
        $query = $this->query($in);
        $repeated = false;
        $answer = [];
        if ($remote) {
            // Em um cadastro, dizer "deu certo" a uma pessoa tomada por spam a deixaria sem conta e sem saber. Aqui a recusa aparece.
            $r = $spam ? new RemoteResult(false) : $this->remote->once($nome, $form, $values, $passwords, $this->visit($in, $query, $forward ? $token : ''));
            if (!$r->ok) {
                if ($spam && $keep) {
                    $this->submissions->store($f['object'], $shown, $values, $this->page($in), true);
                }
                $general = $r->message !== '' ? $r->message : $this->t($r->refused ? 'site.form_remote_refused' : 'site.form_remote_failed');

                // Falha da API também responde 422: uma CDN trocaria a página de um 502 pela dela.
                return $this->fail($nome, $in, $r->fields !== [] && !$r->known ? $r->fields : ['' => $general] + $r->fields, 422, isset($r->link['label'], $r->link['url']) ? ['texto' => $r->link['label'], 'url' => $this->next($r->link['url'], $form, $query)] : []);
            }
            $repeated = $r->repeated;
            $answer = $r->answer;
        }
        if ($keep && !$repeated) {
            try {
                $this->submissions->store($f['object'], $shown, $values, $this->page($in), $spam);
            } catch (\Throwable $e) {
                if (!$remote) {
                    throw $e;
                }
                // A API já aceitou: um erro na cópia local não pode fazer a pessoa se cadastrar de novo.
                $this->log->error('A mensagem foi enviada à API, mas não foi guardada', ['exception' => $e, 'formulario' => $nome]);
            }
        }
        if (!$spam && !$repeated) {
            $this->collector->serverEvent('form:' . $nome);
        }
        $to = Data::str($form, 'redirect');
        $state = $to === '' ? [] : Handoff::values($form, array_column($values, 'value', 'name'), $answer);
        $session = Data::str($form, 'redirect_state.via') === 'session';
        $to = $to === '' ? '' : $this->next($session ? $to : Query::add($to, Handoff::query($state)), $form, $query);
        if ($this->json()) {
            // O que fica no navegador vai na resposta, e o script guarda. Sem script, a página seguinte mostra o texto padrão dela.
            return new JsonResponse(['ok' => true, 'mensagem' => $this->message($form)] + ($to === '' ? [] : ['para' => $to]) + ($session && $state !== [] ? ['estado' => $state] : []), 200, ['Cache-Control' => 'no-store']);
        }

        // Redireciona para que recarregar a página não envie de novo.
        return new RedirectResponse($to !== '' ? $to : $this->config->basePath() . '/_ap/formulario/' . $nome . '/enviado', 303);
    }

    /**
     * Um destino escrito no formulário, com os parâmetros da visita que ele pede.
     *
     * @param array<string, mixed> $form
     */
    private function next(string $to, array $form, string $query): string
    {
        $to = Query::add($to, Query::passed($query, Data::bool($form, 'redirect_preserve_query'), Data::strings($form, 'redirect_params')));

        return $this->addresses->link($to);
    }

    /**
     * O que a visita traz para a API: a página, os parâmetros dela e os cookies de atribuição.
     *
     * @param array<array-key, mixed> $in
     */
    private function visit(array $in, string $query, #[\SensitiveParameter] string $token): Visit
    {
        $r = $this->ctx->request;
        $page = $this->page($in);
        $clean = Query::tidy($query);
        $url = $page === '' || $page[0] !== '/' ? '' : substr($this->config->url(), 0, strlen($this->config->url()) - strlen($this->config->basePath())) . implode('/', array_map(rawurlencode(...), explode('/', $page))) . ($clean === '' ? '' : '?' . $clean);
        // Atribuição é marketing: com o aviso de cookies ligado, só segue depois do aceite dessa categoria.
        $allowed = !$this->settings->bool('consent.enabled') || ($this->consent->choice($r)['marketing'] ?? false);

        return new Visit($query, $url, $allowed ? $r->cookies->all() : [], $token);
    }

    /**
     * A página em que o formulário estava. Depois de um erro sem script, a origem do envio já é a página do erro: vale a que ela carregou.
     *
     * @param array<array-key, mixed> $in
     */
    private function page(array $in): string
    {
        $carried = Data::str($in, '_pagina');
        if ($carried !== '' && Text::validPath(Text::path($carried))) {
            return Text::address(Text::path($carried));
        }
        $path = rawurldecode((string) parse_url((string) $this->ctx->request->headers->get('Referer'), PHP_URL_PATH));

        return Text::clean($path, 300);
    }

    /**
     * Os parâmetros do endereço da página, como utm_source: do script, da página do erro ou da origem do envio.
     *
     * @param array<array-key, mixed> $in
     */
    private function query(array $in): string
    {
        $q = Data::str($in, '_q');

        return mb_strcut($q !== '' ? $q : (string) parse_url((string) $this->ctx->request->headers->get('Referer'), PHP_URL_QUERY), 0, 2000);
    }

    #[Route('GET', '/_ap/formulario/{nome}/enviado')]
    public function sent(string $nome): Response
    {
        $f = $this->forms->live($nome) ?? throw new HttpError(404, 'error.not_found');
        $p = $f['revision']->payload;

        return $this->document->system(Data::str($p, 'name'), $this->message($p), fn (): string => $this->home(), look: $this->page([]));
    }

    private function home(): string
    {
        return '<p><a class="botao" href="' . htmlspecialchars($this->config->basePath()) . '/">' . htmlspecialchars($this->t('site.go_home')) . '</a></p>';
    }

    /** @param array<string, mixed> $form */
    private function message(array $form): string
    {
        return Data::str($form, 'success') === '' ? $this->t('site.form_sent') : Data::str($form, 'success');
    }

    private function json(): bool
    {
        return str_contains((string) $this->ctx->request->headers->get('Accept'), 'application/json');
    }

    /**
     * @param array<array-key, mixed> $in
     * @param array<string, string> $errors
     * @param array{texto?: string, url?: string} $link
     */
    private function fail(string $form, array $in, array $errors, int $status, array $link = []): Response
    {
        if ($this->json()) {
            return new JsonResponse(['ok' => false, 'mensagem' => reset($errors), 'erros' => (object) $errors] + ($link === [] ? [] : ['link' => $link]), $status, ['Cache-Control' => 'no-store']);
        }
        $p = $this->forms->live($form)['revision']->payload ?? [];
        $values = [];
        foreach ($in as $k => $v) {
            $values[(string) $k] = $v;
        }

        // Sem script: o formulário volta preenchido, com o problema ao lado de cada campo.
        $carry = ['_q' => $this->query($in), '_pagina' => $this->page($in)];

        return $this->document->system(Data::str($p, 'name'), $this->t('site.form_fix'), fn (PageState $s): string => $this->renderer->render($form, $s, $values, $errors, $carry, $link), null, $status, $carry['_pagina']);
    }
}
