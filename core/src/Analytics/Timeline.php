<?php

declare(strict_types=1);

namespace AgentPress\Analytics;

use AgentPress\Content\Actors;
use AgentPress\Database\Db;
use AgentPress\Support\Data;

/** Mudanças publicadas, por dia e trilha, para o Registro mostrar ao lado das visitas. */
final readonly class Timeline
{
    /** Trilhas do gráfico, de cima para baixo. */
    public const LANES = ['content', 'design', 'plugins'];

    private const DESIGN = ['theme', 'component', 'template'];

    public function __construct(private Db $db, private Days $days, private Actors $actors)
    {
    }

    /** @return list<array{day: string, lane: int, at: string, reverted: bool, items: list<array{id: string, title: string, reason: string, by: string}>}> uma marca por dia e trilha, em ordem */
    public function marks(string $from, string $to): array
    {
        $rows = $this->db->rows(
            "SELECT c.public_id, c.title, c.reason, c.status, c.actor_type, c.actor_id, c.published_at, GROUP_CONCAT(DISTINCT o.kind) AS kinds
             FROM {changesets} c LEFT JOIN {revisions} r ON r.changeset_id = c.id LEFT JOIN {objects} o ON o.id = r.object_id
             WHERE c.status IN ('published', 'reverted') AND c.published_at >= ? AND c.published_at < ? GROUP BY c.id, c.public_id, c.title, c.reason, c.status, c.actor_type, c.actor_id, c.published_at ORDER BY c.published_at, c.id",
            [$this->days->start($from), $this->days->start(Days::add($to, 1))],
        );
        $out = [];
        foreach ($rows as $r) {
            $day = $this->days->of(Data::str($r, 'published_at'));
            $lane = self::lane(array_filter(explode(',', Data::str($r, 'kinds'))));
            $key = "$day/$lane";
            $reverted = Data::str($r, 'status') === 'reverted';
            $out[$key] ??= ['day' => $day, 'lane' => $lane, 'at' => '', 'reverted' => true, 'items' => []];
            $out[$key]['at'] = Data::str($r, 'published_at');
            $out[$key]['reverted'] = $out[$key]['reverted'] && $reverted;
            $out[$key]['items'][] = ['id' => Data::str($r, 'public_id'), 'title' => Data::str($r, 'title'), 'reason' => Data::str($r, 'reason'), 'by' => $this->actors->name(Data::str($r, 'actor_type'), Data::intOrNull($r, 'actor_id'))];
        }

        return array_values($out);
    }

    /** @param array<string> $kinds */
    private static function lane(array $kinds): int
    {
        // Pacote sem objeto do banco só leva código de plugin.
        return $kinds === [] ? 2 : (array_diff($kinds, self::DESIGN) === [] ? 1 : 0);
    }
}
