<?php

declare(strict_types=1);

namespace AgentPress\Tests;

use AgentPress\Database\Db;
use AgentPress\Support\Clock;
use PHPUnit\Framework\TestCase;

/** Um site por classe de teste: as classes podem rodar em paralelo. */
abstract class IntegrationTestCase extends TestCase
{
    protected static Site $site;

    public static function setUpBeforeClass(): void
    {
        self::$site = Site::create(static::answers());
    }

    public static function tearDownAfterClass(): void
    {
        self::$site->destroy();
    }

    protected function tearDown(): void
    {
        Clock::freeze(null);
    }

    /** @return array<string, mixed> */
    protected static function answers(): array
    {
        return [];
    }

    protected static function db(): Db
    {
        return self::$site->get(Db::class);
    }

    /**
     * O limite de tentativas conta por janela fixa (de 15 em 15 minutos, por exemplo). Sem parar o relógio, um teste que
     * cruza a virada vê a contagem recomeçar.
     */
    protected static function sameWindow(): void
    {
        Clock::freeze(Clock::sql());
    }

    /**
     * Executa a função em N processos ao mesmo tempo e devolve o que cada um retornou.
     *
     * @param \Closure(int, Site): mixed $fn
     *
     * @return list<mixed>
     */
    protected static function parallel(int $n, \Closure $fn): array
    {
        $files = $pids = [];
        $start = microtime(true) + 0.4;
        // Cada processo abre a própria conexão; a do pai não pode ser compartilhada.
        for ($i = 0; $i < $n; ++$i) {
            $files[$i] = (string) tempnam(sys_get_temp_dir(), 'ap');
            $pid = pcntl_fork();
            if ($pid === 0) {
                $out = ['erro' => 'sem resposta'];
                try {
                    $site = self::$site->again();
                    time_sleep_until($start) ?: usleep(1);
                    $out = ['valor' => $fn($i, $site)];
                } catch (\Throwable $e) {
                    $out = ['erro' => $e::class . ': ' . $e->getMessage()];
                }
                file_put_contents($files[$i], serialize($out));
                // Encerra sem rodar os finalizadores do PHPUnit nem fechar a conexão do pai.
                posix_kill(posix_getpid(), SIGKILL);
            }
            $pids[] = $pid;
        }
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        $r = [];
        foreach ($files as $f) {
            $d = unserialize((string) file_get_contents($f));
            unlink($f);
            if (!is_array($d) || !array_key_exists('valor', $d)) {
                self::fail('Processo paralelo falhou: ' . (is_array($d) && is_string($d['erro'] ?? null) ? $d['erro'] : '?'));
            }
            $r[] = $d['valor'];
        }

        return $r;
    }
}
