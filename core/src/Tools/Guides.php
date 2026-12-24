<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\I18n\Translator;
use AgentPress\Kernel\Paths;

/**
 * Guias lidos pelos agentes. São os mesmos arquivos da documentação, em docs/manual: os técnicos em agentes/
 * e, ao lado, as páginas escritas para quem cuida do site, que o agente consulta para responder a pessoa.
 */
final readonly class Guides
{
    public function __construct(private Paths $paths)
    {
    }

    /** @return array<string, string> assunto => primeira linha de resumo */
    public function topics(string $locale = 'en', bool $people = true): array
    {
        $out = [];
        $files = [...glob($this->dir($locale) . '/agentes/*.md') ?: [], ...$people ? glob($this->dir($locale) . '/*.md') ?: [] : []];
        foreach ($files as $f) {
            if (basename($f) === 'README.md') {
                continue;
            }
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
        foreach (['/agentes/', '/'] as $folder) {
            if (is_file($f = $this->dir($locale) . $folder . $topic . '.md')) {
                return (string) file_get_contents($f);
            }
        }

        return null;
    }

    private function dir(string $locale): string
    {
        return $this->paths->root . '/docs/manual/' . Translator::normalize($locale);
    }
}
