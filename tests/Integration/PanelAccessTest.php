<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Kernel\Config;
use AgentPress\Security\Totp;
use AgentPress\Support\Clock;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;
use PHPUnit\Framework\Attributes\Group;

final class PanelAccessTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        self::db()->exec('DELETE FROM {rate_limits}');
        self::db()->exec('DELETE FROM {sessions}');
    }

    public function testLoginAndLogout(): void
    {
        $b = new Browser(self::$site);
        self::assertStringContainsString('/painel/entrar', $b->get('/painel')->url);
        self::assertSame(401, $b->post('/painel/entrar', ['email' => 'rita@example.com', 'password' => 'errada errada'])->status());
        $b->login();
        self::assertSame(200, $b->status());
        self::assertStringContainsString('Visão geral', $b->text());
        $b->post('/painel/sair');
        self::assertStringContainsString('/painel/entrar', $b->get('/painel')->url);
    }

    public function testChangingThePasswordClosesOtherSessions(): void
    {
        $a = (new Browser(self::$site))->login();
        $b = (new Browser(self::$site))->login();
        $new = 'outra senha comprida 7';
        $a->get('/painel/conta')->post('/painel/conta/senha', ['current' => Site::PASSWORD, 'password' => $new, 'password2' => $new]);
        self::assertStringContainsString('/painel/conta', $a->url);
        self::assertSame(200, $a->get('/painel')->status());
        self::assertStringContainsString('/painel/entrar', $b->get('/painel')->url, 'a outra sessão deve cair');
        $a->get('/painel/conta')->post('/painel/conta/senha', ['current' => $new, 'password' => Site::PASSWORD, 'password2' => Site::PASSWORD]);
        self::assertStringContainsString('ok=password', $a->url);
    }

    public function testTooManyAttemptsAreBlocked(): void
    {
        self::sameWindow();
        $b = new Browser(self::$site);
        for ($i = 0; $i < 8; ++$i) {
            $b->get('/painel/entrar')->post('/painel/entrar', ['email' => 'rita@example.com', 'password' => 'chute numero ' . $i]);
        }
        self::assertSame(429, $b->login()->status(), 'mesmo a senha certa espera');
        Clock::freeze(Clock::sql('+16 minutes'));
        self::assertSame(200, $b->login()->status());
    }

    public function testPanelRefusesFramesScriptsAndPlainHttp(): void
    {
        $b = (new Browser(self::$site))->login();
        self::assertSame(403, $b->get('/painel', ['Sec-Fetch-Dest' => 'iframe'])->status());
        self::assertSame(403, $b->get('/painel', ['Sec-Fetch-Dest' => 'empty', 'Sec-Fetch-Mode' => 'cors'])->status());
        self::assertSame(200, $b->get('/painel')->status());
        self::assertSame('DENY', $b->header('X-Frame-Options'));
        $csp = $b->header('Content-Security-Policy');
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertStringContainsString("script-src 'self'", $csp);
        self::assertStringNotContainsString('unsafe', $csp);
        self::assertDoesNotMatchRegularExpression('/<script(?![^>]+src=)/', $b->body(), 'nenhum script embutido');
        self::assertDoesNotMatchRegularExpression('/ on[a-z]+=|style="/', $b->body());

        $plain = new Browser(self::$site);
        $plain->base = 'http://casa.example';
        $plain->get('/painel/entrar', [], false);
        self::assertSame('https://casa.example/painel/entrar', $plain->header('Location'));
        self::assertSame(403, $plain->json('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'ping'])->status());
    }

    public function testFormsNeedTheirToken(): void
    {
        $b = (new Browser(self::$site))->login();
        self::assertSame(419, $b->post('/painel/agentes/pausar', ['_csrf' => 'errado'])->status());
        $other = (new Browser(self::$site))->login();
        self::assertSame(419, $b->post('/painel/agentes/pausar', ['_csrf' => $other->csrf()])->status(), 'o token de outra sessão não serve');
        self::assertSame(403, $b->get('/painel')->post('/painel/agentes/pausar', [], ['Sec-Fetch-Site' => 'cross-site'])->status());
    }

    public function testRolesLimitWhatEachPersonCanDo(): void
    {
        $u = self::$site->get(Users::class)->create('leo@example.com', 'Leo', Site::PASSWORD, 'viewer', 'en');
        $b = (new Browser(self::$site))->login('leo@example.com');
        self::assertStringContainsString('Overview', $b->text(), 'cada pessoa vê no próprio idioma');
        self::assertSame(403, $b->get('/painel/agentes/novo')->status());
        self::assertSame(403, $b->get('/painel')->post('/painel/agentes/pausar')->status());
        self::$site->get(Users::class)->setStatus($u, 'suspended', self::$site->actor());
        self::assertStringContainsString('/painel/entrar', $b->get('/painel')->url);
    }

    public function testTwoStepVerificationAndRecoveryCodes(): void
    {
        $b = (new Browser(self::$site))->login();
        $b->get('/painel/conta/2fa');
        self::assertSame(200, $b->status());
        self::assertSame(1, preg_match('/<code[^>]*>([A-Z2-7 ]{32,})</', $b->body(), $m), 'segredo para digitar');
        $secret = str_replace(' ', '', $m[1]);
        $step = intdiv(Clock::now()->getTimestamp(), 30);
        $b->post('/painel/conta/2fa', ['code' => Totp::code($secret, $step)]);
        self::assertSame(200, $b->status());
        self::assertGreaterThanOrEqual(8, preg_match_all('/<li[^>]*>(?:<code[^>]*>)?([a-z0-9]{4,}-[a-z0-9-]{4,})</i', $b->body(), $codes));
        $code = $codes[1][0];

        $c = (new Browser(self::$site))->login();
        self::assertStringContainsString('/painel/codigo', $c->url);
        self::assertStringContainsString('/painel/entrar', (clone $c)->get('/painel')->url, 'só a senha não abre o painel');
        self::assertSame(401, $c->get('/painel/codigo')->post('/painel/codigo', ['code' => Totp::code($secret, $step)])->status(), 'código já usado não vale de novo');
        $c->get('/painel/codigo')->post('/painel/codigo', ['code' => Totp::code($secret, $step + 1)]);
        self::assertStringContainsString('Visão geral', $c->text());

        $d = (new Browser(self::$site))->login()->post('/painel/codigo', ['code' => $code]);
        self::assertStringContainsString('Visão geral', $d->text());
        $e = (new Browser(self::$site))->login()->post('/painel/codigo', ['code' => $code]);
        self::assertSame(401, $e->status(), 'código de recuperação entra uma vez só');
    }

    public function testOwnerRecoversAccessWithoutEmail(): void
    {
        $b = new Browser(self::$site);
        self::assertFileDoesNotExist(self::$site->paths->data . '/RECUPERAR');
        file_put_contents(self::$site->paths->data . '/RECUPERAR', "rita@example.com\n");
        self::assertStringContainsString('Arquivo encontrado', $b->get('/painel/esqueci')->text());
        $link = trim((string) file_get_contents(self::$site->paths->data . '/RECUPERAR'));
        self::assertStringStartsWith('https://casa.example/painel/redefinir/', $link);
        self::assertStringNotContainsString($link, $b->body(), 'o link só pode ser lido na hospedagem');
        $path = (string) parse_url($link, PHP_URL_PATH);
        $b->get($path)->post($path, ['password' => Site::PASSWORD, 'password2' => Site::PASSWORD]);
        self::assertFileDoesNotExist(self::$site->paths->data . '/RECUPERAR');
        $b->login();
        self::assertStringContainsString('Visão geral', $b->text(), 'sem o segundo fator, que foi desligado');
        self::assertNotSame(200, $b->get($path)->post($path, ['password' => 'mais uma senha 123', 'password2' => 'mais uma senha 123'])->status() === 200 && str_contains($b->text(), 'Senha trocada') ? 200 : 0);
    }

    public function testResetByEmail(): void
    {
        $b = new Browser(self::$site);
        self::db()->exec("DELETE FROM {jobs} WHERE type = 'mail.send'");
        $known = $b->get('/painel/esqueci')->post('/painel/esqueci', ['email' => 'rita@example.com'])->text();
        $unknown = $b->get('/painel/esqueci')->post('/painel/esqueci', ['email' => 'ninguem@example.com'])->text();
        self::assertSame($known, $unknown, 'a resposta não revela se a conta existe');
        self::assertSame(1, self::db()->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send'"));
        $payload = \AgentPress\Support\Json::map(self::db()->value("SELECT payload FROM {jobs} WHERE type = 'mail.send'"));
        self::assertIsString($payload['link']);
        self::assertStringStartsWith('https://casa.example/painel/redefinir/', $payload['link']);
        Clock::freeze(Clock::sql('+61 minutes'));
        self::assertStringContainsString('expirou', $b->get((string) parse_url($payload['link'], PHP_URL_PATH))->text());
    }

    public function testUnexpectedErrorShowsACodeFoundInTheLog(): void
    {
        $config = self::$site->paths->config();
        $good = (string) file_get_contents($config);
        $values = require $config;
        self::assertIsArray($values);
        try {
            $values['banco']['porta'] = 1;
            Config::write($config, $values);
            $b = (new Browser(self::$site))->get('/painel');
            self::assertSame(503, $b->status());
            self::assertSame(1, preg_match('/\b([0-9A-F]{8})\b/', $b->text(), $m));
            $log = implode('', array_map(static fn (string $f): string => (string) file_get_contents($f), glob(self::$site->paths->storage('logs') . '/*') ?: []));
            self::assertStringContainsString($m[1], $log);
            self::assertStringNotContainsString('raiz', $b->body() . $log, 'a senha do banco não aparece');
        } finally {
            file_put_contents($config, $good);
            opcache_get_status(false) === false ?: opcache_invalidate($config, true);
        }
    }

    public function testEmergencyFilesWorkWithoutTheDatabase(): void
    {
        $config = self::$site->paths->config();
        $good = (string) file_get_contents($config);
        $values = require $config;
        self::assertIsArray($values);
        $values['banco']['porta'] = 1;
        $b = new Browser(self::$site);
        try {
            Config::write($config, $values);
            file_put_contents(self::$site->paths->data . '/PAUSE', '');
            file_put_contents(self::$site->paths->data . '/SAFE_MODE', '');
            $b->json('/mcp', ['jsonrpc' => '2.0', 'id' => 7, 'method' => 'tools/list'], ['Authorization' => 'Bearer agp_x']);
            self::assertSame(503, $b->status());
            self::assertStringContainsString('agents_paused', $b->body());
            self::assertSame(7, $b->data()['id']);
            $k = new \AgentPress\Kernel\Kernel(self::$site->paths);
            self::assertTrue(\AgentPress\Kernel\Kernel::service($k->container(), \AgentPress\Kernel\Emergency::class)->safeMode());
        } finally {
            file_put_contents($config, $good);
            @unlink(self::$site->paths->data . '/PAUSE');
            @unlink(self::$site->paths->data . '/SAFE_MODE');
        }
    }

    public function testANewBrowserIsReportedWithTheLinkToCloseSessions(): void
    {
        $count = static fn (): int => self::db()->int("SELECT COUNT(*) FROM {jobs} WHERE type = 'mail.send' AND payload LIKE '%Novo acesso ao painel%'");
        $b = (new Browser(self::$site))->login();
        $before = $count();
        $b->post('/painel/sair');
        $b->login();
        self::assertSame($before, $count(), 'o mesmo navegador não gera aviso');
        (new Browser(self::$site))->login();
        self::assertSame($before + 1, $count());
        $m = \AgentPress\Support\Json::map(self::db()->value("SELECT payload FROM {jobs} WHERE type = 'mail.send' AND payload LIKE '%Novo acesso ao painel%' ORDER BY id DESC LIMIT 1"));
        self::assertSame('https://casa.example/painel/conta', $m['link']);
        self::assertSame('Encerrar sessões', $m['link_label']);
    }

    public function testWrongPasswordsFromOutsideDoNotLockTheOwnersBrowser(): void
    {
        self::sameWindow();
        self::$site->get(Users::class)->create('dora@example.com', 'Dora', Site::PASSWORD, 'admin', 'pt-BR');
        $dora = (new Browser(self::$site))->login('dora@example.com');
        $dora->post('/painel/sair');
        $out = new Browser(self::$site);
        $out->ip = '198.18.5.5';
        for ($i = 0; $i < 9; ++$i) {
            $out->login('dora@example.com', 'errada errada');
        }
        self::assertSame(429, $out->login('dora@example.com')->status());
        self::assertSame(200, $dora->login('dora@example.com')->status());
        self::assertStringContainsString('Sair', $dora->text());
    }

    public function testChangingThePasswordInsideASessionIsAlsoLimited(): void
    {
        self::sameWindow();
        self::$site->get(Users::class)->create('edu@example.com', 'Edu', Site::PASSWORD, 'admin', 'pt-BR');
        $b = (new Browser(self::$site))->login('edu@example.com')->get('/painel/conta');
        for ($i = 0; $i < 7; ++$i) {
            $b->post('/painel/conta/senha', ['current' => 'tentativa ' . $i, 'password' => 'outra senha longa', 'password2' => 'outra senha longa']);
        }
        self::assertSame(429, $b->status());
    }

    #[Group('relogio')]
    public function testUnknownAccountTakesAsLongAsAKnownOne(): void
    {
        $users = self::$site->get(Users::class);
        $u = $users->byEmail('rita@example.com');
        $best = ['known' => PHP_INT_MAX, 'unknown' => PHP_INT_MAX];
        // O menor de vários tempos intercalados tira quase todo o ruído. Com a máquina cheia o tempo todo não basta: daí o grupo.
        for ($i = 0; $i < 12; ++$i) {
            foreach (['known' => $u, 'unknown' => null] as $k => $who) {
                $start = hrtime(true);
                $users->checkPassword($who, 'errada');
                $best[$k] = min($best[$k], hrtime(true) - $start);
            }
        }
        self::assertEqualsWithDelta(1.0, $best['unknown'] / $best['known'], 0.35);
    }
}
