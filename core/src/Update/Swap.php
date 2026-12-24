<?php

declare(strict_types=1);

namespace AgentPress\Update;

/**
 * Troca das pastas do núcleo por renomeação. Fica sem dependências de propósito: também é carregada por
 * core/guard.php antes de qualquer outra coisa, quando a versão nova pode nem abrir.
 *
 * agentpress           a versão em uso
 * agentpress-nova      a que vai entrar (ou a que saiu por defeito)
 * agentpress-anterior  a de antes; index.php a usa se a principal faltar
 */
final class Swap
{
    /** A troca parou no meio, sem a versão nova ter rodado. A tarefa recomeça sozinha: não é falha a contar. */
    public const INTERRUPTED = 'interrupted';
    private const TRIAL = '/agentpress-anterior/em-prova.json';

    /**
     * Põe a versão nova no lugar. Interrompida em qualquer ponto, sobra sempre uma pasta que index.php sabe usar.
     *
     * @param array<string, mixed> $note
     */
    public static function forward(string $public, array $note): void
    {
        self::remove($public . '/agentpress-anterior');
        // Anotado antes da troca: o arquivo muda de lugar junto com a pasta.
        file_put_contents($public . '/agentpress/em-prova.json', (string) json_encode($note + ['since' => time(), 'failures' => 0], JSON_UNESCAPED_SLASHES));
        if (!rename($public . '/agentpress', $public . '/agentpress-anterior')) {
            @unlink($public . '/agentpress/em-prova.json');
            throw new \RuntimeException('Sem permissão para renomear a pasta agentpress.');
        }
        if (!rename($public . '/agentpress-nova', $public . '/agentpress')) {
            rename($public . '/agentpress-anterior', $public . '/agentpress');
            @unlink($public . '/agentpress/em-prova.json');
            throw new \RuntimeException('Sem permissão para renomear a pasta agentpress-nova.');
        }
        self::forgetCompiled($public);
    }

    /** Devolve o lugar à versão anterior e anota o motivo para ela contar ao proprietário. */
    public static function back(string $public, string $why): void
    {
        // Duas visitas podem falhar juntas. Quem chega depois espera e encontra tudo no lugar.
        $lock = @fopen($public . self::TRIAL, 'rb');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            return;
        }
        clearstatcache(true);
        $note = self::trial($public);
        if ($note === null || !is_dir($public . '/agentpress-anterior/core')) {
            return;
        }
        // Anotado antes da troca: a primeira visita à versão anterior pode chegar no instante seguinte.
        if ($why !== self::INTERRUPTED && is_string($note['report'] ?? null)) {
            @file_put_contents($note['report'], json_encode(['version' => $note['version'] ?? '', 'why' => mb_substr($why, 0, 500), 'at' => time()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
        }
        if (is_string($note['stamp'] ?? null)) {
            // Sem a marca, a versão que voltou refaz o que a outra mudou nos arquivos públicos.
            @unlink($note['stamp']);
        }
        if (is_dir($public . '/agentpress')) {
            self::remove($public . '/agentpress-nova');
            rename($public . '/agentpress', $public . '/agentpress-nova');
        }
        rename($public . '/agentpress-anterior', $public . '/agentpress');
        @unlink($public . '/agentpress/em-prova.json');
        self::forgetCompiled($public);
    }

    /** A versão nova passou: a anterior fica guardada, sem vigiar. */
    public static function accept(string $public): void
    {
        @unlink($public . self::TRIAL);
    }

    /** @return array<mixed>|null anotação da prova em andamento */
    public static function trial(string $public): ?array
    {
        $raw = @file_get_contents($public . self::TRIAL);
        $note = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($note) ? $note : null;
    }

    /** @param array<mixed> $note */
    public static function saveTrial(string $public, array $note): void
    {
        if (is_file($public . self::TRIAL)) {
            @file_put_contents($public . self::TRIAL, json_encode($note, JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
    }

    /** Os arquivos trocaram de conteúdo sem trocar de nome: o que o OPcache guardou não vale mais. */
    public static function forgetCompiled(string $public): void
    {
        clearstatcache(true);
        // Um a um, e não opcache_reset: este vale já para a requisição atual, e o outro só para as seguintes.
        if (function_exists('opcache_invalidate') && filter_var(ini_get('opcache.enable' . (PHP_SAPI === 'cli' ? '_cli' : '')), FILTER_VALIDATE_BOOL)) {
            foreach (self::scripts($public . '/agentpress') as $f) {
                @opcache_invalidate($f, true);
            }
        }
    }

    /**
     * Os arquivos PHP de uma pasta do núcleo. Outra visita pode trocar a pasta de lugar no meio da lista: aí a lista
     * acaba, porque quem trocou percorre a pasta inteira de novo. Deixar o erro subir faria a tarefa de atualização
     * recomeçar e instalar outra vez a versão recusada.
     *
     * @return \Generator<int, string>
     */
    public static function scripts(string $dir): \Generator
    {
        try {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
                if ($f instanceof \SplFileInfo && $f->getExtension() === 'php') {
                    yield $f->getPathname();
                }
            }
        } catch (\UnexpectedValueException) {
            clearstatcache(true);
        }
    }

    /** Apaga uma pasta do núcleo. Só aceita os nomes que esta classe cria. */
    public static function remove(string $dir): void
    {
        if (!in_array(basename($dir), ['agentpress-nova', 'agentpress-anterior'], true) || !is_dir($dir) || is_link($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($it as $f) {
            if ($f instanceof \SplFileInfo) {
                $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
        }
        @rmdir($dir);
    }
}
