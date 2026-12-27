<?php

declare(strict_types=1);

namespace AgentPress\Tracking;

use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Settings\SettingsEditor;
use AgentPress\Support\Data;

/**
 * Muda um serviço da lista de integrations.tracking sem tocar nos outros. A lista é lida e gravada com a linha dela travada:
 * o painel e um agente, ou dois agentes, podem mudar serviços diferentes ao mesmo tempo sem um apagar o que o outro fez.
 */
final readonly class ServiceList
{
    public function __construct(private Db $db, private Settings $settings, private SettingsEditor $editor, private Tracking $tracking)
    {
    }

    /**
     * Liga um serviço novo ou muda o que tem o mesmo id. O que não veio fica como estava; o que veio troca o campo inteiro.
     *
     * @param array<string, mixed> $given
     *
     * @return array<string, mixed> as configurações gravadas, como em SettingsEditor::save
     */
    public function change(array $given): array
    {
        return $this->write(static function (array $items) use ($given): array {
            $at = self::at($items, Data::str($given, 'id'));
            $old = $items[$at] ?? [];
            if (($given['provider'] ?? $old['provider'] ?? '') !== ($old['provider'] ?? '')) {
                // O número da conta e a categoria são do serviço que saiu.
                unset($old['config'], $old['category']);
            } elseif (($old['provider'] ?? '') === Providers::MANAGER) {
                unset($old['category']);
            }
            $items[$at ?? count($items)] = $given + $old;

            return $items;
        });
    }

    /**
     * Grava o serviço inteiro, como a tela o mostra. Com $before, no lugar do que tinha aquele id.
     *
     * @param array<string, mixed> $item
     *
     * @return array<string, mixed>
     */
    public function put(array $item, string $before = ''): array
    {
        return $this->write(static function (array $items) use ($item, $before): array {
            $items[$before === '' ? count($items) : self::at($items, $before) ?? throw self::missing($before, $items)] = $item;

            return $items;
        });
    }

    /** @return array<string, mixed> */
    public function remove(string $id): array
    {
        return $this->write(static function (array $items) use ($id): array {
            unset($items[self::at($items, $id) ?? throw self::missing($id, $items)]);

            return $items;
        });
    }

    /**
     * @param \Closure(list<array<string, mixed>>): array<int, array<string, mixed>> $change
     *
     * @return array<string, mixed>
     */
    private function write(\Closure $change): array
    {
        return $this->db->tx(function () use ($change): array {
            $this->settings->hold(Tracking::SETTING);

            return $this->editor->save([Tracking::SETTING => array_values($change($this->tracking->items()))]);
        });
    }

    /** @param list<array<string, mixed>> $items */
    private static function at(array $items, string $id): ?int
    {
        $at = array_search($id, array_column($items, 'id'), true);

        return $at === false ? null : (int) $at;
    }

    /** @param list<array<string, mixed>> $items */
    private static function missing(string $id, array $items): ToolError
    {
        return new ToolError('tracking_not_found', ['id' => $id], ['available' => array_column($items, 'id')]);
    }
}
