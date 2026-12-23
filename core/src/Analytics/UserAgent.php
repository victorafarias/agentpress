<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

/** Classifica o navegador em poucas categorias. O texto original nunca é guardado. */
final class UserAgent
{
    private const BOTS = '/bot\b|bots\b|crawl|spider|slurp|headless|phantom|lighthouse|pagespeed|gtmetrix|pingdom|uptime|monitor|statuscake|preview|scan|fetch|scrap|archiv|validator|curl|wget|python|perl|ruby|java\/|go-http|okhttp|axios|node|httpclient|libwww|facebookexternalhit|meta-external|whatsapp|telegram|embedly|gptbot|claude|perplexity|ccbot|bytespider|amazonbot|applebot|googleother|google-inspectiontool|bingpreview|yandex|baidu|semrush|ahrefs|mj12|dotbot|petal|dataforseo/i';

    public static function isBot(string $ua): bool
    {
        // Navegador de verdade se apresenta como Mozilla/5.0 e diz o sistema entre parênteses.
        return strlen($ua) < 40 || !str_starts_with($ua, 'Mozilla/') || preg_match(self::BOTS, $ua) === 1;
    }

    /** @return array{device: string, browser: string, os: string} */
    public static function parse(string $ua): array
    {
        $tablet = preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua) === 1 || (str_contains($ua, 'Android') && !str_contains($ua, 'Mobile'));
        $mobile = preg_match('/Mobi|iPhone|iPod|Android/i', $ua) === 1;
        $os = match (true) {
            preg_match('/iPhone|iPad|iPod/', $ua) === 1 => 'iOS',
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Mac OS X') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'other',
        };
        $browser = match (true) {
            preg_match('/Instagram/', $ua) === 1 => 'Instagram',
            preg_match('/FBAN|FBAV/', $ua) === 1 => 'Facebook',
            preg_match('/Edg(e|A|iOS)?\//', $ua) === 1 => 'Edge',
            preg_match('/OPR\/|Opera/', $ua) === 1 => 'Opera',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            preg_match('/Firefox\/|FxiOS/', $ua) === 1 => 'Firefox',
            preg_match('/Chrome\/|CriOS/', $ua) === 1 => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            default => 'other',
        };

        return ['device' => $tablet ? 'tablet' : ($mobile ? 'mobile' : ($os === 'other' ? 'other' : 'desktop')), 'browser' => $browser, 'os' => $os];
    }
}
