<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\I18n\Translator;
use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Theme\PageState;
use Psr\Log\LoggerInterface;

/**
 * Verificação antirrobô do Cloudflare Turnstile, para o formulário que a pedir. O script de fora só entra na página dele.
 * Quem decide é o servidor, que pergunta ao Turnstile se a resposta vale. Sem resposta, o envio não passa.
 */
final readonly class Captcha
{
    public const TURNSTILE = 'turnstile';
    /** Nome do campo que o próprio Turnstile põe no formulário. */
    public const FIELD = 'cf-turnstile-response';
    public const MISSING = 'the owner has not saved the Cloudflare Turnstile keys. Ask them to do it in the panel: People, Messages, Integrations. Never ask them to send you the secret key';
    private const ORIGIN = 'https://challenges.cloudflare.com';

    public function __construct(private Settings $settings, private SafeHttp $http, private Translator $t, private LoggerInterface $log)
    {
    }

    public function ready(): bool
    {
        return $this->settings->str('forms.turnstile_site_key') !== '' && $this->settings->str('forms.turnstile_secret') !== '';
    }

    public function widget(string $form, PageState $s): string
    {
        $l = $this->settings->str('site.locale');
        if (!$this->ready()) {
            $s->errors[] = "form \"$form\": the Turnstile keys are missing";

            return '';
        }
        if ($s->preview) {
            return '<p class="formulario-verificacao"><small>' . htmlspecialchars($this->t->t('site.form_captcha_preview', [], $l)) . '</small></p>';
        }
        $s->scripts[self::ORIGIN . '/turnstile/v0/api.js'] = true;
        $s->allow(self::ORIGIN, 'script-src', 'frame-src');

        return '<div class="formulario-verificacao cf-turnstile" data-sitekey="' . htmlspecialchars($this->settings->str('forms.turnstile_site_key')) . '" data-language="' . htmlspecialchars($l) . '" data-size="flexible"></div>'
            . '<noscript><p class="erro">' . htmlspecialchars($this->t->t('site.form_captcha_script', [], $l)) . '</p></noscript>';
    }

    public function passed(#[\SensitiveParameter] string $answer): bool
    {
        if ($answer === '' || strlen($answer) > 2048 || !$this->ready()) {
            return false;
        }
        try {
            [$status, $text] = $this->http->request('POST', self::ORIGIN . '/turnstile/v0/siteverify', ['Content-Type' => 'application/json', 'Accept' => 'application/json'], Json::encode(['secret' => $this->settings->str('forms.turnstile_secret'), 'response' => $answer]), 100_000, 8);
        } catch (FetchError $e) {
            $this->log->warning('O Turnstile não respondeu', ['motivo' => $e->why]);

            return false;
        }
        $r = json_validate($text) ? Json::map($text) : [];
        if (Data::bool($r, 'success')) {
            return true;
        }
        // Chave errada é problema de configuração, e não de quem preencheu: precisa aparecer para quem cuida do site.
        $codes = array_filter(Data::strings($r, 'error-codes'), static fn (string $c): bool => preg_match('/^[a-z-]{1,40}$/D', $c) === 1);
        if ($status !== 200 || array_intersect($codes, ['invalid-input-secret', 'missing-input-secret', 'internal-error']) !== []) {
            $this->log->warning('O Turnstile recusou a conferência', ['situacao' => $status, 'motivos' => implode(', ', $codes)]);
        }

        return false;
    }
}
