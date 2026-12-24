<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\I18n\Translator;
use AgentPress\Kernel\Paths;

/** Guias lidos pelos agentes. São os mesmos arquivos da documentação, em docs/manual. */
final readonly class Guides
{
    public function __construct(private Paths $paths)
    {
    }

    /** @return array<string, string> assunto => primeira linha de resumo */
    public function topics(string $locale = 'en'): array
    {
        $out = [];
        foreach (glob($this->dir($locale) . '/agentes/*.md') ?: [] as $f) {
            $lines = array_values(array_filter(array_map(trim(...), explode("\n", (string) file_get_contents($f)))));
            $out[basename($f, '.md')] = $lines[1] ?? '';
        }

        return $out;
    }

    public function read(string $topic, string $locale = 'en'): ?string
    {
        if (preg_match('/^[a-z-]{2,40}$/D', $topic) !== 1) {
            return null;
        }
        $s = @file_get_contents($this->dir($locale) . '/agentes/' . $topic . '.md');

        return $s === false ? null : $s;
    }

    private function dir(string $locale): string
    {
        return $this->paths->root . '/docs/manual/' . Translator::normalize($locale);
    }
}
