<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Database\Db;
use AgentPress\Log\Redactor;
use AgentPress\Mcp\ToolError;
use AgentPress\Security\Crypto;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;

/** Configurações de cada plugin. Os campos vêm de plugin.json; os valores ficam no banco, e os segredos, cifrados. */
final readonly class PluginSettings
{
    public const TYPES = ['text', 'long_text', 'number', 'boolean', 'choice', 'url', 'email', 'secret'];

    public function __construct(private Db $db, private Crypto $crypto)
    {
    }

    /**
     * Valores prontos para o plugin, com os segredos abertos.
     *
     * @param array<string, mixed> $manifest
     *
     * @return array<string, mixed>
     */
    public function values(int $pluginId, array $manifest): array
    {
        $saved = Json::map($this->db->value('SELECT settings FROM {plugins} WHERE id = ?', [$pluginId]));
        $out = [];
        foreach (Data::maps($manifest, 'settings') as $f) {
            $name = Data::str($f, 'name');
            $v = $saved[$name] ?? $f['default'] ?? null;
            if (Data::str($f, 'type') === 'secret') {
                $c = is_array($v) ? base64_decode(Data::str(Data::toMap($v), 'c'), true) : false;
                $v = $c === false ? '' : (string) $this->crypto->decrypt($c, 'plugin');
                if ($v !== '') {
                    Redactor::register($v);
                }
            }
            $out[$name] = $v ?? match (Data::str($f, 'type')) {
                'number' => 0,
                'boolean' => false,
                default => '',
            };
        }

        return $out;
    }

    /**
     * O que pode aparecer no painel e para o agente: segredo vira só "preenchido ou não".
     *
     * @param array<string, mixed> $manifest
     *
     * @return list<array<string, mixed>>
     */
    public function describe(int $pluginId, array $manifest): array
    {
        $values = $this->values($pluginId, $manifest);
        $out = [];
        foreach (Data::maps($manifest, 'settings') as $f) {
            $name = Data::str($f, 'name');
            $out[] = array_intersect_key($f, array_flip(['name', 'label', 'type', 'options', 'help'])) + (Data::str($f, 'type') === 'secret' ? ['is_set' => $values[$name] !== ''] : ['value' => $values[$name]]);
        }

        return $out;
    }

    /**
     * @param array<string, mixed> $manifest
     * @param array<string, mixed> $in
     */
    public function save(int $pluginId, array $manifest, array $in): void
    {
        $fields = array_column(Data::maps($manifest, 'settings'), null, 'name');
        $problems = [];
        $new = [];
        foreach ($in as $name => $v) {
            $f = Data::toMap($fields[$name] ?? null);
            [$ok, $clean] = $f === [] ? [false, null] : self::check($f, $v);
            if ($ok) {
                $new[$name] = Data::str($f, 'type') === 'secret' && $clean !== '' ? ['c' => base64_encode($this->crypto->encrypt(Data::toStr($clean), 'plugin'))] : $clean;
            } else {
                $problems[] = ['field' => $name, 'problem' => $f === [] ? 'not declared in plugin.json' : 'expected ' . Data::str($f, 'type') . (isset($f['options']) ? ': ' . implode(', ', Data::strings($f, 'options')) : '')];
            }
        }
        if ($problems !== []) {
            throw new ToolError('plugin_bad_settings', ['fields' => implode(', ', array_column($problems, 'field'))], ['problems' => $problems]);
        }
        $this->db->tx(function () use ($pluginId, $new): void {
            $saved = Json::map($this->db->value('SELECT settings FROM {plugins} WHERE id = ? FOR UPDATE', [$pluginId]));
            $this->db->exec('UPDATE {plugins} SET settings = ?, updated_at = ? WHERE id = ?', [Json::encode((object) ($new + $saved)), Clock::sql(), $pluginId]);
        });
    }

    /**
     * @param array<string, mixed> $f
     *
     * @return array{bool, mixed}
     */
    private static function check(array $f, mixed $v): array
    {
        $s = is_scalar($v) && !is_bool($v) ? trim((string) $v) : '';

        return match (Data::str($f, 'type')) {
            'number' => [is_numeric($v), is_numeric($v) ? $v + 0 : 0],
            'boolean' => [is_bool($v), $v],
            'choice' => [in_array($s, Data::strings($f, 'options'), true), $s],
            'url' => [$s === '' || (strlen($s) <= 500 && preg_match('#^https://[a-z0-9.-]+(/\S*)?$#iD', $s) === 1), $s],
            'email' => [$s === '' || Text::email($s) !== null, $s],
            'long_text' => [is_string($v) && mb_strlen($v) <= 5000, $v],
            default => [is_scalar($v) && !is_bool($v) && mb_strlen($s) <= 500, $s],
        };
    }
}
