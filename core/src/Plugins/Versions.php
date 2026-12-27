<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Database\Db;
use AgentPress\Kernel\Paths;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\System\DailyTask;

/**
 * Versões de plugins, no banco e em agentpress-dados/plugins/<slug>/<versão>/.
 * Uma versão gravada nunca muda: editar cria outra.
 */
final readonly class Versions implements DailyTask
{
    /** Versões que nunca entraram no ar somem depois disto. */
    private const UNUSED_DAYS = 30;

    public function __construct(private Db $db, private Paths $paths)
    {
    }

    /** @return array<string, mixed>|null */
    public function plugin(string $slug): ?array
    {
        return $this->db->row('SELECT * FROM {plugins} WHERE slug = ?', [$slug]);
    }

    /** @return array<string, mixed>|null */
    public function byId(?int $id): ?array
    {
        return $id === null ? null : $this->db->row('SELECT v.*, p.slug, p.name FROM {plugin_versions} v JOIN {plugins} p ON p.id = v.plugin_id WHERE v.id = ?', [$id]);
    }

    /**
     * @param string $which identificador da versão, número dela, "latest" ou "active"
     *
     * @return array<string, mixed>|null
     */
    public function find(string $slug, string $which): ?array
    {
        $p = $this->plugin($slug);
        if ($p === null) {
            return null;
        }
        $id = match ($which) {
            'active' => Data::intOrNull($p, 'active_version_id'),
            '', 'latest' => $this->db->int('SELECT MAX(id) FROM {plugin_versions} WHERE plugin_id = ?', [$p['id']]),
            default => $this->db->int('SELECT id FROM {plugin_versions} WHERE plugin_id = ? AND (public_id = ? OR version = ?)', [$p['id'], $which, $which]),
        };

        return $this->byId($id);
    }

    /** @return list<array<string, mixed>> mais novas primeiro */
    public function all(int $pluginId, int $limit = 30): array
    {
        return $this->db->rows("SELECT id, public_id, version, check_status, changeset_id, created_at FROM {plugin_versions} WHERE plugin_id = ? ORDER BY id DESC LIMIT $limit", [$pluginId]);
    }

    /** @return list<array<string, mixed>> todos os plugins, com a versão mais nova e os incidentes recentes */
    public function overview(): array
    {
        return $this->db->rows(
            'SELECT p.*, (SELECT v.version FROM {plugin_versions} v WHERE v.id = p.active_version_id) AS live, (SELECT v.version FROM {plugin_versions} v WHERE v.plugin_id = p.id ORDER BY v.id DESC LIMIT 1) AS latest,
             (SELECT COALESCE(SUM(i.times), 0) FROM {plugin_incidents} i WHERE i.plugin_id = p.id AND i.occurred_at > ?) AS incidents FROM {plugins} p ORDER BY p.name, p.id',
            [Clock::sql('-7 days')],
        );
    }

    /**
     * Plugins no ar que têm ferramentas para agentes. Cada um pede uma permissão própria.
     *
     * @return array<string, string> permissão => nome do plugin
     */
    public function toolScopes(): array
    {
        $out = [];
        foreach ($this->db->rows("SELECT p.slug, p.name, v.manifest FROM {plugins} p JOIN {plugin_versions} v ON v.id = p.active_version_id WHERE p.status IN ('active', 'probation') ORDER BY p.name, p.id") as $r) {
            if (Data::strings(Json::map($r['manifest']), 'tools') !== []) {
                $out['plugin:' . Data::str($r, 'slug')] = Data::str($r, 'name');
            }
        }

        return $out;
    }

    /**
     * Os cookies que os plugins no ar declaram gravar.
     *
     * @return list<array{name: string, company: string, category: string, purpose: string, days: int}>
     */
    public function cookies(): array
    {
        $out = [];
        foreach ($this->db->rows("SELECT p.name, v.manifest FROM {plugins} p JOIN {plugin_versions} v ON v.id = p.active_version_id WHERE p.status IN ('active', 'probation') ORDER BY p.name, p.id") as $r) {
            foreach (Data::maps(Json::map($r['manifest']), 'cookies') as $c) {
                $out[] = ['name' => Data::str($c, 'name'), 'company' => Data::str($r, 'name'), 'category' => Data::str($c, 'category'), 'purpose' => Data::str($c, 'purpose'), 'days' => Data::int($c, 'days')];
            }
        }

        return $out;
    }

    public function dir(string $slug, string $version): string
    {
        return $this->paths->plugins() . '/' . $slug . '/' . $version;
    }

    /**
     * @param array<string, string> $files caminho => conteúdo
     * @param array<string, mixed> $manifest
     * @param array{errors: list<array<string, mixed>>, warnings: list<array<string, mixed>>} $report
     *
     * @return array<string, mixed>
     */
    public function create(string $slug, array $files, array $manifest, array $report, ?int $changesetId): array
    {
        ksort($files);
        $hashes = array_map(static fn (string $c): string => hash('sha256', $c), $files);

        return $this->db->tx(function () use ($slug, $files, $hashes, $manifest, $report, $changesetId): array {
            $now = Clock::sql();
            $name = mb_substr(trim(Data::str($manifest, 'name', $slug)), 0, 120);
            $p = $this->db->row('SELECT * FROM {plugins} WHERE slug = ? FOR UPDATE', [$slug]);
            $id = $p !== null ? Data::int($p, 'id') : $this->db->insert('plugins', ['public_id' => Ids::ulid(), 'slug' => $slug, 'name' => $name, 'status' => 'inactive', 'created_at' => $now, 'updated_at' => $now]);
            if ($p !== null) {
                $this->db->update('plugins', ['name' => $name, 'updated_at' => $now], ['id' => $id]);
            }
            $version = $this->label($id, preg_match('/^\d{1,4}\.\d{1,4}\.\d{1,4}$/D', Data::str($manifest, 'version')) === 1 ? Data::str($manifest, 'version') : '0.0.0');
            $this->write($this->dir($slug, $version), $files);
            $vid = $this->db->insert('plugin_versions', [
                'public_id' => Ids::ulid(), 'plugin_id' => $id, 'version' => $version, 'changeset_id' => $changesetId, 'manifest' => Json::encode((object) $manifest), 'files' => Json::encode((object) $hashes),
                'tree_hash' => self::tree($hashes), 'check_status' => $report['errors'] === [] ? 'passed' : 'failed', 'check_report' => Json::encode($report), 'created_at' => $now,
            ]);

            return $this->byId($vid) ?? throw new \LogicException('Versão não gravada.');
        });
    }

    /** O número declarado em plugin.json; se já foi usado, ganha um sufixo: 1.0.0+2. */
    private function label(int $pluginId, string $declared): string
    {
        $used = $this->db->column('SELECT version FROM {plugin_versions} WHERE plugin_id = ? AND (version = ? OR version LIKE ?)', [$pluginId, $declared, $declared . '+%']);
        $n = 1;
        foreach ($used as $v) {
            $parts = explode('+', Data::toStr($v));
            $n = max($n, (int) ($parts[1] ?? 1) + 1);
        }

        return $used === [] ? $declared : $declared . '+' . $n;
    }

    /** @param array<string, string> $files */
    private function write(string $dir, array $files): void
    {
        $tmp = dirname($dir) . '/.novo-' . bin2hex(random_bytes(6));
        foreach ($files as $path => $content) {
            $f = $tmp . '/' . $path;
            if ((!is_dir(dirname($f)) && !@mkdir(dirname($f), 0o750, true)) || @file_put_contents($f, $content) !== strlen($content)) {
                self::remove($tmp);
                throw new \RuntimeException('Não foi possível gravar em ' . $this->paths->plugins());
            }
            @chmod($f, 0o440);
        }
        if (is_dir($dir)) {
            // Sobra de uma gravação cuja transação não terminou: a versão não existe no banco.
            self::remove($dir);
        }
        if (!@rename($tmp, $dir)) {
            self::remove($tmp);
            throw new \RuntimeException('Não foi possível gravar em ' . $dir);
        }
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array<string, string> caminho => conteúdo
     */
    public function contents(array $row): array
    {
        $dir = $this->dir(Data::str($row, 'slug'), Data::str($row, 'version'));
        $out = [];
        foreach (array_keys(Json::map($row['files'])) as $f) {
            $out[$f] = (string) @file_get_contents($dir . '/' . $f);
        }

        return $out;
    }

    /**
     * Confere os arquivos de que o carregamento depende. Os de assets/ são conferidos na entrega.
     *
     * @param array<string, string> $files
     *
     * @return string|null primeiro arquivo alterado
     */
    public function altered(string $dir, array $files, string $treeHash, bool $assets = false): ?string
    {
        if (!hash_equals($treeHash, self::tree($files))) {
            return 'plugin.json';
        }
        foreach ($files as $f => $hash) {
            if (($assets || !str_starts_with($f, ActivePlugin::ASSETS)) && !self::same($dir . '/' . $f, $hash)) {
                return $f;
            }
        }

        return null;
    }

    public static function same(string $file, string $hash): bool
    {
        // clearstatcache: o PHP guarda a situação do arquivo por processo, e a troca pode ter vindo de fora.
        clearstatcache(true, $file);
        $h = is_file($file) ? @hash_file('sha256', $file) : false;

        return is_string($h) && hash_equals($hash, $h);
    }

    /** @param array<string, string> $files */
    private static function tree(array $files): string
    {
        // O banco devolve as chaves do JSON em outra ordem.
        ksort($files, SORT_STRING);

        return hash('sha256', Json::encode((object) $files), true);
    }

    /** @param array<string, mixed> $row linha de plugin_versions com slug e name */
    public function active(array $row, bool $probation = false, bool $strict = false, bool $trial = false): ActivePlugin
    {
        $files = [];
        foreach (Json::map($row['files']) as $f => $h) {
            $files[$f] = Data::toStr($h);
        }
        $slug = Data::str($row, 'slug');
        $version = Data::str($row, 'version');

        return new ActivePlugin(Data::int($row, 'plugin_id'), $slug, Data::str($row, 'name'), Data::int($row, 'id'), $version, Json::map($row['manifest']), $files, Data::str($row, 'tree_hash'), $this->dir($slug, $version), $probation, $strict, $trial);
    }

    /** @param array<string, mixed> $rehearsal */
    public function rehearsed(int $versionId, array $rehearsal): void
    {
        $this->db->exec('UPDATE {plugin_versions} SET rehearsal = ? WHERE id = ?', [Json::encode((object) $rehearsal, JSON_INVALID_UTF8_SUBSTITUTE), $versionId]);
    }

    public function daily(): void
    {
        $old = $this->db->rows(
            "SELECT v.id, v.version, p.slug FROM {plugin_versions} v JOIN {plugins} p ON p.id = v.plugin_id
             WHERE v.created_at < ? AND v.id <> COALESCE(p.active_version_id, 0) AND v.id <> COALESCE(p.previous_version_id, 0)
             AND v.id <> (SELECT m.id FROM (SELECT plugin_id, MAX(id) AS id FROM {plugin_versions} GROUP BY plugin_id) m WHERE m.plugin_id = v.plugin_id)
             AND NOT EXISTS (SELECT 1 FROM {plugin_changes} c JOIN {changesets} s ON s.id = c.changeset_id WHERE (c.version_id = v.id OR c.before_version_id = v.id) AND s.status IN ('open', 'published'))",
            [Clock::sql('-' . self::UNUSED_DAYS . ' days')],
        );
        foreach ($old as $r) {
            $this->db->exec('DELETE FROM {plugin_versions} WHERE id = ?', [$r['id']]);
            self::remove($this->dir(Data::str($r, 'slug'), Data::str($r, 'version')));
        }
        foreach (glob($this->paths->plugins() . '/*/.novo-*') ?: [] as $tmp) {
            if ((int) @filemtime($tmp) < time() - 3600) {
                self::remove($tmp);
            }
        }
    }

    private static function remove(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
        /** @var \SplFileInfo $f */
        foreach ($it as $f) {
            $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($dir);
    }
}
