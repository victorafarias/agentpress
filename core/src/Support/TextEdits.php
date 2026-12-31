<?php

declare(strict_types=1);

namespace AgentPress\Support;

use AgentPress\Mcp\ToolError;

/**
 * Troca trechos de um texto longo sem que ele seja reenviado. Cada trecho precisa aparecer uma vez só: com duas, não há como saber
 * qual é, e trocar as duas mudaria o que ninguém pediu.
 */
final class TextEdits
{
    /**
     * @param array<string, string> $texts por nome
     * @param list<array<string, mixed>> $edits old_text, new_text e, com mais de um texto, sheet
     * @param string $read ferramenta que mostra o texto atual, para o erro ensinar
     *
     * @return array<string, string> só os textos que mudaram. O que está fora dos trechos sai byte a byte igual
     */
    public static function apply(array $texts, array $edits, string $read): array
    {
        $out = [];
        $problems = [];
        foreach ($edits as $i => $e) {
            $name = Data::str($e, 'sheet', (string) array_key_first($texts));
            $text = $out[$name] ?? $texts[$name] ?? '';
            $old = Data::str($e, 'old_text');
            $at = self::positions($text, $old);
            if (count($at) !== 1) {
                $problems[] = ['edit' => $i, 'field' => $name, 'found' => count($at)] + ($at === [] ? [] : ['lines' => array_map(static fn (int $p): int => substr_count($text, "\n", 0, $p) + 1, array_slice($at, 0, 10))]);
                continue;
            }
            $out[$name] = substr_replace($text, Data::str($e, 'new_text'), $at[0], strlen($old));
        }
        if ($problems !== []) {
            throw new ToolError('edit_text_mismatch', ['edit' => $problems[0]['edit'], 'field' => $problems[0]['field'], 'n' => $problems[0]['found'], 'read' => $read], ['problems' => $problems]);
        }

        return $out;
    }

    /**
     * Também as que se sobrepõem: "aa" aparece duas vezes em "aaa".
     *
     * @return list<int>
     */
    private static function positions(string $text, string $old): array
    {
        $out = [];
        for ($p = $old === '' ? false : strpos($text, $old); $p !== false; $p = strpos($text, $old, $p + 1)) {
            $out[] = $p;
        }

        return $out;
    }
}
