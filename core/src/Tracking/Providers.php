<?php

declare(strict_types=1);

namespace AgentPress\Tracking;

/**
 * Os serviços de medição e de anúncio que o sistema já sabe iniciar. Para cada um: a empresa, a categoria do aceite,
 * o arquivo que o inicia (themes/base/assets/rastreio), os endereços que ele chama e os cookies que grava.
 * O Google chama também o endereço de cada país, e a política de conteúdo pede um por um: aqui vai o do Brasil.
 */
final class Providers
{
    public const CUSTOM = 'custom';

    /** O contêiner do Google Tag Manager. O que ele carrega é escolhido no Google: aqui se diz quais serviços podem sair dele. */
    public const MANAGER = 'google_tag_manager';

    /** Os serviços que um contêiner pode trazer só pelo nome. Os outros entram em config.others, com os endereços de cada um. */
    public const MANAGED = ['google_tag', 'google_ads', 'meta_pixel', 'tiktok_pixel'];

    /**
     * category: a única aceita, quando a finalidade do serviço não deixa dúvida; suggested: a que vale quando ninguém escolhe.
     * cookies: nome, finalidade (texto em site.tracking_*) e dias; zero dura até fechar o navegador.
     */
    public const ALL = [
        'google_tag' => [
            'company' => 'Google', 'suggested' => 'statistics', 'script' => 'rastreio-google.js', 'id' => 'measurement_id', 'pattern' => '/^(G|GT|AW|DC)-[A-Z0-9]{4,20}$/D', 'example' => 'G-ABC1234567',
            'origins' => [
                'script-src' => ['https://www.googletagmanager.com'],
                'img-src' => ['https://www.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.google.com', 'https://www.google.com.br', 'https://*.g.doubleclick.net'],
                'connect-src' => ['https://*.googletagmanager.com', 'https://*.google-analytics.com', 'https://*.google.com', 'https://www.google.com.br', 'https://*.g.doubleclick.net', 'https://pagead2.googlesyndication.com'],
                'frame-src' => ['https://www.googletagmanager.com'],
            ],
            'cookies' => [['_ga', 'visitor', 730], ['_ga_*', 'session', 730]],
        ],
        'google_ads' => [
            'company' => 'Google Ads', 'category' => 'marketing', 'script' => 'rastreio-google.js', 'id' => 'measurement_id', 'pattern' => '/^AW-\d{6,14}$/D', 'example' => 'AW-123456789',
            'origins' => [
                'script-src' => ['https://www.googletagmanager.com', 'https://www.googleadservices.com', 'https://www.google.com', 'https://googleads.g.doubleclick.net'],
                'img-src' => ['https://www.googletagmanager.com', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://pagead2.googlesyndication.com', 'https://www.google.com', 'https://www.google.com.br'],
                'connect-src' => ['https://www.googletagmanager.com', 'https://www.googleadservices.com', 'https://googleads.g.doubleclick.net', 'https://pagead2.googlesyndication.com', 'https://www.google.com', 'https://www.google.com.br', 'https://ad.doubleclick.net'],
                'frame-src' => ['https://www.googletagmanager.com', 'https://td.doubleclick.net'],
            ],
            'cookies' => [['_gcl_au', 'ads', 90], ['_gcl_aw', 'ads', 90]],
        ],
        self::MANAGER => [
            'company' => 'Google', 'script' => 'rastreio-gtm.js', 'id' => 'container_id', 'pattern' => '/^GTM-[A-Z0-9]{4,12}$/D', 'example' => 'GTM-ABC1234',
            'origins' => [
                'script-src' => ['https://www.googletagmanager.com'], 'img-src' => ['https://www.googletagmanager.com'],
                'connect-src' => ['https://www.googletagmanager.com', 'https://www.google.com'], 'frame-src' => ['https://www.googletagmanager.com'],
            ],
            'cookies' => [],
        ],
        'meta_pixel' => [
            'company' => 'Meta', 'category' => 'marketing', 'script' => 'rastreio-meta.js', 'id' => 'pixel_id', 'pattern' => '/^\d{6,20}$/D', 'example' => '123456789012345',
            'origins' => ['script-src' => ['https://connect.facebook.net'], 'img-src' => ['https://www.facebook.com'], 'connect-src' => ['https://www.facebook.com', 'https://connect.facebook.net'], 'frame-src' => ['https://www.facebook.com'], 'form-action' => ['https://www.facebook.com']],
            'cookies' => [['_fbp', 'ads', 90], ['_fbc', 'ads', 90]],
        ],
        'tiktok_pixel' => [
            'company' => 'TikTok', 'category' => 'marketing', 'script' => 'rastreio-tiktok.js', 'id' => 'pixel_id', 'pattern' => '/^[A-Z0-9]{12,32}$/D', 'example' => 'C4ABCDEFGHIJ1234567K',
            'origins' => ['script-src' => ['https://analytics.tiktok.com', 'https://*.tiktokw.us'], 'img-src' => ['https://analytics.tiktok.com', 'https://*.tiktokw.us'], 'connect-src' => ['https://analytics.tiktok.com', 'https://*.tiktokw.us']],
            'cookies' => [['_ttp', 'ads', 390], ['_tt_enable_cookie', 'ads', 390]],
        ],
        'plausible' => ['company' => 'Plausible', 'suggested' => 'statistics', 'script' => 'rastreio-plausible.js', 'origins' => [], 'cookies' => []],
        'matomo' => ['company' => 'Matomo', 'suggested' => 'statistics', 'script' => 'rastreio-matomo.js', 'origins' => [], 'cookies' => [['_pk_id.*', 'visitor', 393], ['_pk_ses.*', 'session', 0]]],
        self::CUSTOM => ['company' => '', 'suggested' => 'marketing', 'script' => 'rastreio-externo.js', 'origins' => [], 'cookies' => []],
    ];

    /** Nome da origem no config de um serviço próprio => diretiva da política de conteúdo. */
    public const DIRECTIVES = ['script' => 'script-src', 'connect' => 'connect-src', 'image' => 'img-src', 'frame' => 'frame-src', 'style' => 'style-src', 'font' => 'font-src'];

    /**
     * @return array{company: string, category?: string, suggested?: string, script: string, id?: string, pattern?: string, example?: string, origins: array<string, list<string>>, cookies: list<array{string, string, int}>}|null
     */
    public static function find(string $name): ?array
    {
        return self::ALL[$name] ?? null;
    }
}
