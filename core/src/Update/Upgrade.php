<?php

declare(strict_types=1);

namespace AgentPress\Update;

use AgentPress\Database\Db;
use AgentPress\Database\Migrator;
use AgentPress\Kernel\Paths;
use AgentPress\Kernel\Version;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;
use AgentPress\Support\Json;

/**
 * Primeira visita com um núcleo diferente do que atendeu a última: aplica as migrações, publica os arquivos da
 * interface e limpa o que a outra versão guardou. Vale para a atualização automática, para os arquivos copiados
 * por FTP, com número novo ou não, e para a volta à versão anterior.
 */
final readonly class Upgrade
{
    public function __construct(
        private Paths $paths,
        private Db $db,
        private Migrator $migrator,
        private PageCache $cache,
        private Report $report,
    ) {
    }

    public static function needed(Paths $paths): bool
    {
        return @file_get_contents($paths->storage() . '/versao.txt') !== Version::stamp();
    }

    public static function mark(Paths $paths): void
    {
        file_put_contents($paths->storage() . '/versao.txt', Version::stamp(), LOCK_EX);
    }

    public function run(): void
    {
        // Quem chega junto espera aqui; quando a trava abre, já está pronto.
        $this->db->lock('upgrade', 60, function (): void {
            if (!self::needed($this->paths) || !$this->installed()) {
                return;
            }
            $before = @file_get_contents($this->paths->storage() . '/versao.txt');
            // O proprietário é avisado de versões, e não de pacotes com o mesmo número.
            $from = is_string($before) ? explode('+', $before)[0] : '';
            $applied = $this->migrator->run();
            $this->publish();
            foreach (glob($this->paths->storage('cache') . '/*', GLOB_ONLYDIR) ?: [] as $d) {
                if (basename($d) !== Version::stamp()) {
                    self::clear($d);
                }
            }
            $this->cache->clear();
            self::mark($this->paths);
            $this->tell($from, $applied);
        });
    }

    /** Uma visita que começou na versão recusada pode chegar aqui depois que ela saiu do lugar. */
    private function installed(): bool
    {
        clearstatcache(true);

        $code = (string) @file_get_contents($this->paths->root . '/core/src/Kernel/Version.php');

        return str_contains($code, "'" . Version::CURRENT . "'") && str_contains($code, "'" . Version::BUILD . "'");
    }

    /** @param list<string> $applied */
    private function tell(string $from, array $applied): void
    {
        $file = $this->paths->storage('atualizacao') . '/resultado.json';
        $failed = Json::map(@file_get_contents($file) ?: '');
        if (Data::str($failed, 'version') === Version::CURRENT) {
            // Esta é a versão recusada, ainda no lugar por um instante. Quem conta é a anterior, ao voltar.
            return;
        }
        @unlink($file);
        if ($failed !== []) {
            $this->report->failed(Data::str($failed, 'version'), Data::str($failed, 'why'), true);
        } elseif ($from !== '' && $from !== Version::CURRENT) {
            $this->report->done($from, $applied, Data::bool(Data::toMap(Swap::trial($this->paths->public)), 'automatic'));
        }
    }

    /** Leva os arquivos públicos do pacote para a pasta do site. */
    private function publish(): void
    {
        $from = $this->paths->root . '/publicar';
        if (!is_dir($from . '/assets')) {
            // No código-fonte a pasta pública é uma só.
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($from . '/assets', \FilesystemIterator::SKIP_DOTS));
        /** @var \SplFileInfo $f */
        foreach ($it as $f) {
            $name = substr(str_replace('\\', '/', $f->getPathname()), strlen($from) + 1);
            self::copy($f->getPathname(), $this->paths->public . '/' . $name);
        }
        // Só troca a entrada se ela ainda é a do sistema. O .htaccess nunca: a hospedagem e a pessoa mexem nele.
        if (str_contains((string) @file_get_contents($this->paths->public . '/index.php'), 'agentpress_boot($raiz')) {
            self::copy($from . '/index.php', $this->paths->public . '/index.php');
        }
    }

    private static function copy(string $from, string $to): void
    {
        if (is_file($to) && hash_file('sha256', $to) === hash_file('sha256', $from)) {
            return;
        }
        if (!is_dir(dirname($to))) {
            @mkdir(dirname($to), 0o755, true);
        }
        $tmp = $to . '.' . bin2hex(random_bytes(3));
        if (!@copy($from, $tmp) || !@rename($tmp, $to)) {
            @unlink($tmp);
            throw new \RuntimeException('Sem permissão para gravar ' . basename($to));
        }
        if (function_exists('opcache_invalidate') && str_ends_with($to, '.php')) {
            @opcache_invalidate($to, true);
        }
    }

    private static function clear(string $dir): void
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        /** @var \SplFileInfo $f */
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
