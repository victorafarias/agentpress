<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Database\Db;
use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\CasaAroeira;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;
use PHPUnit\Framework\Attributes\Depends;

/** Conteúdo, Histórico e Aparência: o painel mostra o que o agente fez e deixa desfazer a última mudança. */
final class PanelScreensTest extends IntegrationTestCase
{
    private static CasaAroeira $casa;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $b = (new Browser(self::$site))->login();
        foreach (['/painel/conteudo', '/painel/historico'] as $p) {
            self::assertSame(200, $b->get($p)->status());
            self::assertStringContainsString('class="vazio', $b->body(), $p);
        }
        self::$casa = CasaAroeira::build(self::$site);
    }

    public function testContentListFiltersAndShowsVersions(): void
    {
        $b = (new Browser(self::$site))->login();
        self::assertStringContainsString('Quarto Ipê', $b->get('/painel/conteudo')->text());
        self::assertStringContainsString('10 itens', $b->text());
        self::assertStringNotContainsString('Festa do pinhão', $b->get('/painel/conteudo?tipo=quarto')->text());
        self::assertStringContainsString('Festa do pinhão', $b->get('/painel/conteudo?q=pinh%C3%A3o')->text());
        self::assertStringContainsString('Nada com esse filtro', $b->get('/painel/conteudo?situacao=scheduled')->text());
        self::assertStringContainsString('Quarto Ipê', $b->get('/painel/conteudo?tipo[]=x&situacao=nada&pagina=-4')->text());
        $id = self::$casa->entries['/contato'];
        self::assertStringContainsString('Criar o site da Casa Aroeira', $b->get('/painel/conteudo/' . $id)->text());
        self::assertSame(404, $b->get('/painel/conteudo/01ARZ3NDEKTSV4RRFFQ69G5FAV')->status());
    }

    /** "php" sozinho, na linha de comando de uma hospedagem, costuma ser uma versão que o sistema não aceita. */
    public function testSchedulerCommandUsesThePhpThatServesTheSite(): void
    {
        $b = (new Browser(self::$site))->login()->get('/painel/sistema');
        self::assertSame(1, preg_match('#\*/5 \* \* \* \* (\S+) (\S+/core/cron\.php) #', $b->text(), $m));
        self::assertSame(PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION, trim((string) shell_exec(escapeshellarg($m[1]) . ' -r ' . escapeshellarg('echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;'))));
        self::assertFileExists($m[2]);
    }

    public function testEachChangeShowsWhoWhenWhyAndWhat(): string
    {
        $s = self::$site;
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Trocar o e-mail', 'reason' => 'A pousada mudou de provedor.'], $s->agent('Marina')), 'changeset_id');
        $s->ok('content_update', ['changeset_id' => $cs, 'entry_id' => self::$casa->entries['/contato'], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>novo@casa.example</p>']]]], $s->agent('Marina'));
        $s->ok('changeset_publish', ['changeset_id' => $cs], $s->agent('Marina'));
        $b = (new Browser($s))->login();
        self::assertStringContainsString('Trocar o e-mail', $b->get('/painel/historico')->text());
        $text = $b->get('/painel/historico/' . $cs)->text();
        self::assertStringContainsString('Marina', $text);
        self::assertStringContainsString('A pousada mudou de provedor.', $text);
        self::assertMatchesRegularExpression('/Publicada em \d+ [a-z]{3}, \d\d:\d\d/', $text);
        self::assertMatchesRegularExpression('#<del>[^<]*reservas@casa\.example.*?</del>#s', $b->body());
        self::assertMatchesRegularExpression('#<ins>[^<]*novo@casa\.example#', $b->body());
        self::assertDoesNotMatchRegularExpression('/ on[a-z]+=|style="|<script(?![^>]+src=)/', $b->body());

        return $cs;
    }

    #[Depends('testEachChangeShowsWhoWhenWhyAndWhat')]
    public function testOnlyTheLastChangeCanBeUndone(string $cs): void
    {
        $db = self::$site->get(Db::class);
        $b = (new Browser(self::$site))->login();
        // A mudança anterior não oferece o botão, e o envio direto é recusado.
        self::assertStringNotContainsString('/desfazer', $b->get('/painel/historico/' . self::$casa->changeset)->body());
        self::assertSame(409, $b->post('/painel/historico/' . self::$casa->changeset . '/desfazer')->status());
        self::assertStringContainsString('Outra mudança foi publicada depois desta', $b->text());

        // Visualizador vê o histórico, mas não desfaz.
        $users = self::$site->get(Users::class);
        $users->create('vera@example.com', 'Vera', Site::PASSWORD, 'viewer', 'pt-BR');
        $v = (new Browser(self::$site))->login('vera@example.com');
        self::assertSame(200, $v->get('/painel/historico/' . $cs)->status());
        self::assertStringNotContainsString('/desfazer', $v->body());
        self::assertSame(403, $v->post('/painel/historico/' . $cs . '/desfazer')->status());
        self::assertSame('published', $db->value('SELECT status FROM {changesets} WHERE public_id = ?', [$cs]));

        self::assertStringContainsString('/desfazer', $b->get('/painel/historico/' . $cs)->body());
        self::assertStringContainsString('Mudança desfeita', $b->post('/painel/historico/' . $cs . '/desfazer')->text());
        self::assertSame('reverted', $db->value('SELECT status FROM {changesets} WHERE public_id = ?', [$cs]));
        self::assertStringContainsString('reservas@casa.example', $b->get('/contato')->text());
        self::assertSame(1, $db->int("SELECT COUNT(*) FROM {audit_log} WHERE action = 'changeset.reverted' AND actor_type = 'user'"));
    }

    public function testEveryComponentHasPreviewAndUsage(): void
    {
        $b = (new Browser(self::$site))->login();
        $body = $b->get('/painel/aparencia')->body();
        self::assertStringContainsString("frame-src 'self'", $b->header('Content-Security-Policy'));
        self::assertSame('DENY', $b->header('X-Frame-Options'));
        $components = self::$site->ok('component_list')['components'];
        self::assertIsArray($components);
        self::assertSame(count($components), preg_match_all('/<iframe class="previa" src="([^"]+)"/', $body, $m));
        self::assertMatchesRegularExpression('#core/map.*?Usado em.*?Como chegar#s', $body);
        $anon = new Browser(self::$site);
        foreach ($m[1] as $src) {
            $src = html_entity_decode($src);
            self::assertSame(200, $anon->get($src, ['Sec-Fetch-Dest' => 'iframe'])->status(), $src);
            self::assertStringNotContainsString('bloco-erro', $anon->body(), $src);
            self::assertStringContainsString("frame-ancestors 'self'", $anon->header('Content-Security-Policy'));
        }
        // Sem assinatura válida o endereço não existe.
        self::assertSame(404, $anon->get('/_ap/componente?c=core/text&a=' . str_repeat('0', 64))->status());
    }

    #[Depends('testOnlyTheLastChangeCanBeUndone')]
    public function testUndoFromThePanelRestoresEveryObjectOfThePackage(): void
    {
        $s = self::$site;
        $a = $s->agent('Marina');
        $id = self::$casa->entries;
        $before = [$this->publicText('/contato'), $this->publicText('/duvidas'), $this->publicText('/')];
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Mudança grande', 'reason' => 'Vários objetos.'], $a), 'changeset_id');
        $s->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $id['/contato'], 'title' => 'Fale com a gente'], $a);
        $s->ok('content_trash', ['changeset_id' => $cs, 'entry_id' => $id['/duvidas']], $a);
        $s->ok('menu_save', ['changeset_id' => $cs, 'handle' => 'principal', 'label' => 'Principal', 'items' => [['label' => 'Só este', 'href' => '/quartos']]], $a);
        $new = Data::str($s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Página nova', 'path' => '/nova', 'blocks' => []], $a), 'entry_id');
        $s->ok('changeset_publish', ['changeset_id' => $cs], $a);
        self::assertStringContainsString('Fale com a gente', $this->publicText('/contato'));
        self::assertStringContainsString('Só este', $this->publicText('/'));

        $b = (new Browser($s))->login()->get('/painel/historico/' . $cs)->post('/painel/historico/' . $cs . '/desfazer');
        self::assertStringContainsString('Mudança desfeita', $b->text());
        self::assertSame($before, [$this->publicText('/contato'), $this->publicText('/duvidas'), $this->publicText('/')]);
        self::assertSame(404, (new Browser($s))->get('/nova')->status());
        self::assertNotSame('', $new);
    }

    private function publicText(string $path): string
    {
        return (new Browser(self::$site))->get($path)->text();
    }
}
