<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Content\ChangesetExtensions;
use AgentPress\Content\Changesets;
use AgentPress\Content\Projector;
use AgentPress\Queue\Queue;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;

/** Pacotes de mudança: tudo ou nada, conflito explicado, desfazer e agendar. */
final class ChangesetTest extends IntegrationTestCase
{
    /** @param array<string, mixed> $more */
    private function page(string $cs, string $title, string $text = 'Texto.', array $more = []): string
    {
        return Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => $title, 'blocks' => [['id' => 'corpo', 'component' => 'core/text', 'props' => ['html' => "<p>$text</p>"]]]] + $more), 'entry_id');
    }

    private function open(string $title = 'Mudança'): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => $title]), 'changeset_id');
    }

    public function testNothingIsPublicBeforePublishing(): void
    {
        $cs = $this->open();
        $this->page($cs, 'Rascunho secreto');
        $b = new Browser(self::$site);
        self::assertSame(404, $b->get('/rascunho-secreto')->status());
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame(200, $b->get('/rascunho-secreto')->status());
        $b->get('/rascunho-secreto');
        self::$site->ok('changeset_revert', ['changeset_id' => $cs]);
        self::assertSame(404, $b->get('/rascunho-secreto')->status(), 'desfeito, com a página em cache antes');
    }

    public function testTwoAgentsOnTheSameEntryGetAnExplainedConflict(): void
    {
        $cs = $this->open('Criar horários');
        $id = $this->page($cs, 'Horários');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $rita = self::$site->agent('Agente da Rita');
        $ana = self::$site->agent('Agente da Ana');
        $a = Data::str(self::$site->ok('changeset_open', ['title' => 'Da Rita'], $rita), 'changeset_id');
        $b = Data::str(self::$site->ok('changeset_open', ['title' => 'Da Ana'], $ana), 'changeset_id');
        self::$site->ok('content_update', ['changeset_id' => $a, 'entry_id' => $id, 'title' => 'Horários de verão'], $rita);
        self::$site->ok('content_update', ['changeset_id' => $b, 'entry_id' => $id, 'title' => 'Horários de inverno'], $ana);
        self::$site->ok('changeset_publish', ['changeset_id' => $a], $rita);
        $e = self::$site->call('changeset_publish', ['changeset_id' => $b], $ana);
        self::assertTrue($e->error);
        self::assertSame('revision_conflict', Data::str($e->data, 'error.code'));
        self::assertStringContainsString('Agente da Rita', Data::str($e->data, 'error.message'), 'diz quem mudou');
        self::assertStringContainsString('content_get', Data::str($e->data, 'error.next'), 'diz o próximo passo');
        self::assertNotSame([], Data::list($e->data, 'error.details.conflicts'));
        self::assertSame('Horários de verão', Data::str(self::$site->ok('content_get', ['entry_id' => $id]), 'title'), 'a versão publicada não muda');
        self::assertSame('open', Data::str(self::$site->ok('changeset_get', ['changeset_id' => $b]), 'status'), 'o pacote continua aberto para ser refeito');
    }

    public function testStaleBaseRevisionIsRefused(): void
    {
        $cs = $this->open();
        $id = $this->page($cs, 'Base antiga');
        $old = Data::str(self::$site->ok('content_get', ['entry_id' => $id, 'changeset_id' => $cs]), 'revision');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $cs2 = $this->open();
        self::$site->ok('content_update', ['changeset_id' => $cs2, 'entry_id' => $id, 'title' => 'Mais nova']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs2]);
        $e = self::$site->call('content_update', ['changeset_id' => $this->open(), 'entry_id' => $id, 'base_revision' => $old, 'title' => 'Por cima']);
        self::assertSame('revision_conflict', Data::str($e->data, 'error.code'));
    }

    public function testCrashInTheMiddleLeavesNothingHalfPublished(): void
    {
        $cs = $this->open('Vai cair');
        $a = $this->page($cs, 'Metade um');
        $this->page($cs, 'Metade dois');
        $db = self::db();
        $before = $db->int('SELECT COUNT(*) FROM {entries} WHERE status = ?', ['published']);
        // A extensão roda no fim da transação, depois que os ponteiros e as projeções já mudaram.
        $c = self::$site->get(Changesets::class);
        $broken = $this->createStub(ChangesetExtensions::class);
        $broken->method('has')->willReturn(true);
        $broken->method('commit')->willThrowException(new \RuntimeException('queda simulada'));
        $r = new \ReflectionClass($c);
        $args = [];
        foreach ($r->getConstructor()?->getParameters() ?? [] as $p) {
            $args[] = $p->getName() === 'extensions' ? $broken : $r->getProperty($p->getName())->getValue($c);
        }
        try {
            $r->newInstanceArgs($args)->publish($c->find($cs), self::$site->actor());
            self::fail('Deveria ter caído.');
        } catch (\RuntimeException $e) {
            self::assertSame('queda simulada', $e->getMessage());
        }
        self::assertSame($before, $db->int('SELECT COUNT(*) FROM {entries} WHERE status = ?', ['published']));
        self::assertNull($db->value('SELECT published_revision_id FROM {objects} WHERE public_id = ?', [$a]));
        self::assertSame('open', $c->find($cs)->status);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertSame($before + 2, $db->int('SELECT COUNT(*) FROM {entries} WHERE status = ?', ['published']), 'a segunda tentativa publica');
    }

    public function testDiscardFreesTheReservedAddress(): void
    {
        $cs = $this->open();
        $this->page($cs, 'Promoção');
        $e = self::$site->call('content_create', ['changeset_id' => $this->open(), 'type' => 'page', 'title' => 'Promoção', 'path' => '/promocao']);
        self::assertSame('path_taken', Data::str($e->data, 'error.code'));
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
        $cs2 = $this->open();
        self::assertNotSame('', $this->page($cs2, 'Promoção', 'Outra', ['path' => '/promocao']));
        $e = self::$site->call('content_update', ['changeset_id' => $cs, 'entry_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'title' => 'x']);
        self::assertSame('changeset_closed', Data::str($e->data, 'error.code'));
    }

    public function testParallelPublishesOfTheSameChangesetHappenOnce(): void
    {
        $cs = $this->open('Ao mesmo tempo');
        $id = $this->page($cs, 'Uma vez só');
        self::$site->agent();
        $r = self::parallel(4, static function (int $i, $site) use ($cs): string {
            $o = $site->call('changeset_publish', ['changeset_id' => $cs]);

            return $o->error ? Data::str($o->data, 'error.code') : 'ok';
        });
        self::assertCount(1, array_keys($r, 'ok', true), implode(',', $r));
        self::assertSame(1, self::db()->int('SELECT COUNT(*) FROM {revisions} r JOIN {objects} o ON o.id = r.object_id WHERE o.public_id = ?', [$id]));
    }

    public function testRevertBringsBackTheTextAndRefusesWhenSomethingNewerExists(): void
    {
        $cs = $this->open();
        $id = $this->page($cs, 'Café', 'Servido até as 10h.');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $change = $this->open('Novo horário');
        self::$site->ok('content_patch_blocks', ['changeset_id' => $change, 'entry_id' => $id, 'ops' => [['op' => 'set', 'block' => 'corpo', 'path' => 'props.html', 'value' => '<p>Servido até as 11h.</p>']]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $change]);
        self::assertStringContainsString('11h', (new Browser(self::$site))->get('/cafe')->text());
        $r = self::$site->ok('changeset_revert', ['changeset_id' => $change, 'reason' => 'Horário errado.']);
        self::assertStringContainsString('10h', (new Browser(self::$site))->get('/cafe')->text());
        self::assertSame('reverted', Data::str(self::$site->ok('changeset_get', ['changeset_id' => $change]), 'status'));
        $d = self::$site->ok('changeset_get', ['changeset_id' => Data::str($r, 'reverted_by')]);
        self::assertSame($change, Data::str($d, 'reverts'));
        self::assertStringContainsString('10h', json_encode($d['items'] ?? [], JSON_UNESCAPED_UNICODE) ?: '', 'mostra o que voltou');
        self::assertSame('changeset_not_published', Data::str(self::$site->call('changeset_revert', ['changeset_id' => $change])->data, 'error.code'), 'não desfaz duas vezes');
        $newer = $this->open('Mais novo');
        self::$site->ok('content_update', ['changeset_id' => $newer, 'entry_id' => $id, 'title' => 'Café da manhã']);
        self::$site->ok('changeset_publish', ['changeset_id' => $newer]);
        self::assertSame('revision_conflict', Data::str(self::$site->call('changeset_revert', ['changeset_id' => $cs])->data, 'error.code'));
    }

    public function testScheduledPublicationUsesTheSiteTimeZone(): void
    {
        Clock::freeze('2026-06-10 12:00:00');
        $cs = $this->open('Promoção de inverno');
        $this->page($cs, 'Inverno');
        $r = self::$site->ok('changeset_publish', ['changeset_id' => $cs, 'publish_at' => '2026-06-10T18:30']);
        self::assertSame('America/Sao_Paulo', $r['time_zone']);
        self::assertStringStartsWith('2026-06-10T21:30', Data::str($r, 'publish_at'), '18h30 em São Paulo são 21h30 em UTC');
        $q = self::$site->get(Queue::class);
        Clock::freeze('2026-06-10 21:29:00');
        $q->work(5);
        self::assertSame(404, (new Browser(self::$site))->get('/inverno')->status());
        Clock::freeze('2026-06-10 21:30:30');
        $q->work(5);
        self::assertSame(200, (new Browser(self::$site))->get('/inverno')->status());
    }

    public function testScheduledConflictDoesNotPublishAndWarnsTheOwner(): void
    {
        Clock::freeze('2026-07-01 12:00:00');
        $cs = $this->open();
        $id = $this->page($cs, 'Tabela de preços');
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $later = $this->open('Preços de agosto');
        self::$site->ok('content_update', ['changeset_id' => $later, 'entry_id' => $id, 'title' => 'Preços de agosto']);
        self::$site->ok('changeset_publish', ['changeset_id' => $later, 'publish_at' => '2026-07-01T20:00']);
        $now = $this->open('Correção urgente');
        self::$site->ok('content_update', ['changeset_id' => $now, 'entry_id' => $id, 'title' => 'Preços corrigidos']);
        self::$site->ok('changeset_publish', ['changeset_id' => $now]);
        Clock::freeze('2026-07-01 23:01:00');
        self::$site->get(Queue::class)->work(5);
        self::assertSame('Preços corrigidos', Data::str(self::$site->ok('content_get', ['entry_id' => $id]), 'title'));
        self::assertSame('open', Data::str(self::$site->ok('changeset_get', ['changeset_id' => $later]), 'status'));
        $mail = self::db()->value("SELECT payload FROM {jobs} WHERE type = 'mail.send' ORDER BY id DESC LIMIT 1");
        self::assertStringContainsString('Preços de agosto', json_encode(json_decode(Data::toStr($mail), true), JSON_UNESCAPED_UNICODE) ?: '');
    }

    public function testRebuildingProjectionsGivesTheSameResult(): void
    {
        $dump = static function (): array {
            $out = [];
            foreach (['entries' => '*', 'entry_index' => 'object_id, field, value_string, value_number, value_datetime', 'entry_search' => '*', 'entry_terms' => '*'] as $t => $columns) {
                $out[$t] = self::db()->rows("SELECT $columns FROM {{$t}} ORDER BY " . ($t === 'entry_index' ? 'object_id, field, value_string, value_number' : ($t === 'entry_terms' ? 'object_id, term_id' : 'object_id')));
            }

            return $out;
        };
        $cs = $this->open('Tipo com índice');
        self::$site->ok('content_type_save', ['changeset_id' => $cs, 'handle' => 'sala', 'label' => 'Sala', 'fields' => [['name' => 'lugares', 'type' => 'number', 'filterable' => true], ['name' => 'usos', 'type' => 'select', 'options' => ['aula', 'show'], 'multiple' => true, 'filterable' => true]]]);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'sala', 'title' => 'Sala grande', 'fields' => ['lugares' => 40, 'usos' => ['aula', 'show']]]);
        self::$site->ok('term_save', ['taxonomy' => 'tag', 'name' => 'Inverno']);
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'post', 'title' => 'Com etiqueta', 'terms' => ['tag' => ['inverno']]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $cs = $this->open('Rascunho aberto');
        $this->page($cs, 'Fica como rascunho');
        $before = $dump();
        self::assertNotSame([], $before['entries']);
        self::assertNotSame([], $before['entry_index']);
        self::assertNotSame([], $before['entry_terms']);
        self::$site->get(Projector::class)->rebuild();
        self::assertEquals($before, $dump());
    }

    public function testASlowPublicationHasASingleInstant(): void
    {
        $cs = $this->open();
        $this->page($cs, 'Publicada devagar');
        // O banco demora mais de um segundo depois de o pacote anotar a hora.
        $base = self::$site->database;
        Site::pdo()->exec("CREATE TRIGGER `$base`.demora AFTER UPDATE ON `$base`.ap_changesets FOR EACH ROW DO SLEEP(1.1)");
        try {
            self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        } finally {
            Site::pdo()->exec("DROP TRIGGER `$base`.demora");
        }
        $at = self::db()->value('SELECT published_at FROM {changesets} WHERE public_id = ?', [$cs]);
        $page = self::db()->row("SELECT published_at, updated_at FROM {entries} WHERE title = 'Publicada devagar'");
        self::assertSame(['published_at' => $at, 'updated_at' => $at], $page);
    }
}
