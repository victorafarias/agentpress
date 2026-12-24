<?php

declare(strict_types=1);

namespace AgentPress\Update;

use AgentPress\Backup\BackupJob;
use AgentPress\Backup\Backups;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Mcp\ToolError;
use AgentPress\Net\Loopback;
use AgentPress\Queue\JobContext;
use AgentPress\Queue\JobHandler;
use AgentPress\Queue\Retry;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * Atualização em etapas: baixar e conferir, copiar o banco, extrair ao lado, trocar as pastas e testar o site.
 * O que está no ar só muda na troca, que são duas renomeações. Interrompida antes, continua de onde parou;
 * depois, a versão anterior vigia (core/guard.php).
 */
final readonly class UpdateJob implements JobHandler
{
    private const PAGES = ['/', '/painel/entrar'];

    public function __construct(private Paths $paths, private Channel $channel, private Backups $backups, private Loopback $loopback, private Report $report)
    {
    }

    public static function type(): string
    {
        return 'system.update';
    }

    public function transactional(): bool
    {
        return false;
    }

    public function handle(array $payload, JobContext $job): array
    {
        $version = Data::str($payload, 'version');
        try {
            return $this->advance($version, $payload, $job);
        } catch (Retry $e) {
            throw $e;
        } catch (ToolError $e) {
            // Repetir daqui a pouco daria no mesmo: assinatura, pacote ou endereço errado.
            $this->report->failed($version, $e, false);

            return ['updated' => false, 'version' => $version, 'why' => $e->getMessage()];
        } catch (\Throwable $e) {
            if ($job->lastAttempt) {
                $this->report->failed($version, $e->getMessage(), false);
            }
            throw $e;
        }
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function advance(string $version, array $payload, JobContext $job): array
    {
        if (Version::CURRENT === $version) {
            // O processo que trocou as pastas não chegou ao fim, e quem retomou a tarefa já é a versão nova.
            return $this->conclude($version, []);
        }
        $end = microtime(true) + BackupJob::seconds();
        $r = $this->channel->verify((string) @file_get_contents($this->work('versao.json')), is_file($this->channel->folder() . '/agentpress-' . $version . '.zip'));
        if ($r->version !== $version) {
            throw new ToolError('update_other_version', ['version' => $r->version]);
        }
        $s = Json::map(@file_get_contents($this->work('estado.json')) ?: '');
        if (Data::str($s, 'sha256') !== $r->sha256) {
            Swap::remove($this->paths->public . '/agentpress-nova');
            $s = $this->save(['sha256' => $r->sha256, 'backup' => Backups::newId(), 'next' => 0]);
        }
        $zip = $this->work('pacote.zip');
        if (!is_file($zip) || !hash_equals($r->sha256, (string) hash_file('sha256', $zip))) {
            $this->channel->fetch($r, $zip);
        }
        $job->progress(20);
        if ($this->backups->build(Data::str($s, 'backup'), 'update', false, max(1.0, $end - microtime(true))) === null) {
            throw new Retry(1, 'A atualização continua em seguida.');
        }
        $job->progress(45);
        $s = $this->extract($zip, $s, $version, $end);
        $job->progress(80);

        return $this->swap($version, $payload, $job);
    }

    /**
     * Extrai o núcleo novo ao lado do atual.
     *
     * @param array<string, mixed> $s
     *
     * @return array<string, mixed>
     */
    private function extract(string $zip, array $s, string $version, float $end): array
    {
        $to = $this->paths->public . '/agentpress-nova';
        if (Data::bool($s, 'extracted') && is_file($to . '/core/boot.php')) {
            return $s;
        }
        $z = new \ZipArchive();
        if ($z->open($zip) !== true) {
            throw new ToolError('update_bad_package');
        }
        for ($i = Data::int($s, 'next'); $i < $z->numFiles; ++$i) {
            $name = (string) $z->getNameIndex($i);
            // O resto do pacote (index.php e assets) também está dentro de agentpress/publicar.
            if (str_starts_with($name, 'agentpress/') && !str_ends_with($name, '/')) {
                if (preg_match('#(^|/)\.\.?(/|$)|[\\\\\x00-\x1F]|//#', $name) === 1) {
                    throw new ToolError('update_bad_package');
                }
                $file = $to . substr($name, 10);
                if (!is_dir(dirname($file)) && !@mkdir(dirname($file), 0o755, true) && !is_dir(dirname($file))) {
                    throw new \RuntimeException('Não foi possível criar a pasta ' . basename(dirname($file)));
                }
                $body = $z->getFromIndex($i);
                if ($body === false || @file_put_contents($file, $body) !== strlen($body)) {
                    throw new \RuntimeException('Acabou o espaço em disco.');
                }
            }
            if ($i % 200 === 199 && microtime(true) > $end) {
                $this->save(['next' => $i + 1] + $s);
                throw new Retry(1, 'A atualização continua em seguida.');
            }
        }
        $z->close();
        $code = (string) @file_get_contents($to . '/core/src/Kernel/Version.php');
        if (!str_contains($code, "'$version'") || !is_file($to . '/core/guard.php') || !is_file($to . '/vendor/autoload.php')) {
            throw new ToolError('update_bad_package');
        }

        return $this->save(['extracted' => true] + $s);
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return array<string, mixed>
     */
    private function swap(string $version, array $payload, JobContext $job): array
    {
        // Como o site responde agora. A versão nova não pode deixar nenhum destes pior.
        $before = [];
        foreach (self::PAGES as $p) {
            $before[$p] = $this->visit($p)[0];
        }
        // Daqui em diante as classes em disco são de outra versão: este processo não começa outra tarefa.
        $job->last();
        Swap::forward($this->paths->public, [
            'version' => $version, 'from' => Version::CURRENT, 'automatic' => Data::bool($payload, 'automatic'),
            'report' => $this->work('resultado.json'), 'stamp' => $this->paths->storage() . '/versao.txt',
        ]);

        return $this->conclude($version, $before);
    }

    /**
     * Testa a versão nova por fora, como um visitante, e a aceita ou devolve o lugar à anterior.
     *
     * @param array<string, int> $before situação de cada página antes da troca
     *
     * @return array<string, mixed>
     */
    private function conclude(string $version, array $before): array
    {
        $public = $this->paths->public;
        $note = Swap::trial($public);
        if ($note === null) {
            return self::outcome($public, $version);
        }
        $reached = false;
        foreach (self::PAGES as $p) {
            [$status, $body] = [0, ''];
            for ($i = 0; $i < 4; ++$i) {
                [$status, $body] = $this->visit($p);
                clearstatcache(true);
                if (Swap::trial($public) === null) {
                    // O vigia já resolveu, nesta visita ou na de outra pessoa.
                    return self::outcome($public, $version);
                }
                // A tela de entrada mostra a versão nos endereços dos arquivos: prova de que é a nova que responde.
                if ($status > 0 && $status < 500 && ($p === '/' || str_contains($body, '?v=' . $version . '-'))) {
                    break;
                }
                usleep(500_000);
            }
            $reached = $reached || $status > 0;
            $wrong = $p === '/painel/entrar' && $status > 0 && $status < 500 && !str_contains($body, '?v=' . $version . '-');
            if ($wrong || ($status >= 500 && ($before[$p] ?? 200) < 500) || ($status === 0 && ($before[$p] ?? 0) > 0)) {
                $why = $p . ': ' . ($wrong ? 'version' : 'HTTP ' . $status);
                // Quem devolve é o vigia, na visita: só o servidor web esquece o código que ele próprio guardou em memória.
                Swap::saveTrial($public, ['give_up' => $why] + $note);
                $this->visit('/');
                Swap::back($public, $why);
                // Esta visita põe a versão anterior em ordem e avisa o proprietário.
                $this->visit('/');

                return ['updated' => false, 'version' => $version, 'why' => $why];
            }
        }
        if ($reached) {
            Swap::accept($public);
        }

        // Sem alcançar a si mesmo, o site fica em prova: quem decide são as próximas visitas.
        return ['updated' => true, 'version' => $version];
    }

    /** @return array<string, mixed> */
    private static function outcome(string $public, string $version): array
    {
        return ['updated' => str_contains((string) @file_get_contents($public . '/agentpress/core/src/Kernel/Version.php'), "'$version'"), 'version' => $version];
    }

    /** @return array{int, string} */
    private function visit(string $path): array
    {
        return $this->loopback->request('GET', $path . '?_=' . bin2hex(random_bytes(4)), '', [], 25);
    }

    private function work(string $file): string
    {
        return $this->paths->storage('atualizacao') . '/' . $file;
    }

    /**
     * @param array<string, mixed> $s
     *
     * @return array<string, mixed>
     */
    private function save(array $s): array
    {
        $f = $this->work('estado.json');
        if (file_put_contents($f . '.tmp', Json::encode($s)) === false || !rename($f . '.tmp', $f)) {
            throw new \RuntimeException('Acabou o espaço em disco.');
        }

        return $s;
    }
}
