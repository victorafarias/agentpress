<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Media\MediaLibrary;
use AgentPress\Queue\Queue;
use AgentPress\Site\PageCache;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;

/**
 * Tenta ler o conteúdo restrito por todos os caminhos: página, listas, busca, RSS, mapa do site, cache,
 * prévia, arquivo direto, outro grupo, prazo vencido e ferramentas de agente.
 */
final class RestrictedContentTest extends IntegrationTestCase
{
    /** Frase que só existe no conteúdo restrito. */
    private const SECRET = 'girassol violeta 731';

    /** @var array<string, string> */
    private static array $id = [];

    private static int $n = 0;

    /** @var array<string, Browser> */
    private static array $in = [];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $s = self::$site;
        $people = $s->agent('Recepção', ['content:read', 'inbox:read', 'people:manage']);
        foreach (['hospedes' => 'Hóspedes', 'fornecedores' => 'Fornecedores'] as $slug => $name) {
            $s->ok('member_group_save', ['group' => $slug, 'name' => $name], $people);
        }
        $lib = $s->get(MediaLibrary::class);
        $im = imagecreatetruecolor(1800, 1200);
        self::assertNotFalse($im);
        imagefilledellipse($im, 900, 600, 700, 700, (int) imagecolorallocate($im, 200, 120, 40));
        ob_start();
        imagejpeg($im, null, 85);
        $m = $lib->add((string) ob_get_clean(), 'mapa-secreto.jpg', 'Mapa', '', ['hospedes'], $s->actor());
        self::$id['arquivo'] = $m->publicId;
        $s->get(Queue::class)->work(30);

        $cs = Data::str($s->ok('changeset_open', ['title' => 'Área de hóspedes', 'reason' => 'Teste.']), 'changeset_id');
        $page = static fn (string $key, array $a): string => self::$id[$key] = Data::str($s->ok('content_create', ['changeset_id' => $cs] + $a), 'entry_id');
        $secret = ['blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>A senha do portão é ' . self::SECRET . '.</p>']], ['component' => 'core/image', 'props' => ['image' => $m->publicId]]], 'seo' => ['description' => 'Resumo ' . self::SECRET]];
        $page('grupo', ['type' => 'page', 'title' => 'Guia do hóspede', 'path' => '/guia', 'visibility' => 'members', 'groups' => ['hospedes']] + $secret);
        $page('membros', ['type' => 'page', 'title' => 'Avisos', 'path' => '/avisos', 'visibility' => 'members'] + $secret);
        $page('post', ['type' => 'post', 'title' => 'Diário', 'path' => '/blog/diario', 'visibility' => 'members', 'groups' => ['hospedes'], 'fields' => ['summary' => 'Resumo ' . self::SECRET]] + $secret);
        $page('aberto', ['type' => 'post', 'title' => 'Festa', 'path' => '/blog/festa', 'fields' => ['summary' => 'Todos convidados.'], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>Aberta.</p>']]]]);
        $page('inicio', ['type' => 'page', 'title' => 'Início', 'path' => '/', 'blocks' => [['component' => 'core/listing', 'props' => ['title' => 'Blog', 'type' => 'post', 'limit' => 12]]]]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);

        $soon = (new \DateTimeImmutable('+2 days', new \DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
        foreach (['hospede' => [['group' => 'hospedes', 'until' => $soon]], 'fornecedor' => [['group' => 'fornecedores']], 'comum' => []] as $who => $groups) {
            $s->ok('member_save', ['email' => "$who@example.com", 'name' => ucfirst($who), 'groups' => $groups], $people);
            foreach (self::db()->rows("SELECT payload FROM {jobs} WHERE type = 'mail.send' ORDER BY id DESC LIMIT 5") as $r) {
                if (str_contains(Data::str($r, 'payload'), "$who@example.com") && preg_match('#https://casa\.example(/_ap/membro/senha/[^"\\\\\s]+)#', Data::str($r, 'payload'), $l) === 1) {
                    $b = self::visitor();
                    $b->get($l[1])->post($l[1], ['password' => Site::PASSWORD]);
                    self::$in[$who] = $b->post('/_ap/membro/entrar', ['email' => "$who@example.com", 'password' => Site::PASSWORD]);
                    self::assertArrayHasKey('__Host-ap_membro', $b->cookies);
                    break;
                }
            }
        }
    }

    private static function visitor(): Browser
    {
        $b = new Browser(self::$site);
        $b->ip = '198.51.100.' . ++self::$n;

        return $b;
    }

    /** @return list<string> endereço original e o de cada tamanho do arquivo restrito */
    private static function files(): array
    {
        $m = self::$site->get(MediaLibrary::class)->find(self::$id['arquivo']);
        self::assertNotNull($m);
        self::assertGreaterThan(1, count($m->variants));

        return array_map(static fn (string $p): string => '/_ap/arquivo/' . $m->publicId . '/' . basename($p), [$m->path, ...array_column($m->variants, 'path')]);
    }

    private static function clean(Browser $b, string $where): void
    {
        self::assertStringNotContainsString(self::SECRET, $b->body(), $where);
        self::assertStringNotContainsString('mapa-secreto', $b->body(), $where);
    }

    public function testRightPeopleRead(): void
    {
        $b = self::$in['hospede'];
        foreach (['/guia', '/avisos', '/blog/diario'] as $p) {
            self::assertStringContainsString(self::SECRET, $b->get($p)->body(), $p);
            self::assertStringContainsString('no-store', $b->header('Cache-Control'), $p);
        }
        foreach (self::files() as $f) {
            self::assertSame(200, $b->get($f)->status(), $f);
            self::assertStringContainsString('no-store', $b->header('Cache-Control'), $f);
        }
        self::assertStringContainsString(self::SECRET, self::$in['comum']->get('/avisos')->body());
        // Listas são iguais para todos, porque ficam em cache: o restrito não entra nem para quem pode abrir.
        self::assertStringNotContainsString('Diário', $b->get('/')->text());
    }

    public function testEveryPublicPathStaysClosed(): void
    {
        // Primeiro quem pode: se algo do restrito entrasse em cache, apareceria para o próximo.
        foreach (['/', '/guia', '/avisos', '/blog/diario', '/blog', '/busca?q=girassol', '/feed.xml', '/sitemap.xml'] as $p) {
            self::$in['hospede']->get($p);
        }
        foreach (['anônimo' => self::visitor(), 'fornecedor' => self::$in['fornecedor'], 'comum' => self::$in['comum']] as $who => $b) {
            foreach (['/guia', '/blog/diario', '/', '/blog', '/busca?q=girassol', '/busca?q=violeta', '/feed.xml', '/sitemap.xml', '/robots.txt', '/guia/', '/guia?x=1', '//guia', '/GUIA', '/guia.json', '/index.php/guia'] as $p) {
                self::clean($b->get($p), "$who em $p");
            }
            self::assertStringNotContainsString('/guia', $b->get('/sitemap.xml')->body(), $who);
            self::assertStringNotContainsString('Diário', $b->get('/feed.xml')->body(), $who);
            foreach (self::files() as $f) {
                self::assertSame(404, $b->get($f)->status(), "$who em $f");
            }
        }
        $b = self::visitor();
        self::clean($b->get('/avisos'), 'página de qualquer membro para quem não entrou');
        self::assertStringContainsString('Este conteúdo é para membros', $b->text());
        self::assertStringContainsString('/_ap/membro/entrar?para=%2Fguia', $b->get('/guia')->body());
        self::assertStringContainsString('Sua conta não dá acesso', self::$in['fornecedor']->get('/guia')->text());
        self::assertSame(self::visitor()->get('/_ap/arquivo/01ARZ3NDEKTSV4RRFFQ69G5FAV/nada.jpg')->text(), self::visitor()->get(self::files()[0])->text(), 'arquivo restrito e inexistente respondem igual');
    }

    public function testNothingRestrictedLandsOnPublicDisk(): void
    {
        foreach (['/guia', '/avisos', '/blog/diario', '/'] as $p) {
            self::$in['hospede']->get($p);
            self::visitor()->get($p);
        }
        $dirs = [self::$site->paths->public, self::$site->paths->storage('cache')];
        foreach ($dirs as $d) {
            if (!is_dir($d)) {
                continue;
            }
            /** @var \SplFileInfo $f */
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($d, \FilesystemIterator::SKIP_DOTS)) as $f) {
                self::assertStringNotContainsString(self::SECRET, (string) file_get_contents($f->getPathname()), $f->getPathname());
                self::assertStringNotContainsString('mapa-secreto', $f->getPathname());
            }
        }
    }

    public function testPreviewLinkDoesNotOpenIt(): void
    {
        $s = self::$site;
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Prévia', 'reason' => 'Teste.']), 'changeset_id');
        $s->ok('content_update', ['changeset_id' => $cs, 'entry_id' => self::$id['aberto'], 'title' => 'Festa junina']);
        // Página pública que este pacote passa a restringir: a prévia já a trata como restrita.
        $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'post', 'title' => 'Novo', 'path' => '/blog/novo', 'visibility' => 'members', 'fields' => ['summary' => self::SECRET], 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>' . self::SECRET . '</p>']]]]);
        $b = self::visitor()->get(str_replace('https://casa.example', '', Data::str($s->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/']), 'url')));
        self::assertStringContainsString('Festa junina', $b->get('/')->text(), 'a prévia está ligada');
        foreach (['/', '/guia', '/avisos', '/blog', '/blog/diario', '/blog/novo', '/busca?q=girassol', '/feed.xml'] as $p) {
            self::clean($b->get($p), "prévia em $p");
        }
    }

    public function testAccessEndsAndChangesAtOnce(): void
    {
        $s = self::$site;
        $people = $s->agent('Recepção');
        $b = self::$in['hospede'];
        self::assertStringContainsString(self::SECRET, $b->get('/guia')->body());

        // Vence sozinho, sem tarefa agendada. A sessão continua, o conteúdo não.
        Clock::freeze(Clock::sql('+4 days'));
        self::clean($b->get('/guia'), 'prazo vencido');
        self::assertStringContainsString('Sua conta não dá acesso', $b->text());
        self::assertSame(404, $b->get(self::files()[0])->status());
        Clock::freeze(null);
        self::assertStringContainsString(self::SECRET, $b->get('/guia')->body());

        // Sair do grupo vale na próxima página; entrar também.
        $s->ok('member_save', ['email' => 'hospede@example.com', 'remove_groups' => ['hospedes']], $people);
        self::clean($b->get('/guia'), 'fora do grupo');
        $s->ok('member_save', ['email' => 'hospede@example.com', 'groups' => [['group' => 'hospedes']]], $people);
        self::assertStringContainsString(self::SECRET, $b->get('/guia')->body());

        // Conta suspensa volta a ser visitante.
        $s->ok('member_save', ['email' => 'fornecedor@example.com', 'status' => 'suspended'], $people);
        self::clean(self::$in['fornecedor']->get('/avisos'), 'suspenso');
    }

    public function testPageAndFileThatBecomeRestricted(): void
    {
        $s = self::$site;
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Aberta', 'reason' => 'Teste.']), 'changeset_id');
        $e = Data::str($s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Trilhas', 'path' => '/trilhas', 'blocks' => [['component' => 'core/text', 'props' => ['html' => '<p>lobo-guará na trilha azul</p>']]]]), 'entry_id');
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        $v = self::visitor();
        self::assertStringContainsString('lobo-guará', $v->get('/trilhas')->body());
        self::assertStringContainsString('Trilhas', $v->get('/busca?q=trilha')->text());

        $cs = Data::str($s->ok('changeset_open', ['title' => 'Fechar', 'reason' => 'Teste.']), 'changeset_id');
        $s->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $e, 'visibility' => 'members']);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringNotContainsString('lobo-guará', $v->get('/trilhas')->body(), 'a cópia pública em cache saiu junto');
        self::assertStringNotContainsString('Trilhas', $v->get('/busca?q=trilha')->text());
        self::assertStringNotContainsString('/trilhas', $v->get('/sitemap.xml')->body());

        // Arquivo público que passa a restrito sai da pasta pública, com todos os tamanhos.
        $im = imagecreatetruecolor(1400, 900);
        self::assertNotFalse($im);
        ob_start();
        imagejpeg($im, null, 85);
        $lib = $s->get(MediaLibrary::class);
        $m = $lib->add((string) ob_get_clean(), 'planta.jpg', 'Planta', '', null, $s->actor());
        $s->get(Queue::class)->work(30);
        $m = $lib->find($m->publicId);
        self::assertNotNull($m);
        self::assertGreaterThan(1, count($m->variants));
        $public = array_map(static fn (string $p): string => $s->paths->public . '/media/' . $p, [$m->path, ...array_column($m->variants, 'path')]);
        foreach ($public as $f) {
            self::assertFileExists($f);
        }
        $s->ok('media_update', ['media_id' => $m->publicId, 'visibility' => 'members', 'groups' => ['hospedes']]);
        foreach ($public as $f) {
            self::assertFileDoesNotExist($f);
        }
        $m = $lib->find($m->publicId);
        self::assertNotNull($m);
        $url = '/_ap/arquivo/' . $m->publicId . '/' . basename($m->path);
        self::assertSame([404, 404, 200], [$v->get($url)->status(), self::$in['comum']->get($url)->status(), self::$in['hospede']->get($url)->status()]);
        $s->get(PageCache::class)->clear();
    }

    public function testAgentsNeedThePermission(): void
    {
        $s = self::$site;
        // Quem lê conteúdo vê o conteúdo restrito: é da equipe. Sem content:read, nada chega.
        $a = $s->agent('Contador', ['analytics:read']);
        foreach ([['content_get', ['entry_id' => self::$id['grupo']]], ['content_search', ['query' => 'girassol']], ['media_search', ['query' => 'mapa']], ['changeset_list', []]] as [$tool, $args]) {
            self::assertStringNotContainsString(self::SECRET, Json::encode($s->call($tool, $args, $a)->data), $tool);
            self::assertTrue($s->call($tool, $args, $a)->error, $tool);
        }
        // Um grupo que ainda protege algo não some por engano.
        $o = $s->call('member_group_save', ['group' => 'hospedes', 'remove' => true], $s->agent('Recepção'));
        self::assertSame('group_in_use', Data::str($o->data, 'error.code'));
        // Arquivo público dentro de página restrita gera aviso ao agente.
        $lib = $s->get(MediaLibrary::class);
        $m = $lib->add('<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10"/></svg>', 'croqui.svg', 'Croqui', '', null, $s->actor());
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Aviso', 'reason' => 'Teste.']), 'changeset_id');
        $r = $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Croqui', 'path' => '/croqui', 'visibility' => 'members', 'blocks' => [['component' => 'core/image', 'props' => ['image' => $m->publicId]]]]);
        self::assertStringContainsString($m->publicId, Json::encode($r['warnings'] ?? []));
    }
}
