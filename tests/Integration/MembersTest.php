<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Content\Revision;
use AgentPress\Forms\Forms;
use AgentPress\Mcp\Outcome;
use AgentPress\Mcp\Principal;
use AgentPress\Members\Members;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;

/** Membros do site: cadastro, entrada, grupos com prazo, exportação, exclusão e o limite do que um agente faz com pessoas. */
final class MembersTest extends IntegrationTestCase
{
    private static int $n = 0;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::staff('member_group_save', ['name' => 'Hóspedes']);
        self::staff('member_group_save', ['group' => 'novidades', 'name' => 'Novidades', 'default' => true]);
        self::$site->get(Settings::class)->set('members.registration', true);
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Início', 'reason' => 'Teste.']), 'changeset_id');
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Início', 'path' => '/', 'blocks' => [['component' => 'core/login', 'props' => new \stdClass()]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    private static function visitor(): Browser
    {
        $b = new Browser(self::$site);
        $b->ip = '198.51.100.' . ++self::$n;

        return $b;
    }

    /**
     * @param array<string, mixed> $args
     *
     * @return array<string, mixed>
     */
    private static function staff(string $tool, array $args = []): array
    {
        return self::$site->ok($tool, $args, self::reception());
    }

    /** @param array<string, mixed> $args */
    private static function tryAs(string $tool, array $args): Outcome
    {
        return self::$site->call($tool, $args, self::reception());
    }

    /** Quem cuida de pessoas não escreve código: são permissões que não se juntam. */
    private static function reception(): Principal
    {
        return self::$site->agent('Recepção', ['content:read', 'inbox:read', 'people:manage']);
    }

    private static function live(string $form): Revision
    {
        return (self::$site->get(Forms::class)->live($form) ?? self::fail("formulário $form fora do ar"))['revision'];
    }

    private static function code(Outcome $o): string
    {
        return Data::str($o->data, 'error.code', 'sem erro');
    }

    /** Link do último e-mail enviado a este endereço. */
    private static function link(string $email, string $key = ''): string
    {
        foreach (self::db()->rows("SELECT payload FROM {jobs} WHERE type = 'mail.send' ORDER BY id DESC LIMIT 20") as $r) {
            $p = Data::str($r, 'payload');
            if (str_contains($p, $email) && str_contains($p, $key) && preg_match('#https://casa\.example(/_ap/[^"\\\\\s]+)#', $p, $m) === 1) {
                return $m[1];
            }
        }

        return '';
    }

    /**
     * Membro pronto para entrar, criado como um agente cria e com a senha escolhida pela pessoa.
     *
     * @param list<array<string, string>> $groups
     */
    private static function member(string $email, string $name, array $groups = []): string
    {
        $id = Data::str(self::staff('member_save', ['email' => $email, 'name' => $name, 'groups' => $groups]), 'member_id');
        $b = self::visitor()->get(self::link($email));
        $b->post($b->url, ['password' => Site::PASSWORD]);

        return $id;
    }

    private static function enter(string $email, string $password = Site::PASSWORD): Browser
    {
        return self::visitor()->get('/_ap/membro/entrar')->post('/_ap/membro/entrar', ['email' => $email, 'password' => $password]);
    }

    public function testSignUpNeedsTheMailboxAndThePassword(): void
    {
        $b = self::visitor()->get('/_ap/membro/cadastro');
        $b->post('/_ap/membro/cadastro', ['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'curta']);
        self::assertSame(422, $b->status());
        $b->post('/_ap/membro/cadastro', ['name' => 'Ana', 'email' => 'Ana@Example.com', 'password' => Site::PASSWORD]);
        self::assertStringContainsString('Enviamos um link', $b->text());
        $same = $b->body();
        // Sem confirmar, a senha certa não entra.
        self::assertSame(403, self::enter('ana@example.com')->status());

        // Quem abre o link com outra senha não ativa a conta: o cadastro pode ter sido feito por terceiros.
        $link = self::link('ana@example.com');
        self::assertStringContainsString('/_ap/membro/confirmar/', $link);
        $v = self::visitor()->get($link);
        self::assertSame(401, $v->post($link, ['password' => 'outra senha qualquer 1'])->status());
        self::assertArrayNotHasKey('__Host-ap_membro', $v->cookies);
        $v->post($link, ['password' => Site::PASSWORD]);
        self::assertArrayHasKey('__Host-ap_membro', $v->cookies);
        self::assertStringContainsString('Você entrou como Ana', $v->get('/')->text());
        self::assertStringContainsString('ana@example.com', $v->get('/_ap/membro/conta')->text());
        self::assertStringContainsString('Novidades', $v->text(), 'quem se cadastra entra nos grupos marcados');
        self::assertSame(410, self::visitor()->get($link)->status());

        // Cadastro repetido responde igual e avisa só a dona do endereço.
        $c = self::visitor()->get('/_ap/membro/cadastro')->post('/_ap/membro/cadastro', ['name' => 'Outra', 'email' => 'ana@example.com', 'password' => 'mais uma senha 77']);
        self::assertSame($same, $c->body());
        self::assertSame(401, self::enter('ana@example.com', 'mais uma senha 77')->status());
        self::assertArrayHasKey('__Host-ap_membro', self::enter('ana@example.com')->cookies);
    }

    public function testClosedSignUpHasNoPage(): void
    {
        $s = self::$site->get(Settings::class);
        $s->set('members.registration', false);
        self::assertSame(404, self::visitor()->get('/_ap/membro/cadastro')->status());
        self::assertSame(404, self::visitor()->post('/_ap/membro/cadastro', ['name' => 'X', 'email' => 'x@example.com', 'password' => Site::PASSWORD])->status());
        self::assertStringNotContainsString('cadastro', self::visitor()->get('/_ap/membro/entrar')->body());
        $s->set('members.registration', true);
    }

    public function testWrongPasswordsAreLimitedAndSayNothing(): void
    {
        self::sameWindow();
        self::member('beto@example.com', 'Beto');
        $b = self::visitor()->get('/_ap/membro/entrar');
        $known = $b->post('/_ap/membro/entrar', ['email' => 'beto@example.com', 'password' => 'errada'])->text();
        $unknown = self::enter('ninguem@example.com', 'errada')->text();
        self::assertSame($known, $unknown);
        for ($i = 0; $i < 7; ++$i) {
            $b->post('/_ap/membro/entrar', ['email' => 'beto@example.com', 'password' => 'errada']);
        }
        self::assertSame(429, $b->post('/_ap/membro/entrar', ['email' => 'beto@example.com', 'password' => Site::PASSWORD])->status());
        // De outro lugar, a pessoa entra: errar de fora não tranca a conta.
        self::assertSame(200, self::enter('beto@example.com')->status());
    }

    public function testOnlyThisSiteCanSendTheForms(): void
    {
        self::member('caio@example.com', 'Caio');
        foreach (['/_ap/membro/entrar', '/_ap/membro/sair', '/_ap/membro/conta', '/_ap/membro/esqueci', '/_ap/membro/cadastro'] as $p) {
            $b = self::enter('caio@example.com');
            self::assertSame(403, $b->send('POST', $p, ['email' => 'caio@example.com', 'password' => Site::PASSWORD, 'acao' => 'apagar', 'confirm' => Site::PASSWORD], ['Sec-Fetch-Site' => 'cross-site', 'Origin' => 'https://mal.example'], false)->status(), $p);
        }
        self::assertNotNull(self::$site->get(Members::class)->byEmail('caio@example.com'));
        // O destino depois de entrar nunca sai do site nem vai para o painel.
        foreach (['https://mal.example/', '//mal.example', '/\\mal.example', 'javascript:alert(1)', '/painel/agentes', "/\t/mal.example"] as $to) {
            $b = self::visitor()->send('POST', '/_ap/membro/entrar', ['email' => 'caio@example.com', 'password' => Site::PASSWORD, 'para' => $to], [], false);
            self::assertSame([303, '/'], [$b->status(), $b->header('Location')], $to);
        }
        self::assertSame('/quartos', self::visitor()->send('POST', '/_ap/membro/entrar', ['email' => 'caio@example.com', 'password' => Site::PASSWORD, 'para' => '/quartos'], [], false)->header('Location'));
    }

    public function testMemberNeverReachesThePanel(): void
    {
        self::member('duda@example.com', 'Duda');
        $b = self::enter('duda@example.com');
        self::assertArrayHasKey('__Host-ap_membro', $b->cookies);
        $token = $b->cookies['__Host-ap_membro'];
        foreach (['/painel', '/painel/pessoas', '/painel/pessoas/membros', '/painel/agentes', '/painel/sistema'] as $p) {
            self::assertStringContainsString('/painel/entrar', $b->get($p, [], false)->header('Location'), $p);
        }
        // Nem trocando o nome do cookie, nem com a mesma senha.
        $b->cookies['__Host-ap_painel'] = $token;
        self::assertStringContainsString('/painel/entrar', $b->get('/painel', [], false)->header('Location'));
        self::assertStringContainsString('E-mail ou senha não conferem', (new Browser(self::$site))->login('duda@example.com')->text());
        self::assertStringContainsString('/painel/entrar', (new Browser(self::$site))->login('duda@example.com')->get('/painel', [], false)->header('Location'));
        // E o contrário: a sessão do painel não é membro.
        $p = (new Browser(self::$site))->login();
        $p->cookies['__Host-ap_membro'] = $p->cookies['__Host-ap_painel'] ?? '';
        self::assertStringContainsString('/_ap/membro/entrar', $p->get('/_ap/membro/conta', [], false)->header('Location'));
    }

    public function testRecoverAndChangeThePassword(): void
    {
        self::member('edu@example.com', 'Edu');
        $open = self::enter('edu@example.com');
        $b = self::visitor()->get('/_ap/membro/esqueci');
        $known = $b->post('/_ap/membro/esqueci', ['email' => 'edu@example.com'])->text();
        self::assertSame($known, self::visitor()->get('/_ap/membro/esqueci')->post('/_ap/membro/esqueci', ['email' => 'ninguem@example.com'])->text());
        $link = self::link('edu@example.com');
        self::assertStringContainsString('/_ap/membro/senha/', $link);
        self::visitor()->get($link)->post($link, ['password' => 'uma senha nova 22']);
        self::assertStringContainsString('/entrar', $open->get('/_ap/membro/conta', [], false)->header('Location'), 'as sessões abertas caem com a troca');
        self::assertSame(410, self::visitor()->post($link, ['password' => 'mais outra senha 33'])->status());
        self::assertSame(401, self::enter('edu@example.com')->status());

        $a = self::enter('edu@example.com', 'uma senha nova 22');
        $other = self::enter('edu@example.com', 'uma senha nova 22');
        self::assertSame(401, $a->post('/_ap/membro/conta', ['acao' => 'senha', 'current' => 'errada', 'password' => 'terceira senha 44'])->status());
        $a->post('/_ap/membro/conta', ['acao' => 'senha', 'current' => 'uma senha nova 22', 'password' => 'terceira senha 44']);
        self::assertStringContainsString('Senha salva', $a->text());
        self::assertStringContainsString('/entrar', $other->get('/_ap/membro/conta', [], false)->header('Location'));
    }

    public function testAccessEndsAtTheTimeWithoutAnyTask(): void
    {
        $id = self::member('fabi@example.com', 'Fabi', [['group' => 'hospedes', 'until' => (new \DateTimeImmutable('now', new \DateTimeZone('America/Sao_Paulo')))->format('Y-m-d')]]);
        $m = self::$site->get(Members::class);
        $b = self::enter('fabi@example.com');
        self::assertStringContainsString('Hóspedes', $b->get('/_ap/membro/conta')->text());
        $end = new \DateTimeImmutable('tomorrow', new \DateTimeZone('America/Sao_Paulo'));
        $r = self::staff('member_search', ['query' => 'fabi@example.com']);
        self::assertStringContainsString('hospedes', Json::encode($r['members']));
        Clock::freeze($end->modify('-1 minute')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        self::assertSame(1, $m->search(['group' => 'hospedes', 'query' => 'fabi'], 5, 0)['total']);
        Clock::freeze($end->modify('+1 second')->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        self::assertSame(0, $m->search(['group' => 'hospedes', 'query' => 'fabi'], 5, 0)['total']);
        Clock::freeze(null);

        // Suspender derruba a sessão na hora; reativar devolve a entrada, não a sessão.
        self::staff('member_save', ['member_id' => $id, 'status' => 'suspended']);
        self::assertStringContainsString('/entrar', $b->get('/_ap/membro/conta', [], false)->header('Location'));
        self::assertSame(401, self::enter('fabi@example.com')->status());
        self::staff('member_save', ['member_id' => $id, 'status' => 'active']);
        self::assertSame(200, self::enter('fabi@example.com')->status());

        // Mudar o e-mail exige provar o novo endereço.
        self::staff('member_save', ['member_id' => $id, 'email' => 'fabiana@example.com']);
        self::assertSame(403, self::enter('fabiana@example.com')->status());
        self::assertSame('member_email_taken', self::code(self::tryAs('member_save', ['member_id' => $id, 'email' => 'ana@example.com'])));
    }

    public function testMistakesAreExplained(): void
    {
        $s = self::$site;
        foreach ([
            'invalid_email' => ['member_save', ['email' => 'nada', 'name' => 'X']],
            'member_needs_name' => ['member_save', ['email' => 'gil@example.com']],
            'member_or_email' => ['member_save', ['name' => 'Gil']],
            'member_not_found' => ['member_save', ['member_id' => '01ARZ3NDEKTSV4RRFFQ69G5FAV', 'name' => 'Gil']],
            'group_not_found' => ['member_save', ['email' => 'gil@example.com', 'name' => 'Gil', 'groups' => [['group' => 'nada']]]],
            'invalid_date' => ['member_save', ['email' => 'gil@example.com', 'name' => 'Gil', 'groups' => [['group' => 'hospedes', 'until' => '2027-02-31']]]],
            'erase_needs_confirm' => ['member_erase', ['email' => 'gil@example.com', 'confirm' => false]],
        ] as $code => [$tool, $args]) {
            self::assertSame($code, self::code(self::tryAs($tool, $args)), $code);
        }
        self::assertNull($s->get(Members::class)->byEmail('gil@example.com'), 'um erro no meio não deixa membro pela metade');
        self::assertSame('', self::link('gil@example.com'), 'nem convite enviado');
    }

    public function testErasingLeavesNoTrace(): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Formulário', 'reason' => 'Teste.']), 'changeset_id');
        self::$site->ok('form_save', ['changeset_id' => $cs, 'form' => 'contato', 'fields' => [['name' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true], ['name' => 'texto', 'type' => 'long_text', 'label' => 'Texto']]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $v = self::live('contato')->publicId;
        self::member('helo@example.com', 'Helô', [['group' => 'hospedes']]);
        $b = self::enter('helo@example.com');
        $b->send('POST', '/_ap/formulario/contato', ['_v' => $v, '_tempo' => '9', 'email' => 'Helo@example.com', 'texto' => 'Sou eu'], [], false);
        $b->send('POST', '/_ap/formulario/contato', ['_v' => $v, '_tempo' => '9', 'email' => 'amiga@example.com', 'texto' => 'Falem com helo@example.com.'], [], false);
        $b->send('POST', '/_ap/formulario/contato', ['_v' => $v, '_tempo' => '9', 'email' => 'mhelo@example.com', 'texto' => 'Outra pessoa'], [], false);
        self::enter('helo@example.com', 'errada');
        self::visitor()->get('/_ap/membro/esqueci')->post('/_ap/membro/esqueci', ['email' => 'helo@example.com']);
        self::staff('member_search', ['query' => 'helo@example.com']);

        // A cópia traz tudo que a exclusão alcança.
        $x = $b->get('/_ap/membro/conta')->post('/_ap/membro/conta', ['acao' => 'exportar']);
        self::assertStringContainsString('attachment', $x->header('Content-Disposition'));
        self::assertStringContainsString('no-store', $x->header('Cache-Control'));
        self::assertCount(2, Data::maps($x->data(), 'messages'));
        self::assertSame('Helô', Data::str($x->data(), 'member.name'));
        self::assertGreaterThan(3, count(self::where('helo@example.com')));

        $b->get('/_ap/membro/conta');
        self::assertSame(401, $b->post('/_ap/membro/conta', ['acao' => 'apagar', 'confirm' => 'errada'])->status());
        $b->post('/_ap/membro/conta', ['acao' => 'apagar', 'confirm' => Site::PASSWORD]);
        self::assertStringContainsString('Conta apagada', $b->text());
        self::assertSame([], self::where('helo@example.com'), 'o e-mail ainda aparece no banco');
        self::assertNotNull(self::db()->value("SELECT 1 FROM {form_submissions} WHERE CAST(data AS CHAR) LIKE '%mhelo@example.com%'"), 'a mensagem de outra pessoa com e-mail parecido continua');
        // Fica a prova de que a exclusão aconteceu, conferível só por quem tem o endereço em mãos.
        $proof = self::$site->get(Members::class)->proof('helo@example.com');
        self::assertSame(1, self::db()->int('SELECT COUNT(*) FROM {audit_log} WHERE CAST(detail AS CHAR) LIKE ?', ['%' . $proof . '%']));
        foreach (glob(self::$site->paths->storage('logs') . '/*') ?: [] as $f) {
            self::assertStringNotContainsStringIgnoringCase('helo@example.com', (string) file_get_contents($f), $f);
        }
    }

    /** @return list<string> tabelas em que o texto aparece como endereço inteiro */
    private static function where(string $email): array
    {
        $out = [];
        $db = self::db();
        foreach ($db->column('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()') as $t) {
            foreach ($db->rows('SELECT * FROM `' . Data::toStr($t) . '`') as $r) {
                foreach ($r as $k => $v) {
                    if (is_string($v) && preg_match('/(?<![a-z0-9])' . preg_quote($email, '/') . '/i', $v) === 1) {
                        $out[] = Data::toStr($t) . '.' . $k;
                    }
                }
            }
        }

        return $out;
    }

    public function testAgentsStayAwayFromTheTeam(): void
    {
        $s = self::$site;
        $users = $s->get(Users::class);
        $users->create('admin@example.com', 'Adão', Site::PASSWORD, 'admin', 'pt-BR');
        $before = self::db()->rows('SELECT email, role, status, password_hash FROM {users} ORDER BY id');
        // Só existe um caminho, e ele só convida visualizador.
        $o = self::tryAs('user_invite', ['email' => 'novo@example.com', 'name' => 'Novo', 'role' => 'admin']);
        self::assertTrue($o->error, 'papel não é argumento');
        $r = self::staff('user_invite', ['email' => 'novo@example.com', 'name' => 'Novo']);
        self::assertStringNotContainsString('/painel/convite/', Json::encode($r), 'o link do convite não volta ao agente');
        self::assertSame(['viewer'], array_column($users->invites(), 'role'));
        self::assertSame('user_exists', self::code(self::tryAs('user_invite', ['email' => 'admin@example.com', 'name' => 'X'])));
        // Ferramentas de membro não alcançam contas do painel, mesmo com o mesmo e-mail.
        self::staff('member_save', ['email' => 'rita@example.com', 'name' => 'Rita como membro', 'status' => 'suspended']);
        $e = self::staff('member_erase', ['email' => 'rita@example.com', 'confirm' => true]);
        self::assertTrue($e['staff_account'] ?? false);
        self::assertSame($before, self::db()->rows('SELECT email, role, status, password_hash FROM {users} ORDER BY id'));
        // E quem não tem a permissão não muda ninguém.
        $reader = $s->agent('Leitor', ['content:read', 'inbox:read']);
        foreach (['member_save' => ['email' => 'z@example.com', 'name' => 'Z'], 'member_erase' => ['email' => 'ana@example.com', 'confirm' => true], 'user_invite' => ['email' => 'z@example.com', 'name' => 'Z'], 'member_group_save' => ['name' => 'Z']] as $tool => $args) {
            self::assertSame('missing_scope', self::code($s->call($tool, $args, $reader)), $tool);
        }
        self::assertSame('missing_scope', self::code($s->call('member_search', [], $s->agent('Gestor', ['people:manage']))));
        self::assertStringNotContainsString('@', Json::encode(self::staff('user_list')));
    }

    public function testPanelManagesThePeople(): void
    {
        $s = self::$site;
        $p = (new Browser($s))->login();
        self::assertStringContainsString('Rita', $p->get('/painel/pessoas')->text());
        $p->post('/painel/pessoas/convidar', ['name' => 'Vera', 'email' => 'vera@example.com', 'role' => 'viewer']);
        self::assertStringContainsString('/painel/convite/', $p->body());
        self::assertSame(1, preg_match('#/painel/convite/[^"<\s]+#', $p->body(), $m));
        $v = new Browser($s);
        $v->ip = '198.51.100.200';
        $v->get($m[0])->post($m[0], ['password' => Site::PASSWORD, 'password2' => Site::PASSWORD]);
        $v = (new Browser($s))->login('vera@example.com');

        // Visualizador: equipe e grupos, sem nenhum dado pessoal.
        self::assertStringContainsString('Rita', $v->get('/painel/pessoas')->text());
        self::assertStringNotContainsString('@', $v->text());
        self::assertSame(200, $v->get('/painel/pessoas/grupos')->status());
        self::assertStringNotContainsString('method="post" action="/painel/pessoas', $v->body());
        foreach (['/painel/pessoas/membros', '/painel/pessoas/mensagens', '/painel/pessoas/membros/01ARZ3NDEKTSV4RRFFQ69G5FAV'] as $url) {
            self::assertSame(403, $v->get($url)->status(), $url);
        }
        foreach (['/painel/pessoas/convidar', '/painel/pessoas/membros', '/painel/pessoas/grupos', '/painel/pessoas/dados', '/painel/pessoas/cadastro'] as $url) {
            $v->get('/painel/conta');
            self::assertSame(403, $v->post($url, ['email' => 'k@example.com', 'name' => 'K'])->status(), $url);
        }

        // Papéis: só o proprietário muda, e ninguém muda o proprietário.
        $users = $s->get(Users::class);
        $vera = $users->byEmail('vera@example.com');
        $rita = $users->byEmail('rita@example.com');
        self::assertNotNull($vera);
        self::assertNotNull($rita);
        $p->get('/painel/pessoas')->post('/painel/pessoas/equipe/' . $vera->publicId . '/papel', ['role' => 'admin']);
        self::assertSame('admin', $users->byEmail('vera@example.com')?->role);
        $v = (new Browser($s))->login('vera@example.com');
        self::assertStringContainsString('vera@example.com', $v->get('/painel/pessoas')->text());
        foreach (["equipe/$rita->publicId/papel", "equipe/$rita->publicId/situacao", "equipe/$vera->publicId/situacao"] as $url) {
            $v->get('/painel/pessoas');
            self::assertSame(403, $v->post('/painel/pessoas/' . $url, ['role' => 'viewer', 'status' => 'suspended'])->status(), $url);
        }
        $v->get('/painel/pessoas');
        self::assertSame(403, $v->post('/painel/pessoas/convidar', ['name' => 'K', 'email' => 'k@example.com', 'role' => 'admin'])->status());
        self::assertSame('owner', $users->byEmail('rita@example.com')?->role);

        // Convite cancelado não abre mais.
        $v->get('/painel/pessoas')->post('/painel/pessoas/convidar', ['name' => 'Kika', 'email' => 'kika@example.com']);
        preg_match('#/painel/convite/[^"<\s]+#', $v->body(), $m);
        self::assertStringContainsString('name="password"', self::visitor()->get($m[0] ?? '')->body());
        $id = array_column($users->invites(), 'id', 'email')['kika@example.com'] ?? '';
        $v->post('/painel/pessoas/convites/' . $id . '/cancelar');
        self::assertStringNotContainsString('name="password"', self::visitor()->get($m[0] ?? '')->body());

        // Membro: criar com grupo e prazo, abrir, exportar e apagar.
        $p->get('/painel/pessoas/membros')->post('/painel/pessoas/membros', ['name' => 'Iara', 'email' => 'iara@example.com', 'group' => 'hospedes', 'until' => '2027-01-10']);
        self::assertStringContainsString('vale até 10 jan', $p->text());
        self::assertStringContainsString('Convite enviado', $p->text());
        $url = strtok($p->url, '?');
        self::assertSame(422, $p->post('/painel/pessoas/membros', ['name' => 'Iara', 'email' => 'iara@example.com'])->status());
        $p->get((string) $url)->post((string) $url, ['acao' => 'suspender']);
        self::assertSame('suspended', $s->get(Members::class)->byEmail('iara@example.com')?->status);
        self::assertStringContainsString('iara@example.com', $p->get((string) $url)->post('/painel/pessoas/dados', ['email' => 'iara@example.com', 'acao' => 'exportar'])->body());
        $p->get((string) $url)->post('/painel/pessoas/dados', ['email' => 'iara@example.com', 'acao' => 'apagar']);
        self::assertStringContainsString('A conta de Iara no site', $p->text());
        self::assertNotNull($s->get(Members::class)->byEmail('iara@example.com'), 'primeiro mostra o que sai, depois apaga');
        $p->post('/painel/pessoas/dados', ['email' => 'iara@example.com', 'acao' => 'apagar', 'confirmado' => '1']);
        self::assertStringContainsString('Dados apagados', $p->text());
        self::assertSame([], self::where('iara@example.com'));
    }
}
