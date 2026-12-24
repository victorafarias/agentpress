<?php

declare(strict_types=1);

namespace AgentPress\Kernel;

final class Version
{
    public const CURRENT = '0.9.0';
    /** Versão da API de plugins. Só muda o primeiro número quando algo quebra. */
    public const PLUGIN_API = '1.0';

    /** Muda a cada versão e a cada arquivo editado. A data sozinha não basta: no pacote, todos os arquivos têm a mesma. */
    public static function asset(string $file): string
    {
        return self::CURRENT . '-' . base_convert((string) (int) @filemtime($file), 10, 36);
    }
}
