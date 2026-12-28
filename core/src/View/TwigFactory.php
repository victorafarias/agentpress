<?php

declare(strict_types=1);

namespace AgentPress\View;

use AgentPress\I18n\Formatter;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Version;
use AgentPress\Support\Text;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\Markup;
use Twig\TwigFilter;
use Twig\TwigFunction;

/** Twig para as telas do próprio sistema (painel e instalador). Os sites usam outro ambiente, restrito. */
final class TwigFactory
{
    private const ICONS = [
        'ok' => '<path d="M2.5 7.5l3 3 6-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>',
        'atencao' => '<path d="M7 1.5l6 11H1z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M7 5.5v3.2M7 10.6v.1" stroke="currentColor" stroke-width="1.6" stroke-linecap="round"/>',
        'falha' => '<path d="M3 3l8 8M11 3l-8 8" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>',
        'neutro' => '<path d="M3 5h5.5a3 3 0 010 6H6M3 5l2.6-2.6M3 5l2.6 2.6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/>',
    ];

    /**
     * @param list<string> $dirs
     * @param \Closure(): string $csrf
     * @param \Closure(): string $tz
     */
    public static function create(array $dirs, string $cache, Translator $t, string $base, string $public, \Closure $csrf, \Closure $tz, bool $dev = false): Environment
    {
        $twig = new Environment(new FilesystemLoader($dirs), ['cache' => $cache, 'strict_variables' => true, 'auto_reload' => $dev, 'autoescape' => 'html']);
        $html = ['is_safe' => ['html']];
        $twig->addFunction(new TwigFunction('t', static fn (string $k, array $p = []): string => $t->t($k, self::params($p))));
        $twig->addFunction(new TwigFunction('url', static fn (string $p): string => $base . $p));
        $twig->addFunction(new TwigFunction('asset', static fn (string $f): string => $base . '/assets/' . $f . '?v=' . Version::asset($public . '/assets/' . $f)));
        $twig->addFunction(new TwigFunction('csrf', static fn (): Markup => new Markup('<input type="hidden" name="_csrf" value="' . htmlspecialchars($csrf()) . '">', 'UTF-8')));
        $twig->addFunction(new TwigFunction('icon', static fn (string $n): string => '<svg viewBox="0 0 14 14" aria-hidden="true">' . (self::ICONS[$n] ?? '') . '</svg>', $html));
        $twig->addFunction(new TwigFunction('estado', static fn (string $kind, string $key, array $p = []): string => '<span class="estado estado-' . $kind . '"><svg viewBox="0 0 14 14" aria-hidden="true">' . (self::ICONS[$kind] ?? '') . '</svg>' . htmlspecialchars($t->t($key, self::params($p))) . '</span>', $html));
        $twig->addFunction(new TwigFunction('locale', $t->locale(...)));
        $twig->addFilter(new TwigFilter('n', static fn (int|float|string|null $n, int $d = 0): string => Formatter::number((float) $n, $t->locale(), $d)));
        $twig->addFilter(new TwigFilter('pct', static fn (int|float|null $n, int $d = 0): string => Formatter::percent((float) $n, $t->locale(), $d)));
        $twig->addFilter(new TwigFilter('data', static fn (?string $utc, string $style = 'datetime'): string => $utc === null || $utc === '' ? '' : Formatter::date($utc, $t->locale(), $tz(), $style)));
        // Dia já no fuso do site (AAAA-MM-DD): só formata, sem converter.
        $twig->addFilter(new TwigFilter('dia', static fn (string $day): string => Formatter::date($day, $t->locale(), 'UTC', 'day')));
        $twig->addFilter(new TwigFilter('json_seguro', static fn (mixed $v): string => \AgentPress\Support\Json::encode($v, JSON_HEX_TAG | JSON_HEX_AMP), $html));
        // O caminho gravado de uma página, como quem visita o vê.
        $twig->addFilter(new TwigFilter('endereco', Text::address(...)));
        $twig->addFilter(new TwigFilter('bytes', static fn (int|string|null $b): string => Formatter::bytes((int) $b, $t->locale())));

        return $twig;
    }

    /**
     * @param array<array-key, mixed> $p
     *
     * @return array<string, string|int|float>
     */
    private static function params(array $p): array
    {
        $out = [];
        foreach ($p as $k => $v) {
            $out[(string) $k] = is_int($v) || is_float($v) || is_string($v) ? $v : ($v instanceof \Stringable ? (string) $v : '');
        }

        return $out;
    }
}
