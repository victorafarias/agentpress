<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Agents\Agents;
use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Emergency;
use AgentPress\Mcp\ForbiddenScopes;
use AgentPress\Mcp\Scopes;
use AgentPress\Net\Fetched;
use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use AgentPress\OAuth\ClientError;
use AgentPress\OAuth\Clients;
use AgentPress\OAuth\Grants;
use AgentPress\Security\RateLimiter;
use AgentPress\Security\Totp;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;
use PHPUnit\Framework\Attributes\DataProvider;

/** Um aplicativo conecta sem token copiado, faz só o que a pessoa permitiu e perde o acesso na hora. */
final class OAuthTest extends IntegrationTestCase
{
    private const BACK = 'https://app.example/callback';

    private const VERIFIER = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';

    private static int $ip = 1;

    private Browser $b;

    protected function setUp(): void
    {
        $this->b = new Browser(self::$site);
        // Cada teste vem de um endereço: os limites por origem não se somam entre eles.
        $this->b->ip = '198.18.0.' . ++self::$ip;
    }

    public function testDiscoveryLeadsFromTheServerToTheAuthorizationPage(): void
    {
        $r = $this->mcp('');
        self::assertSame(401, $r->status());
        self::assertSame('Bearer resource_metadata="https://casa.example/.well-known/oauth-protected-resource/mcp", scope="content:read content:write content:publish design:write analytics:read settings:write"', $r->header('WWW-Authenticate'));

        foreach (['', '/mcp'] as $suffix) {
            $m = $this->b->get('/.well-known/oauth-protected-resource' . $suffix)->data();
            self::assertSame('https://casa.example/mcp', $m['resource']);
            self::assertSame(['https://casa.example'], $m['authorization_servers']);
        }
        $as = $this->b->get('/.well-known/oauth-authorization-server')->data();
        self::assertSame('https://casa.example', $as['issuer']);
        self::assertSame(['S256'], $as['code_challenge_methods_supported']);
        self::assertTrue($as['client_id_metadata_document_supported']);
        self::assertTrue($as['authorization_response_iss_parameter_supported']);
        self::assertNotContains('code:write', Data::strings($as, 'scopes_supported'));
        self::assertSame('*', $this->b->header('Access-Control-Allow-Origin'));
        self::assertSame(204, $this->b->send('OPTIONS', '/oauth/token')->status());
        self::assertSame(405, $this->b->get('/oauth/token')->status());
    }

    public function testAppConnectsThroughLoginAndConsentAndWorksWithTheGrantedPermissions(): void
    {
        $id = $this->register();
        // Sem sessão: a pessoa chega pelo aplicativo, entra e volta ao pedido.
        $page = $this->ask($id, ['scope' => 'content:read content:write code:write offline_access', 'state' => 'x y&z'], false);
        self::assertSame(200, $page->status());
        self::assertMatchesRegularExpression('#http-equiv="refresh" content="0;url=/painel/autorizar\?p=[\w-]+"#', $page->body());
        self::assertStringContainsString('name="password"', $this->follow()->body());
        $this->b->post('/painel/entrar', ['email' => 'rita@example.com', 'password' => Site::PASSWORD, 'para' => $this->hidden('para')]);
        $html = $this->b->body();
        self::assertStringContainsString('Conectar Meu Assistente?', $this->b->text());
        self::assertStringContainsString('app.example', $this->b->text());
        self::assertMatchesRegularExpression('#value="content:write" checked#', $html);
        self::assertMatchesRegularExpression('#value="code:write">.*outros sites da mesma conta#s', $html, 'código vem desmarcado e com aviso');
        self::assertDoesNotMatchRegularExpression('#value="(settings|design):write" checked#', $html, 'o que não foi pedido não vem marcado');

        $to = $this->decide(['content:read', 'content:write']);
        parse_str((string) parse_url($to, PHP_URL_QUERY), $q);
        self::assertStringStartsWith(self::BACK . '?', $to);
        self::assertSame('x y&z', $q['state'] ?? '');
        self::assertSame('https://casa.example', $q['iss'] ?? '');

        $t = $this->exchange($id, Data::toStr($q['code'] ?? ''));
        self::assertSame(200, $this->b->status(), $this->b->body());
        self::assertSame('Bearer', $t['token_type']);
        self::assertSame('content:read content:write', $t['scope']);
        // É o que falta, e não a duração: perde um segundo quando o relógio vira entre emitir e responder.
        self::assertGreaterThanOrEqual(3590, $t['expires_in']);
        self::assertLessThanOrEqual(3600, $t['expires_in']);
        self::assertStringContainsString('no-store', $this->b->header('Cache-Control'));

        self::assertSame(200, $this->mcp(Data::str($t, 'access_token'))->status());
        $tools = array_column(Data::maps($this->rpc(), 'result.tools'), 'name');
        self::assertContains('content_create', $tools);
        self::assertNotContains('theme_save', $tools, 'ferramenta sem permissão nem aparece');

        // No banco só existe o hash, e o responsável foi avisado com o link para revogar.
        $dump = Json::encode(self::db()->rows('SELECT public_id, HEX(secret_hash) h FROM {access_tokens}')) . Json::encode(self::db()->rows('SELECT detail FROM {audit_log}'));
        self::assertStringNotContainsString(explode('_', Data::str($t, 'refresh_token'), 3)[2], $dump);
        $agent = Data::str(self::db()->row("SELECT public_id FROM {agents} WHERE name = 'Meu Assistente' ORDER BY id DESC") ?? [], 'public_id');
        self::assertStringContainsString('/painel/agentes/' . $agent, $this->mails('Novo agente conectado'));
        self::assertStringContainsString('Aplicativo: Meu Assistente', (new Browser(self::$site))->login()->get('/painel/agentes/' . $agent)->text());
    }

    public function testReusingARefreshTokenRevokesTheWholeFamily(): void
    {
        $id = $this->register();
        $first = $this->connect($id);
        $second = $this->refresh($id, Data::str($first, 'refresh_token'));
        self::assertSame(200, $this->b->status(), $this->b->body());
        self::assertNotSame($first['refresh_token'], $second['refresh_token']);
        self::assertSame(401, $this->mcp(Data::str($first, 'access_token'))->status(), 'a renovação desliga o token de acesso anterior');
        self::assertSame(200, $this->mcp(Data::str($second, 'access_token'))->status());

        $r = $this->refresh($id, Data::str($first, 'refresh_token'));
        self::assertSame(400, $this->b->status());
        self::assertSame('invalid_grant', $r['error']);
        self::assertSame(401, $this->mcp(Data::str($second, 'access_token'))->status());
        self::assertSame('invalid_grant', $this->refresh($id, Data::str($second, 'refresh_token'))['error']);
        self::assertGreaterThan(0, self::db()->int("SELECT COUNT(*) FROM {audit_log} WHERE action = 'oauth.reuse_detected'"));
    }

    public function testTwoRequestsWithTheSameRefreshTokenNeverYieldTwoLiveConnections(): void
    {
        $id = $this->register();
        $token = Data::str($this->connect($id), 'refresh_token');
        $ok = self::parallel(4, function (int $i, Site $s) use ($id, $token): int {
            $b = new Browser($s);
            $b->ip = '198.18.9.' . $i;

            return $b->send('POST', '/oauth/token', ['grant_type' => 'refresh_token', 'refresh_token' => $token, 'client_id' => $id])->status();
        });
        self::assertSame(1, count(array_filter($ok, static fn (mixed $s): bool => $s === 200)), Json::encode($ok));
        self::assertSame(0, self::db()->int('SELECT COUNT(*) FROM {access_tokens} t JOIN {oauth_clients} c ON c.id = t.client_id WHERE c.client_id = ? AND t.revoked_at IS NULL', [$id]));
    }

    public function testACodeWorksOnceAndItsReuseRevokesWhatItCreated(): void
    {
        $id = $this->register();
        $code = $this->code($id);
        $t = $this->exchange($id, $code);
        self::assertSame(200, $this->mcp(Data::str($t, 'access_token'))->status());
        self::assertSame('invalid_grant', $this->exchange($id, $code)['error']);
        self::assertSame(401, $this->mcp(Data::str($t, 'access_token'))->status());
    }

    public function testExchangeRefusesWrongVerifierAddressClientAndTarget(): void
    {
        $id = $this->register();
        $other = $this->register();
        $code = $this->code($id);
        self::assertSame('invalid_grant', $this->exchange($id, $code, ['code_verifier' => str_repeat('a', 43)])['error']);
        self::assertSame('invalid_request', $this->exchange($id, $code, ['code_verifier' => ''])['error']);
        self::assertSame('invalid_request', $this->exchange($id, $code, ['redirect_uri' => 'https://app.example/outro'])['error']);
        self::assertSame('invalid_request', $this->exchange($other, $code)['error']);
        self::assertSame('invalid_target', $this->exchange($id, $code, ['resource' => 'https://outro.example/mcp'])['error']);
        self::assertSame('invalid_client', $this->exchange('apc_nada', $code)['error']);
        self::assertSame(401, $this->b->status());
        self::assertSame('unsupported_grant_type', $this->exchange($id, $code, ['grant_type' => 'password'])['error']);
        self::assertArrayHasKey('access_token', $this->exchange($id, $code, ['resource' => 'https://CASA.example/mcp/']));

        $late = $this->code($id);
        Clock::freeze(Clock::sql('+6 minutes'));
        self::assertSame('invalid_grant', $this->exchange($id, $late)['error']);
    }

    /** @param array<string, string> $change */
    #[DataProvider('badRequests')]
    public function testBadAuthorizationRequestsGoBackToTheAppOrStopHere(array $change, ?string $error): void
    {
        $id = $this->register(['redirect_uris' => [self::BACK, 'http://localhost/cb']]);
        $r = $this->ask($id, $change, false);
        if ($error === null) {
            self::assertSame(400, $r->status(), $r->body());
            self::assertSame('', $r->header('Location'));
            self::assertStringContainsString('Não foi possível conectar o aplicativo', $r->text());

            return;
        }
        self::assertSame(302, $r->status(), $r->body());
        self::assertStringStartsWith(self::BACK . '?error=' . $error, $r->header('Location'));
        self::assertStringContainsString('state=abc', $r->header('Location'));
        self::assertStringContainsString('iss=https%3A%2F%2Fcasa.example', $r->header('Location'));
    }

    /** @return array<string, array{array<string, string>, string|null}> */
    public static function badRequests(): array
    {
        return [
            'sem PKCE' => [['code_challenge' => ''], 'invalid_request'],
            'PKCE plain' => [['code_challenge_method' => 'plain'], 'invalid_request'],
            'outro recurso' => [['resource' => 'https://outro.example/mcp'], 'invalid_target'],
            'token direto' => [['response_type' => 'token'], 'unsupported_response_type'],
            'retorno não registrado' => [['redirect_uri' => 'https://app.example/callback/x'], null],
            'retorno em outro domínio' => [['redirect_uri' => 'https://mal.example/callback'], null],
            'retorno local em outro caminho' => [['redirect_uri' => 'http://localhost:9000/outro'], null],
            'localhost disfarçado' => [['redirect_uri' => 'http://localhost.mal.example/cb'], null],
            'cliente desconhecido' => [['client_id' => 'apc_nada'], null],
        ];
    }

    public function testLocalAppsMayUseAnyPort(): void
    {
        $id = $this->register(['redirect_uris' => ['http://localhost/cb', 'http://127.0.0.1:1/cb']]);
        $this->b->login();
        foreach (['http://localhost:51234/cb', 'http://127.0.0.1:8080/cb'] as $uri) {
            $this->ask($id, ['redirect_uri' => $uri]);
            self::assertStringContainsString('programa instalado no seu computador', $this->b->text());
            $to = $this->decide(['content:read']);
            self::assertStringStartsWith($uri . '?', $to);
            parse_str((string) parse_url($to, PHP_URL_QUERY), $q);
            self::assertArrayHasKey('access_token', $this->exchange($id, Data::toStr($q['code'] ?? ''), ['redirect_uri' => $uri]));
        }
    }

    public function testRegistrationValidatesAndConfidentialClientsNeedTheSecret(): void
    {
        foreach (['javascript:alert(1)', 'data:text/html,x', 'http://app.example/cb', 'https://app.example/cb#x', 'https://a:b@app.example/', 'file:///etc/passwd', 'https://app.example/"><x'] as $bad) {
            $r = $this->b->json('/oauth/register', ['redirect_uris' => [$bad]]);
            self::assertSame(400, $r->status(), $bad);
            self::assertSame('invalid_redirect_uri', $r->data()['error']);
        }
        self::assertSame(201, $this->b->json('/oauth/register', ['redirect_uris' => ['com.example.app:/cb'], 'token_endpoint_auth_method' => 'none'])->status());
        $c = $this->b->json('/oauth/register', ['client_name' => "Um\nApp <b>", 'redirect_uris' => [self::BACK]])->data();
        self::assertSame('client_secret_basic', $c['token_endpoint_auth_method']);
        $id = Data::str($c, 'client_id');
        $code = $this->code($id);
        self::assertSame('invalid_request', $this->exchange($id, $code)['error']);
        self::assertSame('invalid_client', $this->exchange($id, $code, ['client_secret' => 'errado'])['error']);
        $basic = ['Authorization' => 'Basic ' . base64_encode($id . ':' . Data::str($c, 'client_secret'))];
        $t = $this->b->send('POST', '/oauth/token', ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => self::BACK, 'code_verifier' => self::VERIFIER], $basic)->data();
        self::assertArrayHasKey('refresh_token', $t);
        self::assertSame('invalid_client', $this->b->send('POST', '/oauth/revoke', ['token' => Data::str($t, 'refresh_token'), 'client_id' => $id])->data()['error']);
        self::assertSame(200, $this->b->send('POST', '/oauth/revoke', ['token' => Data::str($t, 'refresh_token')], $basic)->status());
        self::assertSame(401, $this->mcp(Data::str($t, 'access_token'))->status());
    }

    public function testMetadataDocumentIsFetchedCheckedAndCached(): void
    {
        $url = 'https://app.example/oauth/client.json';
        $doc = ['client_id' => $url, 'client_name' => 'App com endereço', 'redirect_uris' => [self::BACK], 'token_endpoint_auth_method' => 'none'];
        $http = new class extends SafeHttp {
            public string $body = '';
            public int $calls = 0;

            public function get(string $url, int $maxBytes, int $seconds = 20, string $accept = '*/*'): Fetched
            {
                ++$this->calls;

                return strlen($this->body) > $maxBytes ? throw new FetchError('too_big') : new Fetched($this->body, 'application/json');
            }
        };
        $clients = new Clients(self::db(), $http, self::$site->get(RateLimiter::class), self::$site->get(Grants::class));
        foreach ([['client_id' => 'https://outro.example/c.json'], ['token_endpoint_auth_method' => 'private_key_jwt'], ['client_secret' => 'x'], ['redirect_uris' => []], ['client_name' => str_repeat('x', Clients::MAX_BYTES)]] as $bad) {
            $http->body = Json::encode($bad + $doc);
            try {
                $clients->discover($url, '198.18.1.1');
                self::fail('Aceitou ' . key($bad));
            } catch (ClientError $e) {
                self::assertContains($e->error, ['invalid_client', 'invalid_redirect_uri']);
            }
        }
        $http->body = Json::encode($doc);
        $clients->discover($url, '198.18.1.1');
        $calls = $http->calls;
        $clients->discover($url, '198.18.1.1');
        self::assertSame($calls, $http->calls);

        $this->b->login();
        $this->ask($url, []);
        self::assertStringContainsString('Pedido feito por app.example.', $this->b->text());
        self::assertStringContainsString('App com endereço', $this->b->text());
    }

    public function testMetadataAddressInsideTheNetworkIsRefused(): void
    {
        foreach (['https://127.0.0.1/c.json', 'https://10.0.0.5/c.json', 'https://169.254.169.254/latest/meta-data', 'https://[::1]/c.json', 'https://localhost/c.json', 'https://mysql/c.json', 'https://app.example:8443/c.json', 'https://app.example/', 'https://app.example/a/../c.json'] as $url) {
            $r = $this->ask($url, [], false);
            self::assertSame(400, $r->status(), $url);
            self::assertStringContainsString('invalid_client', $r->text(), $url);
            self::assertSame(0, self::db()->int('SELECT COUNT(*) FROM {oauth_clients} WHERE client_id = ?', [$url]));
        }
    }

    public function testForbiddenCombinationIsImpossibleByAnyPath(): void
    {
        $code = ['content:read', 'code:write'];
        $people = ['content:read', 'inbox:read'];
        $agents = self::$site->get(Agents::class);
        $owner = $this->with2fa();
        $by = \AgentPress\Audit\Actor::user($owner->id);

        // 1. Tela de autorização, com as duas marcadas.
        $id = $this->register();
        $this->ask($id, ['scope' => implode(' ', Scopes::ALL)]);
        $this->b->post($this->b->url, ['decisao' => 'autorizar', 'scopes' => Scopes::ALL]);
        self::assertSame(422, $this->b->status());
        self::assertStringContainsString('Código e ajustes do site não podem ser combinados', $this->b->text());

        // 2. Mesmo aplicativo, um acesso de cada vez: seria o mesmo agente com as duas permissões.
        $first = $this->grant($id, $people);
        self::assertSame('content:read inbox:read', $first['scope']);
        $this->ask($id, []);
        $this->b->post($this->b->url, ['decisao' => 'autorizar', 'scopes' => $code]);
        self::assertSame(422, $this->b->status());
        self::assertStringContainsString('Este agente já tem outro acesso', $this->b->text());

        // 3. Renovar pedindo mais.
        self::assertSame('invalid_scope', $this->refresh($id, Data::str($first, 'refresh_token'), ['scope' => 'content:read inbox:read code:write'])['error']);

        // 4. Tela de tokens, com as duas marcadas e depois no mesmo agente.
        $this->b->get('/painel/agentes/novo')->post('/painel/agentes/novo', ['name' => 'X', 'profile' => 'custom', 'scopes' => ['code:write', 'people:manage']]);
        self::assertSame(422, $this->b->status());
        $a = $agents->create('Y', $owner, $by);
        $agents->personalToken($a['id'], $code, $owner, $by);
        $this->b->get('/painel/agentes/' . $a['public_id'] . '/token')->post('/painel/agentes/' . $a['public_id'] . '/token', ['profile' => 'custom', 'scopes' => $people]);
        self::assertStringContainsString('Este agente já tem outro acesso', $this->b->text());

        // Os ajustes ligam scripts de outras empresas na página: valem como código.
        $this->b->get('/painel/agentes/novo')->post('/painel/agentes/novo', ['name' => 'X', 'profile' => 'custom', 'scopes' => ['settings:write', 'inbox:read']]);
        self::assertSame(422, $this->b->status());
        self::assertStringContainsString('Código e ajustes do site não podem ser combinados', $this->b->text());
        $b = $agents->create('W', $owner, $by);
        $agents->personalToken($b['id'], $people, $owner, $by);
        $this->b->get('/painel/agentes/' . $b['public_id'] . '/token')->post('/painel/agentes/' . $b['public_id'] . '/token', ['profile' => 'builder']);
        self::assertStringContainsString('Este agente já tem outro acesso', $this->b->text());

        // 5. Direto nos serviços.
        foreach ([fn () => $agents->issue('personal', $a['id'], $people, '+1 day'), fn () => $agents->issue('personal', $agents->create('V', $owner, $by)['id'], ['settings:write', 'people:manage'], '+1 day'), fn () => $agents->personalToken($a['id'], $people, $owner, $by), fn () => $agents->issue('personal', $agents->create('Z', $owner, $by)['id'], Scopes::ALL, '+1 day')] as $i => $try) {
            try {
                $try();
                self::fail('Caminho ' . $i . ' aceitou.');
            } catch (ForbiddenScopes) {
            }
        }
        // 6. Nenhuma linha do banco tem as duas, nem somando os acessos de um agente.
        foreach (self::db()->rows('SELECT agent_id, GROUP_CONCAT(scopes) s FROM {access_tokens} WHERE revoked_at IS NULL GROUP BY agent_id') as $r) {
            self::assertFalse((str_contains(Data::str($r, 's'), 'code:write') || str_contains(Data::str($r, 's'), 'settings:write')) && (str_contains(Data::str($r, 's'), 'inbox:read') || str_contains(Data::str($r, 's'), 'people:manage')));
        }
    }

    public function testAnAppThatAsksForEverythingStartsWithoutVisitorData(): void
    {
        $this->b->login();
        $this->ask($this->register(), ['scope' => implode(' ', Scopes::ALL)]);
        $marked = static fn (string $s, string $html): bool => preg_match('/<input[^>]*value="' . $s . '"[^>]*\bchecked/', $html) === 1;
        self::assertTrue($marked('settings:write', $this->b->body()));
        foreach (['inbox:read', 'people:manage', 'code:write'] as $s) {
            self::assertFalse($marked($s, $this->b->body()), $s);
        }
        $this->ask($this->register(), ['scope' => 'content:read inbox:read']);
        self::assertTrue($marked('inbox:read', $this->b->body()), 'pedida sem o que ela não acompanha, continua marcada');
    }

    public function testAccessesFromBeforeTheRuleKeepOnlyTheReading(): void
    {
        $agents = self::$site->get(Agents::class);
        $owner = self::$site->owner;
        $by = self::$site->actor();
        $old = function (string $name, array ...$tokens) use ($agents, $owner, $by): array {
            $a = $agents->create($name, $owner, $by);

            return array_map(static function (array $scopes) use ($agents, $a): string {
                [$raw, $id] = $agents->issue('personal', $a['id'], ['content:read'], '+1 day');
                self::db()->update('access_tokens', ['scopes' => json_encode($scopes)], ['public_id' => $id]);

                return $raw;
            }, $tokens);
        };
        [$both] = $old('Os dois em um', ['content:read', 'inbox:read', 'settings:write', 'plugin:recados']);
        [$builder, $reader] = $old('Um em cada', ['content:read', 'settings:write'], ['people:manage']);
        [$other] = $old('Só ajustes', ['content:read', 'settings:write']);
        foreach (\AgentPress\Database\Migrator::statements((string) file_get_contents(dirname(__DIR__, 2) . '/core/migrations/0013_ajustes_sem_mensagens.sql'), self::db()->prefix()) as $sql) {
            self::db()->conn()->executeStatement($sql);
        }
        $scopes = static fn (string $raw): array => $agents->authenticate($raw, '127.0.0.1')->scopes ?? [];
        self::assertSame(['content:read', 'inbox:read', 'plugin:recados'], $scopes($both));
        self::assertSame(['content:read'], $scopes($builder));
        self::assertSame(['people:manage'], $scopes($reader));
        self::assertSame(['content:read', 'settings:write'], $scopes($other), 'quem não lê mensagens não perde nada');
    }

    public function testCodePermissionNeedsTwoStepsAndWarnsTheOwner(): void
    {
        $users = self::$site->get(Users::class);
        $users->create('beto@example.com', 'Beto', Site::PASSWORD, 'admin', 'pt-BR');
        $id = $this->register();
        $this->b->login('beto@example.com');
        $this->ask($id, ['scope' => 'content:read code:write']);
        $this->b->post($this->b->url, ['decisao' => 'autorizar', 'scopes' => ['content:read', 'code:write']]);
        self::assertSame(422, $this->b->status());
        self::assertStringContainsString('ligue antes a verificação em duas etapas', $this->b->text());

        $this->with2fa();
        $t = $this->grant($id, ['content:read', 'code:write']);
        self::assertSame('content:read code:write', $t['scope']);
        self::assertStringContainsString('/painel/agentes/', $this->mails('Permissão de código concedida'));

        // Sem confirmação recente, a tela pede senha e código e volta ao mesmo pedido.
        Clock::freeze(Clock::sql('+11 minutes'));
        $this->ask($id, []);
        self::assertStringContainsString('name="code"', $this->b->body());
        self::assertStringStartsWith('/painel/autorizar?p=', $this->hidden('para'));
    }

    public function testPauseAndRevokeTakeEffectOnTheNextCall(): void
    {
        $id = $this->register();
        $t = $this->connect($id);
        $token = Data::str($t, 'access_token');
        $personal = self::$site->get(Agents::class);
        $a = $personal->create('Com token', self::$site->owner, self::$site->actor());
        $raw = $personal->personalToken($a['id'], ['content:read'], self::$site->owner, self::$site->actor());
        self::assertSame([200, 200], [$this->mcp($token)->status(), $this->mcp($raw)->status()]);

        $panel = (new Browser(self::$site))->login();
        $panel->get('/painel/agentes')->post('/painel/agentes/pausar');
        self::assertTrue(self::$site->get(Emergency::class)->paused());
        self::assertSame([503, 503], [$this->mcp($token)->status(), $this->mcp($raw)->status()]);
        $panel->get('/painel/agentes')->post('/painel/agentes/retomar');
        self::assertSame([200, 200], [$this->mcp($token)->status(), $this->mcp($raw)->status()]);

        $agent = Data::str(self::db()->row('SELECT a.public_id FROM {agents} a JOIN {access_tokens} t ON t.agent_id = a.id JOIN {oauth_clients} c ON c.id = t.client_id WHERE c.client_id = ?', [$id]) ?? [], 'public_id');
        $panel->get('/painel/agentes/' . $agent)->post('/painel/agentes/' . $agent . '/revogar');
        self::assertSame(401, $this->mcp($token)->status());
        self::assertSame('invalid_grant', $this->refresh($id, Data::str($t, 'refresh_token'))['error']);
        self::assertSame(200, $this->mcp($raw)->status());
    }

    public function testMissingPermissionTellsTheAppWhatToAskFor(): void
    {
        $t = $this->connect($this->register(), ['content:read']);
        $r = $this->mcp(Data::str($t, 'access_token'), 'tools/call', ['name' => 'content_create', 'arguments' => (object) []]);
        self::assertSame(403, $r->status(), $r->body());
        self::assertStringContainsString('error="insufficient_scope"', $r->header('WWW-Authenticate'));
        self::assertStringContainsString('scope="content:read content:write"', $r->header('WWW-Authenticate'));
    }

    public function testDenyGoesBackWithoutCreatingAnything(): void
    {
        $id = $this->register();
        $before = self::db()->int('SELECT COUNT(*) FROM {agents}');
        $this->b->login();
        $this->ask($id, []);
        $to = $this->decide([], 'recusar');
        self::assertStringStartsWith(self::BACK . '?error=access_denied', $to);
        self::assertStringContainsString('state=abc', $to);
        self::assertSame($before, self::db()->int('SELECT COUNT(*) FROM {agents}'));
    }

    public function testOnlyWhoManagesAccessCanAuthorizeAndOnlyFromThePanel(): void
    {
        self::$site->get(Users::class)->create('vera@example.com', 'Vera', Site::PASSWORD, 'viewer', 'pt-BR');
        $id = $this->register();
        $this->b->login('vera@example.com');
        self::assertSame(403, $this->ask($id, [])->status());

        $b = $this->b = new Browser(self::$site);
        $b->login();
        $this->ask($id, []);
        $url = $b->url;
        self::assertSame(419, $b->post($url, ['_csrf' => 'x', 'decisao' => 'autorizar', 'scopes' => ['content:read']])->status());
        self::assertSame(403, $b->send('POST', $url, ['decisao' => 'autorizar'], ['Sec-Fetch-Site' => 'cross-site'])->status());
        self::assertSame(403, $b->get($url, ['Sec-Fetch-Dest' => 'iframe', 'Sec-Fetch-Mode' => 'navigate'])->status());
        self::assertSame(410, $b->get('/painel/autorizar?p=adulterado')->status());
        Clock::freeze(Clock::sql('+2 hours'));
        $b->login()->get($url);
        self::assertSame(410, $b->status());
    }

    public function testDemotedOwnerLosesTheAgents(): void
    {
        $users = self::$site->get(Users::class);
        $u = $users->create('caio@example.com', 'Caio', Site::PASSWORD, 'admin', 'pt-BR');
        $id = $this->register();
        $this->b->login('caio@example.com');
        $this->ask($id, []);
        parse_str((string) parse_url($this->decide(['content:read']), PHP_URL_QUERY), $q);
        $t = $this->exchange($id, Data::toStr($q['code'] ?? ''));
        self::assertSame(200, $this->mcp(Data::str($t, 'access_token'))->status());
        self::db()->update('users', ['role' => 'viewer'], ['id' => $u->id]);
        self::assertSame(401, $this->mcp(Data::str($t, 'access_token'))->status());
        self::assertSame('invalid_grant', $this->refresh($id, Data::str($t, 'refresh_token'))['error']);
    }

    public function testUnusedClientsDisappearAndRegistrationIsLimited(): void
    {
        $unused = $this->register();
        $used = $this->register();
        $this->connect($used);
        Clock::freeze(Clock::sql('+25 hours'));
        self::$site->get(Clients::class)->daily();
        $left = self::db()->column('SELECT client_id FROM {oauth_clients}');
        self::assertNotContains($unused, $left);
        self::assertContains($used, $left);
        Clock::freeze(Clock::sql('+91 days'));
        self::$site->get(Clients::class)->daily();
        self::assertNotContains($used, self::db()->column('SELECT client_id FROM {oauth_clients}'));

        $codes = [];
        for ($i = 0; $i < 21; ++$i) {
            $codes[] = $this->b->json('/oauth/register', ['redirect_uris' => [self::BACK], 'token_endpoint_auth_method' => 'none'])->status();
        }
        self::assertSame(429, end($codes));
    }

    public function testInAFolderThereIsOnlyToken(): void
    {
        $file = self::$site->paths->config();
        $values = (Config::load($file) ?? self::fail('sem config'))->all();
        try {
            Config::write($file, ['url' => 'https://casa.example/site'] + $values);
            $this->b->base = 'https://casa.example/site';
            $r = $this->mcp('');
            self::assertSame(401, $r->status());
            self::assertSame('Bearer', $r->header('WWW-Authenticate'));
            foreach (['/.well-known/oauth-protected-resource', '/.well-known/oauth-authorization-server', '/oauth/authorize'] as $p) {
                self::assertSame(404, $this->b->get($p)->status(), $p);
            }
        } finally {
            Config::write($file, $values);
        }
    }

    // Passos de um aplicativo

    /** @param array<string, mixed> $m */
    private function register(array $m = []): string
    {
        $r = $this->b->json('/oauth/register', $m + ['client_name' => 'Meu Assistente', 'redirect_uris' => [self::BACK], 'token_endpoint_auth_method' => 'none']);
        self::assertSame(201, $r->status(), $r->body());

        return Data::str($r->data(), 'client_id');
    }

    /** @param array<string, string> $change */
    private function ask(string $client, array $change, bool $follow = true): Browser
    {
        $q = $change + ['response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::BACK, 'state' => 'abc', 'scope' => 'content:read content:write', 'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', self::VERIFIER, true)), '+/', '-_'), '='), 'code_challenge_method' => 'S256', 'resource' => 'https://casa.example/mcp'];
        $this->b->get('/oauth/authorize?' . http_build_query($q), ['Sec-Fetch-Site' => 'cross-site'], false);

        return $follow ? $this->follow() : $this->b;
    }

    /** Segue a página intermediária, como o navegador faria. */
    private function follow(): Browser
    {
        self::assertSame(1, preg_match('/http-equiv="refresh" content="0;url=([^"]+)"/', $this->b->body(), $m), $this->b->text());

        return $this->b->get(html_entity_decode($m[1]));
    }

    /** @param list<string> $scopes */
    private function decide(array $scopes, string $decision = 'autorizar'): string
    {
        $this->b->post($this->b->url, ['decisao' => $decision, 'scopes' => $scopes]);
        self::assertSame(200, $this->b->status(), $this->b->text());
        self::assertSame(1, preg_match('/http-equiv="refresh" content="0;url=([^"]+)"/', $this->b->body(), $m), $this->b->text());

        return html_entity_decode($m[1], ENT_QUOTES);
    }

    private function hidden(string $name): string
    {
        return preg_match('/name="' . $name . '" value="([^"]*)"/', $this->b->body(), $m) === 1 ? html_entity_decode($m[1]) : '';
    }

    /** @param list<string> $scopes */
    private function code(string $client, array $scopes = ['content:read', 'content:write']): string
    {
        if ($this->b->cookies === []) {
            $this->b->login();
        }
        $this->ask($client, []);
        parse_str((string) parse_url($this->decide($scopes), PHP_URL_QUERY), $q);

        return Data::toStr($q['code'] ?? '');
    }

    /**
     * @param array<string, string> $change
     *
     * @return array<string, mixed>
     */
    private function exchange(string $client, string $code, array $change = []): array
    {
        return $this->b->send('POST', '/oauth/token', $change + ['grant_type' => 'authorization_code', 'client_id' => $client, 'code' => $code, 'redirect_uri' => self::BACK, 'code_verifier' => self::VERIFIER], ['Sec-Fetch-Site' => 'cross-site'])->data();
    }

    /**
     * @param list<string> $scopes
     *
     * @return array<string, mixed>
     */
    private function connect(string $client, array $scopes = ['content:read', 'content:write']): array
    {
        return $this->exchange($client, $this->code($client, $scopes));
    }

    /**
     * Com a sessão que já está aberta.
     *
     * @param list<string> $scopes
     *
     * @return array<string, mixed>
     */
    private function grant(string $client, array $scopes): array
    {
        $this->ask($client, ['scope' => implode(' ', $scopes)]);
        parse_str((string) parse_url($this->decide($scopes), PHP_URL_QUERY), $q);

        return $this->exchange($client, Data::toStr($q['code'] ?? ''));
    }

    /**
     * @param array<string, string> $change
     *
     * @return array<string, mixed>
     */
    private function refresh(string $client, string $token, array $change = []): array
    {
        return $this->b->send('POST', '/oauth/token', $change + ['grant_type' => 'refresh_token', 'refresh_token' => $token, 'client_id' => $client])->data();
    }

    /** @param array<string, mixed> $params */
    private function mcp(string $token, string $method = 'tools/list', array $params = []): Browser
    {
        $b = new Browser(self::$site);
        $b->ip = $this->b->ip;
        $b->base = $this->b->base;
        $this->last = $b;

        return $b->json('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params], ['MCP-Protocol-Version' => '2025-11-25'] + ($token === '' ? [] : ['Authorization' => 'Bearer ' . $token]));
    }

    private Browser $last;

    /** @return array<string, mixed> */
    private function rpc(): array
    {
        $body = $this->last->body();

        return Json::map(preg_match('/^data: (.+)$/m', $body, $m) === 1 ? $m[1] : $body);
    }

    /** Conta com verificação em duas etapas, já dentro do painel. */
    private function with2fa(): \AgentPress\Users\User
    {
        $users = self::$site->get(Users::class);
        $email = 'duas' . self::$ip . '@example.com';
        $u = $users->create($email, 'Duas Etapas', Site::PASSWORD, 'admin', 'pt-BR');
        $secret = Totp::secret();
        $recovery = $users->enable2fa($u, $secret, Totp::code($secret, intdiv(Clock::now()->getTimestamp(), 30))) ?? self::fail('2FA não ligou.');
        $this->b = new Browser(self::$site);
        $this->b->ip = '198.18.2.' . self::$ip;
        $this->b->login($email);
        $this->b->post('/painel/codigo', ['code' => $recovery[0]]);
        self::assertSame(200, $this->b->status(), $this->b->text());

        return $users->find($u->id) ?? self::fail();
    }

    /** Assunto, texto e link dos avisos com este assunto. */
    private function mails(string $subject): string
    {
        $out = '';
        foreach (self::$site->get(Db::class)->column("SELECT payload FROM {jobs} WHERE type = 'mail.send'") as $p) {
            $m = Json::map($p);
            if (str_contains(Data::str($m, 'subject'), $subject)) {
                $out .= Data::str($m, 'subject') . "\n" . Data::str($m, 'body') . "\n" . Data::str($m, 'link') . "\n";
            }
        }
        self::assertNotSame('', $out, 'Nenhum aviso com o assunto ' . $subject);

        return $out;
    }
}
