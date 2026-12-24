<?php

declare(strict_types=1);

namespace AgentPress\Backup;

/**
 * Arquivo tar comum (ustar). Diferente do ZIP, dá para acrescentar um arquivo por vez sem regravar o que já está
 * pronto: a cópia pode ser feita aos poucos e continuar de onde parou. Qualquer programa de compactação abre.
 */
final class Tar
{
    private const BLOCK = 512;

    /**
     * Acrescenta um arquivo do disco e devolve o SHA-256 do que entrou.
     *
     * @param resource $out aberto para escrita, posicionado no fim
     */
    public static function addFile($out, string $name, string $source): string
    {
        $in = @fopen($source, 'rb');
        if ($in === false) {
            throw new \RuntimeException('Não foi possível ler ' . $name);
        }
        try {
            $size = (int) (fstat($in)['size'] ?? 0);
            self::write($out, self::header($name, $size, (int) filemtime($source)));
            $hash = hash_init('sha256');
            for ($left = $size; $left > 0; $left -= strlen($chunk)) {
                $chunk = (string) fread($in, min(1 << 20, $left));
                if ($chunk === '') {
                    // O arquivo encolheu durante a leitura: o espaço já declarado precisa ser preenchido.
                    $chunk = str_repeat("\0", min(1 << 20, $left));
                }
                hash_update($hash, $chunk);
                self::write($out, $chunk);
            }
            self::write($out, self::padding($size));

            return hash_final($hash);
        } finally {
            fclose($in);
        }
    }

    /** @param resource $out */
    public static function addText($out, string $name, string $text): void
    {
        self::write($out, self::header($name, strlen($text), time()) . $text . self::padding(strlen($text)));
    }

    /** @param resource $out */
    public static function finish($out): void
    {
        self::write($out, str_repeat("\0", self::BLOCK * 2));
        fflush($out);
    }

    /**
     * Lê o cabeçalho que começa em $at.
     *
     * @param resource $in
     *
     * @return array{name: string, size: int, data: int, next: int}|null nulo no fim do arquivo
     */
    public static function entry($in, int $at): ?array
    {
        fseek($in, $at);
        $h = (string) fread($in, self::BLOCK);
        if (strlen($h) < self::BLOCK || trim($h, "\0") === '') {
            return null;
        }
        $sum = 0;
        for ($i = 0; $i < self::BLOCK; ++$i) {
            $sum += $i >= 148 && $i < 156 ? 32 : ord($h[$i]);
        }
        if ($sum !== (int) octdec(trim(substr($h, 148, 8), "\0 "))) {
            throw new \RuntimeException('A cópia está danificada.');
        }
        $prefix = rtrim(substr($h, 345, 155), "\0");
        $size = (int) octdec(trim(substr($h, 124, 12), "\0 "));

        return ['name' => ($prefix === '' ? '' : $prefix . '/') . rtrim(substr($h, 0, 100), "\0"), 'size' => $size, 'data' => $at + self::BLOCK, 'next' => $at + self::BLOCK + $size + strlen(self::padding($size))];
    }

    /**
     * Copia o conteúdo de um item para o disco e devolve o SHA-256.
     *
     * @param resource $in
     * @param array{name: string, size: int, data: int, next: int} $entry
     */
    public static function extract($in, array $entry, string $to): string
    {
        $out = @fopen($to, 'wb');
        if ($out === false) {
            throw new \RuntimeException('Não foi possível gravar ' . $entry['name']);
        }
        try {
            fseek($in, $entry['data']);
            $hash = hash_init('sha256');
            for ($left = $entry['size']; $left > 0; $left -= strlen($chunk)) {
                $chunk = (string) fread($in, min(1 << 20, $left));
                if ($chunk === '') {
                    throw new \RuntimeException('A cópia está incompleta.');
                }
                hash_update($hash, $chunk);
                self::write($out, $chunk);
            }

            return hash_final($hash);
        } finally {
            fclose($out);
        }
    }

    /**
     * @param resource $in
     * @param array{name: string, size: int, data: int, next: int} $entry
     */
    public static function text($in, array $entry, int $max = 1 << 20): string
    {
        fseek($in, $entry['data']);

        return $entry['size'] === 0 ? '' : (string) stream_get_contents($in, min($max, $entry['size']));
    }

    /** O formato divide nomes longos em duas partes, em uma barra. */
    public static function fits(string $name): bool
    {
        return self::split($name) !== null;
    }

    /** @return array{string, string}|null */
    private static function split(string $name): ?array
    {
        if (strlen($name) <= 100) {
            return ['', $name];
        }
        for ($i = strpos($name, '/', max(0, strlen($name) - 101)); $i !== false && $i <= 155; $i = strpos($name, '/', $i + 1)) {
            if ($i > 0) {
                return [substr($name, 0, $i), substr($name, $i + 1)];
            }
        }

        return null;
    }

    private static function header(string $name, int $size, int $mtime): string
    {
        [$prefix, $short] = self::split($name) ?? throw new \RuntimeException('Nome longo demais para a cópia: ' . $name);
        $h = pack('a100a8a8a8a12a12', $short, "0000644\0", "0000000\0", "0000000\0", sprintf("%011o\0", $size), sprintf("%011o\0", $mtime));
        $tail = pack('a1a100a6a2a32a32a8a8a155a12', '0', '', "ustar\0", '00', '', '', "0000000\0", "0000000\0", $prefix, '');
        $sum = 8 * 32;
        foreach (str_split($h . $tail) as $c) {
            $sum += ord($c);
        }

        return $h . sprintf("%06o\0 ", $sum) . $tail;
    }

    private static function padding(int $size): string
    {
        return str_repeat("\0", (self::BLOCK - $size % self::BLOCK) % self::BLOCK);
    }

    /** @param resource $out */
    private static function write($out, string $bytes): void
    {
        if ($bytes !== '' && fwrite($out, $bytes) !== strlen($bytes)) {
            throw new \RuntimeException('Acabou o espaço em disco.');
        }
    }
}
