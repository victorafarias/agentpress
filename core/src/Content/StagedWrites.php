<?php

declare(strict_types=1);

namespace AgentPress\Content;

use AgentPress\Database\Db;
use AgentPress\Support\Clock;
use AgentPress\Support\Json;

/**
 * O que um pacote muda sem ser um objeto com versões: configurações, redirecionamentos, termos e dados de mídia. Eles moram em tabelas próprias,
 * com um valor só. Aqui fica o que espera a publicação. Quem lê cada um deles pergunta antes a visible(), que só responde com um pacote em prévia.
 */
final class StagedWrites
{
    public const SETTING = 'setting';
    public const REDIRECT = 'redirect';
    public const TERM = 'term';
    public const MEDIA = 'media';

    /** Pacote a que o cache pertence. */
    private ?int $loaded = null;

    /** @var array<string, array<string, array<string, mixed>|null>> por tipo: nome => valor */
    private array $cache = [];

    public function __construct(private readonly Db $db, private readonly ObjectStore $store)
    {
    }

    /**
     * Prepara um valor. O de antes é o do site na primeira vez: preparar de novo no mesmo pacote só troca o de depois.
     *
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     */
    public function put(Changeset $c, string $kind, string $handle, ?array $before, ?array $after): void
    {
        $hash = self::hash($handle);
        $have = $this->of($c, $kind, $handle);
        $before = $have === null ? $before : $have->before;
        if (self::same($before, $after)) {
            // Voltou ao que está no ar: não há o que publicar.
            $this->db->exec('DELETE FROM {staged_writes} WHERE changeset_id = ? AND kind = ? AND handle_hash = ?', [$c->id, $kind, $hash]);
        } elseif ($have !== null) {
            $this->db->update('staged_writes', ['after_value' => self::json($after)], ['changeset_id' => $c->id, 'kind' => $kind, 'handle_hash' => $hash]);
        } else {
            $this->db->insert('staged_writes', ['changeset_id' => $c->id, 'kind' => $kind, 'handle' => $handle, 'handle_hash' => $hash, 'before_value' => self::json($before), 'after_value' => self::json($after)]);
        }
        $this->db->update('changesets', ['updated_at' => Clock::sql()], ['id' => $c->id]);
        $this->loaded = null;
    }

    public function of(Changeset $c, string $kind, string $handle): ?StagedWrite
    {
        $r = $this->db->row('SELECT * FROM {staged_writes} WHERE changeset_id = ? AND kind = ? AND handle_hash = ?', [$c->id, $kind, self::hash($handle)]);

        return $r === null ? null : StagedWrite::from($r);
    }

    /** @return list<StagedWrite> */
    public function in(Changeset $c): array
    {
        return array_map(StagedWrite::from(...), $this->db->rows('SELECT * FROM {staged_writes} WHERE changeset_id = ? ORDER BY id', [$c->id]));
    }

    /**
     * O que o pacote em prévia muda neste tipo. Vazio fora da prévia.
     *
     * @return array<string, array<string, mixed>|null> nome => valor novo, ou nulo se deixa de existir
     */
    public function visible(string $kind): array
    {
        $overlay = $this->store->overlayId();
        if ($overlay === null) {
            return [];
        }
        if ($this->loaded !== $overlay) {
            $this->cache = [];
            foreach ($this->db->rows('SELECT * FROM {staged_writes} WHERE changeset_id = ?', [$overlay]) as $r) {
                $w = StagedWrite::from($r);
                $this->cache[$w->kind][$w->handle] = $w->after;
            }
            $this->loaded = $overlay;
        }

        return $this->cache[$kind] ?? [];
    }

    /**
     * @param array<string, mixed>|null $a
     * @param array<string, mixed>|null $b
     */
    public static function same(?array $a, ?array $b): bool
    {
        return Json::canonical($a) === Json::canonical($b);
    }

    /** @param array<string, mixed>|null $v */
    private static function json(?array $v): ?string
    {
        return $v === null ? null : Json::encode((object) $v);
    }

    private static function hash(string $handle): string
    {
        return hash('sha256', $handle, true);
    }
}
