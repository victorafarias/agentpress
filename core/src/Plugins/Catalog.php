<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Content\ObjectStore;
use AgentPress\Database\Db;
use AgentPress\Kernel\Emergency;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;

/**
 * Quais versões valem nesta requisição, sem executar nada delas: as que estão no ar, mais as do pacote
 * em prévia ou em ensaio.
 */
final class Catalog
{
    /** @var array<string, array<string, ActivePlugin>> */
    private array $cache = [];

    public function __construct(private readonly Db $db, private readonly Versions $versions, private readonly ObjectStore $store, private readonly Emergency $emergency, private readonly Trials $trials)
    {
    }

    /** @return array<string, ActivePlugin> por slug, em ordem */
    public function plugins(): array
    {
        $trial = $this->trials->current;
        $overlay = $this->store->overlayId();
        $key = $trial === null ? 'o' . $overlay : 'e' . spl_object_id($trial);
        if (isset($this->cache[$key])) {
            return $this->cache[$key];
        }
        $out = [];
        if (!$this->emergency->safeMode()) {
            $now = Clock::sql();
            foreach ($this->db->rows("SELECT v.*, p.slug, p.name, p.status, p.probation_until, p.strict FROM {plugins} p JOIN {plugin_versions} v ON v.id = p.active_version_id WHERE p.status IN ('probation', 'active') ORDER BY p.slug") as $r) {
                $probation = Data::str($r, 'status') === 'probation' && Data::str($r, 'probation_until') > $now;
                $out[Data::str($r, 'slug')] = $this->versions->active($r, $probation, $probation && Data::bool($r, 'strict'));
            }
            $wanted = $trial->versions ?? ($overlay === null ? [] : $this->staged($overlay));
            foreach ($wanted as $slug => $id) {
                $row = $id === 0 ? null : $this->versions->byId($id);
                if ($row === null) {
                    unset($out[$slug]);
                } else {
                    $out[$slug] = $this->versions->active($row, trial: true);
                }
            }
            ksort($out);
        }

        return $this->cache[$key] = $out;
    }

    /**
     * O que um pacote aberto faria com os plugins.
     *
     * @return array<string, int> slug => versão, 0 para desligar
     */
    public function staged(int $changesetId): array
    {
        $out = [];
        foreach ($this->db->rows("SELECT p.slug, c.operation, c.version_id, v.check_status FROM {plugin_changes} c JOIN {plugins} p ON p.id = c.plugin_id JOIN {changesets} s ON s.id = c.changeset_id LEFT JOIN {plugin_versions} v ON v.id = c.version_id WHERE c.changeset_id = ? AND s.status = 'open'", [$changesetId]) as $r) {
            // Versão reprovada na checagem não entra nem na prévia: fica a que está no ar.
            if ($r['operation'] === 'deactivate' || $r['check_status'] === 'passed') {
                $out[Data::str($r, 'slug')] = $r['operation'] === 'activate' ? Data::int($r, 'version_id') : 0;
            }
        }

        return $out;
    }

    /** @return array<string, string> identificador do componente => pasta */
    public function components(): array
    {
        $out = [];
        foreach ($this->plugins() as $p) {
            foreach ($p->componentNames() as $n) {
                $out[$p->slug . '/' . $n] = $p->dir . '/components/' . $n;
            }
        }

        return $out;
    }

    public function forget(): void
    {
        $this->cache = [];
    }
}
