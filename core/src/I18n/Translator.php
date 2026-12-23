<?php

declare(strict_types=1);

namespace AgentPress\I18n;

/** Textos em português e inglês. Cada idioma é um arquivo PHP que devolve chave => texto. */
final class Translator
{
    public const LOCALES = ['pt-BR', 'en'];

    /** @var array<string, array<string, string>> */
    private array $loaded = [];

    private string $locale = 'pt-BR';

    public function __construct(private readonly string $dir)
    {
    }

    public function setLocale(string $locale): void
    {
        $this->locale = self::normalize($locale);
    }

    public function locale(): string
    {
        return $this->locale;
    }

    public static function normalize(string $locale): string
    {
        return str_starts_with(strtolower($locale), 'pt') ? 'pt-BR' : 'en';
    }

    /** @param array<string, string|int|float> $params */
    public function t(string $key, array $params = [], ?string $locale = null): string
    {
        $locale = $locale === null ? $this->locale : self::normalize($locale);
        $text = $this->load($locale)[$key] ?? $this->load('en')[$key] ?? $key;
        if (isset($params['n'])) {
            // "uma página|{n} páginas"
            $parts = explode('|', $text, 2);
            $text = (float) $params['n'] === 1.0 ? $parts[0] : ($parts[1] ?? $parts[0]);
        }
        foreach ($params as $k => $v) {
            $text = str_replace('{' . $k . '}', is_string($v) ? $v : (string) $v, $text);
        }

        return $text;
    }

    public function has(string $key): bool
    {
        return isset($this->load($this->locale)[$key]);
    }

    /** @return array<string, string> */
    private function load(string $locale): array
    {
        if (!isset($this->loaded[$locale])) {
            $all = [];
            foreach (glob($this->dir . '/' . $locale . '/*.php') ?: [] as $f) {
                $part = require $f;
                if (is_array($part)) {
                    foreach ($part as $k => $v) {
                        if (is_string($k) && is_string($v)) {
                            $all[$k] = $v;
                        }
                    }
                }
            }
            $this->loaded[$locale] = $all;
        }

        return $this->loaded[$locale];
    }
}
