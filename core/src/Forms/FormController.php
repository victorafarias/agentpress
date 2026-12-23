<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\Analytics\Collector;
use AgentPress\Http\Context;
use AgentPress\Http\HttpError;
use AgentPress\Http\Https;
use AgentPress\Http\Route;
use AgentPress\Http\SameOrigin;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Settings\Settings;
use AgentPress\Site\Document;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Theme\PageState;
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
        $wait = $this->submissions->wait($nome, Https::ip($r));
        if ($wait > 0) {
            return $this->fail($nome, $in, ['' => $this->t('site.form_wait', ['n' => (int) ceil($wait / 60)])], 429);
        }
        $shown = $this->forms->shown($f['object'], $f['revision'], Data::str($in, '_v'));
        if ($shown === null) {
            return $this->fail($nome, $in, ['' => $this->t('site.form_changed')], 409);
        }
        [$values, $errors] = $this->submissions->check($shown->payload, $in);
        if ($errors !== []) {
            return $this->fail($nome, $in, $errors, 422);
        }
        $spam = $this->submissions->spam($values, $in);
        $page = (string) parse_url((string) $r->headers->get('Referer'), PHP_URL_PATH);
        $this->submissions->store($f['object'], $shown, $values, Text::clean(rawurldecode($page), 300), $spam);
        if (!$spam) {
            $this->collector->serverEvent('form:' . $nome);
        }
        $to = Data::str($shown->payload, 'redirect');
        if ($this->json()) {
            return new JsonResponse(['ok' => true, 'mensagem' => $this->message($shown->payload)] + ($to === '' ? [] : ['para' => $this->config->basePath() . $to]), 200, ['Cache-Control' => 'no-store']);
        }

        // Redireciona para que recarregar a página não envie de novo.
        return new RedirectResponse($this->config->basePath() . ($to !== '' ? $to : '/_ap/formulario/' . $nome . '/enviado'), 303);
    }

    #[Route('GET', '/_ap/formulario/{nome}/enviado')]
    public function sent(string $nome): Response
    {
        $f = $this->forms->live($nome) ?? throw new HttpError(404, 'error.not_found');
        $p = $f['revision']->payload;

        return $this->document->system(Data::str($p, 'name'), $this->message($p), fn (): string => $this->home());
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
     */
    private function fail(string $form, array $in, array $errors, int $status): Response
    {
        if ($this->json()) {
            return new JsonResponse(['ok' => false, 'mensagem' => reset($errors), 'erros' => (object) $errors], $status, ['Cache-Control' => 'no-store']);
        }
        $p = $this->forms->live($form)['revision']->payload ?? [];
        $values = [];
        foreach ($in as $k => $v) {
            $values[(string) $k] = $v;
        }

        // Sem script: o formulário volta preenchido, com o problema ao lado de cada campo.
        return $this->document->system(Data::str($p, 'name'), $this->t('site.form_fix'), fn (PageState $s): string => $this->renderer->render($form, $s, $values, $errors), null, $status);
    }
}
