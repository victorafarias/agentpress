<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Tests\IntegrationTestCase;
use PHPUnit\Framework\Attributes\Group;

/** Meta do plano: 10 mil entradas, busca filtrada em até 500 ms. */
final class SearchTest extends IntegrationTestCase
{
    private const TOTAL = 10_000;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $s = self::$site;
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Catálogo']), 'changeset_id');
        $s->ok('content_type_save', ['changeset_id' => $cs, 'handle' => 'item', 'label' => 'Item', 'label_plural' => 'Itens', 'fields' => [
            ['name' => 'preco', 'type' => 'number', 'filterable' => true], ['name' => 'cor', 'type' => 'select', 'options' => ['azul', 'verde', 'preto'], 'filterable' => true], ['name' => 'dia', 'type' => 'date', 'filterable' => true],
        ]]);
        $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'item', 'title' => 'Modelo', 'fields' => ['preco' => 1, 'cor' => 'azul', 'dia' => '2026-01-01']]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        // As demais entram direto nas tabelas, em lotes: o que se mede é a busca, não a criação.
        $db = self::db();
        $row = $db->row("SELECT e.*, r.changeset_id FROM {entries} e JOIN {objects} o ON o.id = e.object_id JOIN {revisions} r ON r.id = o.published_revision_id WHERE e.type_handle = 'item'") ?? [];
        $next = $db->int('SELECT MAX(id) FROM {objects}') + 1;
        $words = ['serra', 'vale', 'mata', 'rio', 'pedra', 'campo', 'neblina', 'varanda', 'trilha', 'fogueira'];
        mt_srand(42);
        $now = Clock::sql();
        foreach (array_chunk(range(1, self::TOTAL - 1), 500) as $chunk) {
            $sql = ['objects' => [], 'entries' => [], 'entry_search' => [], 'entry_index' => []];
            $args = ['objects' => [], 'entries' => [], 'entry_search' => [], 'entry_index' => []];
            foreach ($chunk as $i) {
                $id = $next + $i;
                $title = ucfirst($words[mt_rand(0, 9)]) . ' ' . $words[mt_rand(0, 9)] . ' ' . $i;
                $sql['objects'][] = '(?, ?, ?, ?)';
                array_push($args['objects'], $id, Ids::ulid(), 'entry', $now);
                $sql['entries'][] = '(?, ?, ?, ?, ?, ?, ?, ?, ?)';
                array_push($args['entries'], $id, 'item', $row['locale'], $title, "/itens/item-$i", hash('sha256', $row['locale'] . "|/itens/item-$i", true), 'published', $now, $now);
                $sql['entry_search'][] = '(?, ?, ?)';
                array_push($args['entry_search'], $id, $title, implode(' ', array_map(static fn (): string => $words[mt_rand(0, 9)], range(1, 40))));
                foreach ([['preco', null, mt_rand(1, 5000), null], ['cor', ['azul', 'verde', 'preto'][mt_rand(0, 2)], null, null], ['dia', null, null, sprintf('2026-%02d-%02d 00:00:00', mt_rand(1, 12), mt_rand(1, 28))]] as $v) {
                    $sql['entry_index'][] = '(?, ?, ?, ?, ?)';
                    array_push($args['entry_index'], $id, ...$v);
                }
            }
            $cols = ['objects' => 'id, public_id, kind, created_at', 'entries' => 'object_id, type_handle, locale, title, path, path_hash, status, published_at, updated_at', 'entry_search' => 'object_id, title, body', 'entry_index' => 'object_id, field, value_string, value_number, value_datetime'];
            $db->tx(static function () use ($db, $sql, $args, $cols): void {
                foreach ($sql as $t => $rows) {
                    $db->exec("INSERT INTO {{$t}} ($cols[$t]) VALUES " . implode(',', $rows), $args[$t]);
                }
            });
        }
        foreach (['objects', 'entries', 'entry_search', 'entry_index'] as $t) {
            $db->rows("ANALYZE TABLE {{$t}}");
        }
    }

    #[Group('relogio')]
    public function testFilteredSearchesStayUnderTheTarget(): void
    {
        self::$site->agent();
        $cases = [
            'página cheia' => ['type' => 'item'],
            'última página' => ['type' => 'item', 'offset' => 9900],
            'um filtro' => ['type' => 'item', 'filters' => ['cor' => 'verde'], 'sort' => ['by' => 'preco', 'direction' => 'desc']],
            'três filtros' => ['type' => 'item', 'filters' => ['cor' => ['verde', 'azul'], 'preco' => ['min' => 100, 'max' => 900], 'dia' => ['min' => '2026-03-01', 'max' => '2026-09-30']], 'sort' => ['by' => 'dia']],
            'texto' => ['query' => 'neblina fogueira'],
            'texto e filtro' => ['type' => 'item', 'query' => 'varanda', 'filters' => ['preco' => ['max' => 2000]], 'sort' => ['by' => 'preco']],
            'nada encontrado' => ['type' => 'item', 'query' => 'xyzinexistente'],
        ];
        foreach ($cases as $name => $q) {
            $best = 9e9;
            for ($i = 0; $i < 3; ++$i) {
                $t = microtime(true);
                $r = self::$site->ok('content_search', $q);
                $best = min($best, (microtime(true) - $t) * 1000);
            }
            fwrite(STDERR, sprintf("  %-18s %6.1f ms, %d encontradas\n", $name, $best, Data::int($r, 'total')));
            self::assertLessThan(500, $best, $name);
        }
    }

    public function testFiltersReturnTheRightRows(): void
    {
        $r = self::$site->ok('content_search', ['type' => 'item', 'filters' => ['preco' => ['min' => 100, 'max' => 200], 'cor' => 'azul'], 'sort' => ['by' => 'preco'], 'limit' => 100]);
        $expected = self::db()->int("SELECT COUNT(*) FROM {entry_index} a JOIN {entry_index} b ON b.object_id = a.object_id AND b.field = 'cor' AND b.value_string = 'azul' WHERE a.field = 'preco' AND a.value_number BETWEEN 100 AND 200");
        self::assertSame($expected, $r['total']);
        self::assertGreaterThan(10, $expected);
        $ids = array_column(Data::maps($r, 'entries'), 'entry_id');
        $prices = array_map(static fn (mixed $id): float => (float) Data::toStr(self::db()->value("SELECT i.value_number FROM {entry_index} i JOIN {objects} o ON o.id = i.object_id WHERE i.field = 'preco' AND o.public_id = ?", [$id])), $ids);
        $sorted = $prices;
        sort($sorted);
        self::assertSame($sorted, $prices);
        // A listagem já traz os campos filtráveis, para o agente comparar sem abrir uma por uma.
        self::assertEquals($prices, array_map(static fn (array $e): float => Data::float($e, 'fields.preco'), Data::maps($r, 'entries')));
        $e = self::$site->call('content_search', ['type' => 'item', 'filters' => ['inexistente' => 1]]);
        self::assertSame('field_not_filterable', Data::str($e->data, 'error.code'));
        self::assertContains('preco', Data::strings($e->data, 'error.details.available'));
    }

    public function testPagesDoNotRepeatEntries(): void
    {
        $seen = [];
        for ($o = 0; $o < 300; $o += 100) {
            $r = self::$site->ok('content_search', ['type' => 'item', 'sort' => ['by' => 'title'], 'limit' => 100, 'offset' => $o]);
            foreach (Data::maps($r, 'entries') as $e) {
                self::assertArrayNotHasKey(Data::str($e, 'entry_id'), $seen);
                $seen[Data::str($e, 'entry_id')] = true;
            }
            self::assertSame($o + 100, $r['next_offset']);
        }
        self::assertCount(300, $seen);
    }
}
