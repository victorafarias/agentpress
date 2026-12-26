<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Media\FontFile;
use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;

/**
 * Fontes que o tema declara além das que vêm com o sistema: arquivos da biblioteca de mídia, servidos daqui,
 * ou um provedor de fora, só quando quem é dono do site liga isso no painel: o endereço IP de cada visitante chega ao provedor.
 */
final readonly class Fonts
{
    /** provedor => [folha de estilo, origem dos arquivos] */
    public const PROVIDERS = ['google' => ['https://fonts.googleapis.com/css2', 'https://fonts.gstatic.com']];
    private const FALLBACKS = ['sans' => 'system-ui, sans-serif', 'serif' => 'Georgia, serif', 'mono' => 'ui-monospace, Consolas, monospace'];
    private const MAX = 8;
    private const MAX_FILES = 8;

    public function __construct(private MediaLibrary $media, private Settings $settings)
    {
    }

    public function provider(): string
    {
        $p = $this->settings->str('fonts.provider');

        return isset(self::PROVIDERS[$p]) ? $p : '';
    }

    /**
     * Confere as fontes declaradas. null remove uma.
     *
     * @param array<string, mixed> $fonts as que o tema já tem
     * @param array<string, mixed> $in
     * @param list<array<string, mixed>> $problems
     *
     * @return array<string, mixed>
     */
    public function read(array $fonts, array $in, array &$problems): array
    {
        foreach ($in as $name => $v) {
            $name = (string) $name;
            if ($v === null) {
                unset($fonts[$name]);
                continue;
            }
            $found = [];
            $bad = static function (string $field, string $why) use (&$found, $name): void {
                $found[] = ['field' => "fonts.$name" . ($field === '' ? '' : '.' . $field), 'problem' => $why];
            };
            $f = Data::toMap($v);
            if (preg_match('/^[a-z][a-z0-9-]{0,39}$/D', $name) !== 1 || isset(Themes::FONTS[$name])) {
                $bad('', 'name: lowercase letters, numbers and -, starting with a letter, and not the name of a font that comes with the system: ' . implode(', ', array_keys(Themes::FONTS)));
            }
            $family = trim(Data::str($f, 'family'));
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9 ]{0,59}$/D', $family) !== 1) {
                $bad('family', 'the name of the family, only letters without accents, numbers and spaces, for example "Playfair Display"');
            }
            $fallback = Data::str($f, 'fallback', 'sans');
            if (!isset(self::FALLBACKS[$fallback])) {
                $bad('fallback', 'use one of: ' . implode(', ', array_keys(self::FALLBACKS)));
            }
            $font = ['source' => Data::str($f, 'source'), 'family' => $family, 'fallback' => $fallback];
            if ($font['source'] === 'media') {
                $font['files'] = $this->files(Data::maps($f, 'files'), $bad);
            } elseif (isset(self::PROVIDERS[$font['source']])) {
                if ($this->provider() !== $font['source']) {
                    $bad('source', 'this site does not load fonts from ' . $font['source'] . '. Only the owner can turn it on, in the panel: People, Integrations. Without that, upload the font files with media_upload and use source "media"');
                }
                $weights = array_values(array_unique(array_map(Data::toInt(...), Data::list($f, 'weights'))));
                sort($weights);
                foreach ($weights as $w) {
                    if ($w < 100 || $w > 900 || $w % 100 !== 0) {
                        $bad('weights', 'a list with 100, 200 ... 900, only the ones the family has');
                    }
                }
                $font['weights'] = $weights === [] ? [400, 700] : $weights;
                $font['italic'] = Data::bool($f, 'italic');
            } else {
                $bad('source', 'use "media" (files in the library) or ' . implode(', ', array_keys(self::PROVIDERS)));
            }
            $found === [] ? $fonts[$name] = $font : array_push($problems, ...$found);
        }
        if (count($fonts) > self::MAX) {
            $problems[] = ['field' => 'fonts', 'problem' => 'up to ' . self::MAX];
        }

        return $fonts;
    }

    /**
     * @param list<array<string, mixed>> $files
     * @param \Closure(string, string): void $bad
     *
     * @return list<array<string, mixed>>
     */
    private function files(array $files, \Closure $bad): array
    {
        if ($files === [] || count($files) > self::MAX_FILES) {
            $bad('files', 'a list of 1 to ' . self::MAX_FILES . ' files: {"media": id, "weight": 400 or "100 900" for a variable font, "style": normal or italic}');
        }
        $out = [];
        foreach (array_slice($files, 0, self::MAX_FILES) as $i => $f) {
            $m = $this->media->find(Data::str($f, 'media'));
            if ($m === null || !str_starts_with($m->mime, 'font/')) {
                $bad("files.$i.media", 'no font with this id. Upload a woff2, woff, ttf or otf file with media_upload');
            } elseif ($m->restricted()) {
                $bad("files.$i.media", 'this file is only for members, and every visitor needs the font. Upload it with visibility public');
            }
            $weight = Data::toStr($f['weight'] ?? 400);
            if (preg_match('/^[1-9]\d{2}( [1-9]\d{2})?$/D', $weight) !== 1) {
                $bad("files.$i.weight", 'use 100 to 900, or a range like "100 900" for a variable font');
            }
            $style = Data::str($f, 'style', 'normal');
            if (!in_array($style, ['normal', 'italic'], true)) {
                $bad("files.$i.style", 'use normal or italic');
            }
            $out[] = ['media' => Data::str($f, 'media'), 'weight' => $weight, 'style' => $style];
        }

        return $out;
    }

    /**
     * O que o tema precisa para usar as fontes declaradas: nome CSS de cada uma e os arquivos dela.
     * Só as que título e texto usam. Fonte que não pode carregar vira a reserva, e a página continua legível.
     *
     * @param array<string, mixed> $theme
     *
     * @return array<string, array{string, string}> nome => [família CSS, @font-face]
     */
    public function used(array $theme, PageState $s): array
    {
        $out = [];
        foreach (['heading', 'body'] as $k) {
            $name = Data::str($theme, 'type.' . $k);
            $f = Data::map(Data::map($theme, 'fonts'), $name);
            if ($f === [] || isset($out[$name])) {
                continue;
            }
            $source = Data::str($f, 'source');
            $family = Data::str($f, 'family');
            $faces = '';
            if ($source === 'media') {
                foreach (Data::maps($f, 'files') as $file) {
                    $m = $this->media->find(Data::str($file, 'media'));
                    $s->tag('media:' . Data::str($file, 'media'));
                    $ext = $m === null ? '' : pathinfo($m->path, PATHINFO_EXTENSION);
                    if ($m !== null && !$m->restricted() && isset(FontFile::FORMATS[$ext])) {
                        $faces .= "@font-face{font-family:\"$family\";src:url(\"" . $this->media->url($m) . '") format("' . FontFile::FORMATS[$ext] . '");font-weight:' . Data::str($file, 'weight', '400') . ';font-style:' . Data::str($file, 'style', 'normal') . ';font-display:swap}';
                    }
                }
            } elseif ($source === $this->provider() && isset(self::PROVIDERS[$source])) {
                [$sheet, $files] = self::PROVIDERS[$source];
                $s->sheets[self::address($sheet, $f)] = true;
                $s->allow($sheet, 'style-src');
                $s->allow($files, 'font-src');
            }
            $out[$name] = ["\"$family\", " . self::FALLBACKS[Data::str($f, 'fallback', 'sans')], $faces];
        }

        return $out;
    }

    /**
     * Fontes em uso que hoje não carregam: o arquivo saiu da biblioteca ou o provedor foi desligado.
     *
     * @param array<string, mixed> $theme
     *
     * @return list<array{font: string, problem: string}>
     */
    public function problems(array $theme): array
    {
        $out = [];
        foreach (array_unique([Data::str($theme, 'type.heading'), Data::str($theme, 'type.body')]) as $name) {
            $f = Data::map(Data::map($theme, 'fonts'), $name);
            $source = Data::str($f, 'source');
            if ($source === 'media') {
                foreach (Data::maps($f, 'files') as $file) {
                    $m = $this->media->find(Data::str($file, 'media'));
                    if ($m === null || $m->restricted()) {
                        $out[] = ['font' => $name, 'problem' => 'the file ' . Data::str($file, 'media') . ($m === null ? ' is not in the library' : ' is only for members')];
                    }
                }
            } elseif ($source !== '' && $source !== $this->provider()) {
                $out[] = ['font' => $name, 'problem' => "the owner turned $source fonts off in the panel"];
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $f */
    private static function address(string $sheet, array $f): string
    {
        $weights = array_map(Data::toInt(...), Data::list($f, 'weights'));
        $axis = 'wght@' . implode(';', $weights);
        if (Data::bool($f, 'italic')) {
            $axis = 'ital,wght@' . implode(';', [...array_map(static fn (int $w): string => "0,$w", $weights), ...array_map(static fn (int $w): string => "1,$w", $weights)]);
        }

        return $sheet . '?family=' . str_replace(' ', '+', Data::str($f, 'family')) . ':' . $axis . '&display=swap';
    }

    /** O começo da página: abre a conexão antes de precisar dela e chama a folha do provedor. */
    public static function links(PageState $s): string
    {
        if ($s->sheets === []) {
            return '';
        }
        $out = '';
        foreach (self::PROVIDERS as [$sheet, $files]) {
            foreach (array_keys($s->sheets) as $url) {
                if (str_starts_with($url, $sheet)) {
                    $out .= ($out === '' ? '<link rel="preconnect" href="' . substr($sheet, 0, (int) strrpos($sheet, '/')) . '"><link rel="preconnect" href="' . $files . '" crossorigin>' : '') . '<link rel="stylesheet" href="' . htmlspecialchars($url) . '">';
                }
            }
        }

        return $out;
    }
}
