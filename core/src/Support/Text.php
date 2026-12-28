<?php

declare(strict_types=1);

namespace AgentPress\Support;

final class Text
{
    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ß' => 'ss', 'æ' => 'ae', 'œ' => 'oe',
    ];

    public static function slug(string $s, int $max = 80): string
    {
        $s = strtr(mb_strtolower(trim($s)), self::ACCENTS);
        $s = trim((string) preg_replace('/[^a-z0-9]+/', '-', $s), '-');

        return trim(substr($s, 0, $max), '-');
    }

    /** Texto puro a partir de HTML ou texto. A saída não é segura para HTML: quem mostra precisa escapar. */
    public static function excerpt(string $s, int $max = 160): string
    {
        $s = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($s), ENT_QUOTES | ENT_HTML5)));
        if (mb_strlen($s) <= $max) {
            return $s;
        }
        $cut = mb_substr($s, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');

        return rtrim($space !== false && $space > $max / 2 ? mb_substr($cut, 0, $space) : $cut, ' ,.;:') . '…';
    }

    /** Remove caracteres de controle e limita o tamanho. Para texto de terceiros. */
    public static function clean(string $s, int $max = 1000): string
    {
        $s = mb_scrub($s, 'UTF-8');
        $s = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{2069}\x{FEFF}\x{E0000}-\x{E007F}]/u', '', $s);

        return mb_substr(trim($s), 0, $max);
    }

    /** O caminho de uma página, como é gravado: começa com barra, sem barra no fim, sem trechos vazios. O endereço público vem de address(). */
    public static function path(string $p): string
    {
        $p = '/' . trim(trim($p), '/');
        $p = (string) preg_replace('#/{2,}#', '/', $p);

        return mb_strtolower($p);
    }

    public static function validPath(string $p): bool
    {
        return $p === '/' || preg_match('#^(/[a-z0-9][a-z0-9._-]*)+$#D', $p) === 1;
    }

    /** O endereço público de uma página: termina com barra, menos quando tem cara de arquivo, como /tabela.html. Parâmetros e âncora continuam. */
    public static function address(string $path): string
    {
        $end = strcspn($path, '?#');
        $p = rtrim(substr($path, 0, $end), '/');

        return $p . (preg_match('/\.[a-z][a-z0-9]{1,9}$/iD', $p) === 1 ? '' : '/') . substr($path, $end);
    }

    public static function email(string $e): ?string
    {
        $e = mb_strtolower(trim($e));

        return strlen($e) <= 190 && filter_var($e, FILTER_VALIDATE_EMAIL) !== false ? $e : null;
    }
}
