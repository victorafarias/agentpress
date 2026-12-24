<?php

namespace Plugin\Atendimento;

use AgentPress\Plugin\Events;
use AgentPress\Plugin\Plugin;
use AgentPress\Plugin\PluginError;
use AgentPress\Plugin\Registry;
use AgentPress\Plugin\Site;

return new class implements Plugin {
    public function register(Registry $r): void
    {
        $r->on(Events::FORM_SUBMITTED, static fn (Site $site, array $data) => $site->jobs->push('enviar', $data));
        $r->job('enviar', static function (Site $site, array $data): void {
            $url = $site->settings->text('endereco');
            $key = $site->settings->text('chave');
            if ($url === '' || $key === '') {
                $site->log->info('Mensagem não enviada ao atendimento: falta o endereço ou a chave.');
                return;
            }
            $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $headers = [
                'Content-Type' => 'application/json',
                'X-Assinatura' => hash_hmac('sha256', $body, $key),
            ];
            if (!$site->http->post($url, $body, $headers)->ok()) {
                throw new PluginError('O sistema de atendimento não respondeu.');
            }
        });
    }
};
