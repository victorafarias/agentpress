<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\I18n\Translator;
use AgentPress\Support\Data;

/** Nome legível de quem fez cada coisa. */
final class Actors
{
    /** @var array<string, string> */
    private array $names = [];

    public function __construct(private readonly Db $db, private readonly Translator $t)
    {
    }

    public function name(string $type, ?int $id): string
    {
        return $this->names[$type . $id] ??= match ($type) {
            'agent' => Data::toStr($this->db->value('SELECT name FROM {agents} WHERE id = ?', [$id]), '?'),
            'user' => Data::toStr($this->db->value('SELECT name FROM {users} WHERE id = ?', [$id]), '?'),
            'plugin' => Data::toStr($this->db->value('SELECT name FROM {plugins} WHERE id = ?', [$id]), '?'),
            default => $this->t->t($type === 'anonymous' ? 'actor.anonymous' : 'actor.system'),
        };
    }
}
