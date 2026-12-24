<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

/**
 * De onde veio a sessão. Regras, na ordem:
 *  1. Etiquetas utm_ do endereço valem mais que tudo.
 *  2. Clique de anúncio (gclid, msclkid e afins) sem etiqueta: busca ou rede paga.
 *  3. Site de onde a pessoa veio: buscador, rede social, assistente de IA, e-mail ou outro site.
 *  4. Nada disso: acesso direto.
 *
 * Tudo aqui vem do navegador do visitante. Os valores passam por self::token(), que só deixa etiquetas curtas:
 * uma frase escrita para enganar o agente que lê o relatório vira "other".
 */
final class Attribution
{
    private const SEARCH = ['google' => 'google', 'bing' => 'bing', 'duckduckgo' => 'duckduckgo', 'yahoo' => 'yahoo', 'ecosia' => 'ecosia', 'yandex' => 'yandex', 'baidu' => 'baidu', 'qwant' => 'qwant', 'startpage' => 'startpage', 'search.brave' => 'brave'];

    private const SOCIAL = ['instagram' => 'instagram', 'facebook' => 'facebook', 'fb' => 'facebook', 'threads' => 'threads', 'tiktok' => 'tiktok', 'youtube' => 'youtube', 'youtu' => 'youtube', 'linkedin' => 'linkedin', 'lnkd' => 'linkedin', 'twitter' => 'x', 't.co' => 'x', 'x.com' => 'x', 'pinterest' => 'pinterest', 'reddit' => 'reddit', 'whatsapp' => 'whatsapp', 'wa.me' => 'whatsapp', 'telegram' => 'telegram', 't.me' => 'telegram', 'bsky' => 'bluesky', 'kwai' => 'kwai'];

    private const AI = ['chatgpt.com' => 'chatgpt', 'chat.openai.com' => 'chatgpt', 'claude.ai' => 'claude', 'perplexity.ai' => 'perplexity', 'gemini.google.com' => 'gemini', 'copilot.microsoft.com' => 'copilot'];

    private const MAIL = ['mail.google.com' => 'gmail', 'outlook.live.com' => 'outlook', 'outlook.office.com' => 'outlook', 'mail.yahoo.com' => 'yahoo-mail'];

    private const PAID = ['gclid' => 'google', 'gbraid' => 'google', 'wbraid' => 'google', 'msclkid' => 'bing', 'ttclid' => 'tiktok'];

    /**
     * @param array<string, string> $utm s, m, c (origem, meio, campanha) e k (nome do parâmetro de clique de anúncio)
     *
     * @return array{source: string, medium: string, campaign: string|null, referrer_host: string|null}
     */
    public static function from(array $utm, string $referrer, string $ownHost): array
    {
        $host = self::host($referrer, $ownHost);
        $campaign = self::token($utm['c'] ?? '', 60, 7);
        if (trim($utm['s'] ?? '') !== '') {
            $source = self::token($utm['s'] ?? '', 40, 4) ?? 'other';

            return ['source' => $source, 'medium' => self::medium($utm['m'] ?? ''), 'campaign' => $campaign, 'referrer_host' => $host];
        }
        $ad = self::PAID[$utm['k'] ?? ''] ?? null;
        if ($ad !== null) {
            return ['source' => $ad, 'medium' => 'paid', 'campaign' => $campaign, 'referrer_host' => $host];
        }
        if ($host === null) {
            return ['source' => 'direct', 'medium' => 'none', 'campaign' => $campaign, 'referrer_host' => null];
        }
        foreach ([['ai', self::AI], ['email', self::MAIL]] as [$medium, $list]) {
            foreach ($list as $h => $name) {
                if ($host === $h || str_ends_with($host, '.' . $h)) {
                    return ['source' => $name, 'medium' => $medium, 'campaign' => $campaign, 'referrer_host' => $host];
                }
            }
        }
        foreach ([['organic', self::SEARCH], ['social', self::SOCIAL]] as [$medium, $list]) {
            foreach ($list as $mark => $name) {
                // "google" vale para google.com.br e www.google.pt, mas não para google.site-qualquer.com.
                if (str_contains($mark, '.') ? ($host === $mark || str_ends_with($host, '.' . $mark) || str_starts_with($host, $mark . '.')) : preg_match('/(^|\.)' . $mark . '\.(com|co|net|org|[a-z]{2})(\.[a-z]{2})?$/D', $host) === 1) {
                    return ['source' => $name, 'medium' => $medium, 'campaign' => $campaign, 'referrer_host' => $host];
                }
            }
        }

        return ['source' => $host, 'medium' => 'referral', 'campaign' => $campaign, 'referrer_host' => $host];
    }

    /** Etiqueta curta em minúsculas, ou null. Frase longa vira "other". */
    public static function token(string $s, int $max, int $words): ?string
    {
        $s = trim(mb_strtolower(mb_scrub($s)));
        if ($s === '') {
            return null;
        }
        $s = (string) preg_replace('/\s+/u', '-', strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c', 'ñ' => 'n']));
        if (preg_match('/^[a-z0-9]+(?:[._+-]+[a-z0-9]+)*$/D', $s) !== 1 || strlen($s) > $max || count(preg_split('/[._+-]+/', $s) ?: []) > $words) {
            return 'other';
        }

        return $s;
    }

    private static function medium(string $m): string
    {
        $m = self::token($m, 30, 3) ?? 'campaign';

        return match (true) {
            preg_match('/^(cpc|ppc|cpm|cpa|paid|paid[-_]?search|paid[-_]?social|ads?|display|banner)$/D', $m) === 1 => 'paid',
            in_array($m, ['email', 'e-mail', 'mail', 'newsletter'], true) => 'email',
            preg_match('/^social([-_](media|network))?$/D', $m) === 1 => 'social',
            in_array($m, ['organic', 'organico', 'seo'], true) => 'organic',
            in_array($m, ['referral', 'referencia', 'parceiro', 'partner'], true) => 'referral',
            default => $m,
        };
    }

    private static function host(string $url, string $own): ?string
    {
        $h = parse_url($url, PHP_URL_HOST);
        if (!is_string($h) || !in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https', 'android-app'], true)) {
            return null;
        }
        $h = (string) preg_replace('/^(www|m|l|lm|amp|out)\./', '', strtolower($h));
        $labels = explode('.', $h);
        if (strlen($h) > 60 || preg_match('/^[a-z0-9.-]+$/D', $h) !== 1 || count($labels) > 5 || max(array_map(static fn (string $l): int => count(preg_split('/-+/', $l) ?: []), $labels)) > 4) {
            return 'other';
        }

        return $h === preg_replace('/^www\./', '', strtolower($own)) ? null : $h;
    }
}
