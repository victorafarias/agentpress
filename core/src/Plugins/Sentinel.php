<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Kernel\Config;
use AgentPress\Kernel\ContainerFactory;
use AgentPress\Kernel\ErrorPage;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use Psr\Log\LoggerInterface;

/**
 * Vigia o código dos plugins. Um erro comum é tratado por quem chamou. O que derruba o processo (memória,
 * tempo, exit) é tratado aqui, em dois pontos:
 *
 * 1. no encerramento da própria requisição, quando o PHP ainda chama esta classe;
 * 2. na requisição seguinte, por uma marca em disco, quando o processo morreu sem aviso.
 *
 * A marca é um arquivo travado enquanto o processo vive: arquivo com texto e sem trava é de um processo morto.
 */
final class Sentinel
{
    private const EXTRA_MEMORY = 67_108_864;
    private const FATAL = E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;

    /** @var array{plugin: ActivePlugin, point: string}|null */
    private ?array $inside = null;

    /** @var array<string, ActivePlugin> pasta da versão => plugin, para reconhecer de quem é um arquivo */
    private array $known = [];

    /** @var resource|null */
    private $mark;
    private string $markFile = '';
    private bool $armed = false;
    /** Limite de tempo da hospedagem, devolvido depois de cada execução. */
    private int $normal = 0;

    /**
     * Devolvida ao PHP no encerramento, para sobrar memória para registrar a falha.
     *
     * @phpstan-ignore property.onlyWritten
     */
    private ?string $reserve = null;

    public string $path = '';
    public bool $machine = false;

    public function __construct(private readonly Paths $paths, private readonly Config $config, private readonly Trials $trials, private readonly LoggerInterface $log)
    {
    }

    /**
     * Executa código do plugin com limite de tempo, sem deixar escapar texto solto para a página.
     *
     * @template T
     *
     * @param \Closure(): T $fn
     *
     * @return array{T, list<array{message: string, file: string, line: int, level: int}>} resultado e avisos do PHP
     */
    public function run(ActivePlugin $p, string $point, \Closure $fn, int $seconds): array
    {
        $this->arm($p);
        $outer = $this->inside;
        $this->inside = ['plugin' => $p, 'point' => $point];
        $this->mark();
        $notes = [];
        set_error_handler(function (int $level, string $message, string $file, int $line) use (&$notes, $p): bool {
            $ours = str_starts_with($file, $p->dir . '/');
            if ($ours && (error_reporting() & $level) !== 0 && ($level & (E_DEPRECATED | E_USER_DEPRECATED)) === 0 && count($notes) < 20) {
                $notes[] = ['message' => $message, 'file' => substr($file, strlen($p->dir) + 1), 'line' => $line, 'level' => $level];
            }

            return $ours;
        });
        $level = ob_get_level();
        ob_start();
        self::limit($seconds);
        try {
            return [$fn(), $notes];
        } finally {
            self::limit($this->normal);
            while (ob_get_level() > $level) {
                $echo = (string) ob_get_clean();
                if ($echo !== '') {
                    $this->trials->current?->record('echo', ['point' => $point, 'text' => mb_strcut($echo, 0, 200)]);
                }
            }
            restore_error_handler();
            $this->inside = $outer;
            $this->mark();
        }
    }

    private static function limit(int $seconds): void
    {
        if (function_exists('set_time_limit')) {
            @set_time_limit($seconds);
        }
    }

    private function arm(ActivePlugin $p): void
    {
        $this->known[$p->dir] = $p;
        if ($this->armed) {
            return;
        }
        $this->armed = true;
        $this->normal = (int) ini_get('max_execution_time');
        $this->reserve = str_repeat('.', 1_048_576);
        register_shutdown_function($this->shutdown(...));
        if ($this->trials->current !== null) {
            return;
        }
        $file = $this->paths->storage('plugins/marcas') . '/' . bin2hex(random_bytes(8));
        $h = @fopen($file, 'c+');
        if ($h !== false && flock($h, LOCK_EX | LOCK_NB)) {
            $this->mark = $h;
            $this->markFile = $file;
        }
    }

    private function mark(): void
    {
        if ($this->mark === null) {
            return;
        }
        rewind($this->mark);
        ftruncate($this->mark, 0);
        if ($this->inside !== null && !$this->inside['plugin']->trial) {
            fwrite($this->mark, Json::encode($this->facts($this->inside['plugin'], $this->inside['point'])));
        }
        fflush($this->mark);
    }

    /** @return array<string, mixed> */
    private function facts(ActivePlugin $p, string $point): array
    {
        return ['plugin_id' => $p->id, 'version_id' => $p->versionId, 'point' => $point, 'path' => $this->path];
    }

    /**
     * Falhas que ficaram por tratar: processos que morreram e registros que o banco não aceitou na hora.
     *
     * @param \Closure(array<string, mixed>): mixed $handle
     */
    public function recover(\Closure $handle): bool
    {
        $found = false;
        foreach (glob($this->paths->storage('plugins/falhas') . '/*.json') ?: [] as $f) {
            $d = Json::map(@file_get_contents($f) ?: '');
            if ($d !== []) {
                $handle($d);
                $found = true;
            }
            @unlink($f);
        }
        foreach (glob($this->paths->storage('plugins/marcas') . '/*') ?: [] as $f) {
            $h = @fopen($f, 'r+');
            if ($h === false) {
                continue;
            }
            $busy = 0;
            if (!flock($h, LOCK_EX | LOCK_NB, $busy)) {
                // Travada: o dono está vivo. Onde não existe trava, só a idade diz que ele morreu.
                if ($busy === 1 || (int) @filemtime($f) > time() - 900) {
                    fclose($h);
                    continue;
                }
            }
            $d = Json::map((string) stream_get_contents($h));
            if ($d === [] && (int) @filemtime($f) > time() - 5) {
                // Acabou de ser criada: o dono ainda vai travar.
                fclose($h);
                continue;
            }
            @unlink($f);
            fclose($h);
            if ($d !== []) {
                $handle($d + ['kind' => 'exit', 'message' => '', 'contained' => false, 'dead' => true]);
                $found = true;
            }
        }

        return $found;
    }

    private function shutdown(): void
    {
        $this->reserve = null;
        $e = error_get_last();
        $fatal = $e !== null && ($e['type'] & self::FATAL) !== 0;
        $in = $this->inside;
        if ($in === null && $fatal) {
            $p = $this->ownerOf($e['file']);
            $in = $p === null ? null : ['plugin' => $p, 'point' => 'shutdown'];
        }
        if ($in !== null) {
            $this->crashed($in['plugin'], $in['point'], $fatal ? $e : null);
        }
        if ($this->mark !== null) {
            @unlink($this->markFile);
            fclose($this->mark);
            $this->mark = null;
        }
    }

    /** @param array{type: int, message: string, file: string, line: int}|null $e null: o plugin encerrou o processo */
    private function crashed(ActivePlugin $p, string $point, ?array $e): void
    {
        self::limit(30);
        $max = \AgentPress\Installer\Probe::bytes((string) ini_get('memory_limit'));
        if ($max > 0) {
            @ini_set('memory_limit', (string) max($max, memory_get_usage(true) + self::EXTRA_MEMORY));
        }
        $m = $e['message'] ?? '';
        $failure = $this->facts($p, $point) + [
            'kind' => $e === null ? 'exit' : (str_contains($m, 'Allowed memory size') ? 'memory' : (str_contains($m, 'Maximum execution time') ? 'timeout' : 'fatal')),
            'message' => mb_strcut(explode("\n", $m)[0], 0, 1000), 'file' => $e !== null && str_starts_with($e['file'], $p->dir . '/') ? substr($e['file'], strlen($p->dir) + 1) : null, 'line' => $e['line'] ?? null, 'contained' => false,
        ];
        if ($failure['file'] === null) {
            $failure['line'] = null;
        }
        if ($this->trials->current !== null) {
            $this->trials->current->record('failure', ['slug' => $p->slug] + $failure);
            $this->page($p, $point, $failure, false);

            return;
        }
        // Primeiro no disco: se o banco não responder agora, a próxima requisição termina o serviço antes de carregar o plugin.
        $file = $this->paths->storage('plugins/falhas') . '/' . Ids::ulid() . '.json';
        @file_put_contents($file, Json::encode($failure, JSON_INVALID_UTF8_SUBSTITUTE));
        $gone = false;
        try {
            // Contêiner novo: a conexão desta requisição pode estar no meio de uma consulta ou de uma transação.
            $c = ContainerFactory::get($this->paths, $this->config);
            Kernel::service($c, Lifecycle::class)->failed($failure);
            $gone = Data::intOrNull(Kernel::service($c, Versions::class)->plugin($p->slug) ?? [], 'active_version_id') !== $p->versionId;
            @unlink($file);
        } catch (\Throwable $x) {
            $this->log->error('Falha de plugin ainda não registrada', ['exception' => $x]);
        }
        $this->page($p, $point, $failure, $gone);
    }

    /** @param array<string, mixed> $failure */
    private function page(ActivePlugin $p, string $point, array $failure, bool $again): void
    {
        if (headers_sent()) {
            return;
        }
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        header_remove('Content-Length');
        ErrorPage::afterCrash($this->paths, $this->machine, $p->slug, $point, $failure, $again);
    }

    private function ownerOf(string $file): ?ActivePlugin
    {
        foreach ($this->known as $dir => $p) {
            if (str_starts_with($file, $dir . '/')) {
                return $p;
            }
        }

        return null;
    }
}
