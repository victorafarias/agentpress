<?php

declare(strict_types=1);

namespace AgentPress\Theme;

/**
 * Mexe no CSS sem tocar no que é texto: o que está entre aspas e o conteúdo de url() saem byte a byte como entraram.
 * Tudo que troca espaços, comentários ou sinais no CSS de um site passa por aqui.
 */
final class CssText
{
    /** Possessivos de propósito: uma imagem data: tem dezenas de milhares de caracteres, e a expressão não pode voltar atrás neles. */
    private const QUOTED = '"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+"|\'[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+\'';
    private const URL = '(?<![\w-])url\((?:[^"\'()\\\\]++|\\\\.|' . self::QUOTED . ')*+\)';
    private const COMMENT = '/\*.*?\*/';

    /**
     * Aplica a função em cada trecho que não é texto.
     *
     * @param \Closure(string): string $do
     */
    public static function outside(string $css, \Closure $do): string
    {
        $parts = preg_split('~(' . self::URL . '|' . self::QUOTED . ')~is', $css, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $css;
        }
        foreach ($parts as $n => $p) {
            // Nas posições ímpares ficam os textos.
            if ($n % 2 === 0 && $p !== '') {
                $parts[$n] = $do($p);
            }
        }

        return implode('', $parts);
    }

    /** Sem espaços que não mudam nada. Quem chama já tirou os comentários. */
    public static function compact(string $css): string
    {
        return self::outside($css, static fn (string $p): string => (string) preg_replace(['/\s+/', '/\s*([{};,>])\s*/'], [' ', '$1'], $p));
    }

    /** Sem comentários, com as mesmas linhas: o número da linha de um erro continua certo. O que parece comentário dentro de um texto fica. */
    public static function withoutComments(string $css): string
    {
        return preg_replace_callback('~' . self::URL . '|' . self::QUOTED . '|(' . self::COMMENT . ')~is', static fn (array $m): string => isset($m[1]) ? str_repeat("\n", substr_count($m[1], "\n")) : $m[0], $css) ?? $css;
    }

    /** O mesmo CSS, com cada texto entre aspas trocado por um do mesmo tamanho sem sinal nenhum: serve para achar onde cada coisa começa. */
    public static function masked(string $css): string
    {
        return preg_replace_callback('~' . self::QUOTED . '~s', static fn (array $m): string => str_repeat('_', strlen($m[0])), $css) ?? $css;
    }
}
