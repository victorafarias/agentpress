<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Forms\Handoff;
use AgentPress\Support\Query;
use AgentPress\Support\VisitCookies;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** O que uma visita traz e pode seguir viagem: parâmetros, cookies de atribuição e o que um envio deixa para a página seguinte. */
final class VisitDataTest extends TestCase
{
    public function testMapWritesTheParametersOfTheVisitInsideAnother(): void
    {
        self::assertSame('referrer=oppref%3DXYZ', Query::mapped('?oppref=XYZ&x=1', ['referrer' => 'oppref={oppref}']));
        // Escrito uma vez só, com tudo que poderia abrir outro parâmetro.
        self::assertSame('referrer=oppref%3Da%26b%3D1%26de%3Dinsta%20bio', Query::mapped('oppref=a%26b%3D1&utm_source=insta+bio', ['referrer' => 'oppref={oppref}&de={utm_source}']));
        self::assertSame('b=2', Query::mapped('v=2', ['a' => '{falta}-{v}', 'b' => '{v}']), 'faltou um valor, o parâmetro não vai');
        self::assertSame('', Query::mapped('previa=abc', ['a' => '{previa}']), 'a chave de uma prévia nunca segue');
        self::assertSame('https://loja.example/app?id=br&referrer=oppref%3DX#topo', Query::add('https://loja.example/app?id=br#topo', 'referrer=oppref%3DX&id=outro'), 'o destino manda no que já define');
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function badMaps(): iterable
    {
        yield 'sem espaço' => [['a' => 'fixo']];
        yield 'espaço errado' => [['a' => '{b} e {c d}']];
        yield 'chave solta' => [['a' => '{b} {']];
        yield 'cookie' => [['a' => '{cookie:_fbc}']];
        yield 'prévia' => [['a' => '{previa}']];
        yield 'nome ruim' => [['a b' => '{b}']];
        yield 'duas linhas' => [['a' => "{b}\r\nX: 1"]];
        yield 'não é texto' => [['a' => ['{b}']]];
        yield 'muitos' => [array_fill_keys(array_map(static fn (int $i): string => "p$i", range(1, 11)), '{b}')];
    }

    /** @param array<string, mixed> $map */
    #[DataProvider('badMaps')]
    public function testMapIsCheckedBeforeItIsSaved(array $map): void
    {
        self::assertNotSame('', Query::wrongMap($map));
    }

    public function testOnlyAttributionCookiesCanLeave(): void
    {
        foreach (['_fbc', '_fbp', '_ga', '_gcl_aw', '_ttp', 'casa_gclid', 'casa_ttclid', 'casa_oppref'] as $ok) {
            self::assertSame('', VisitCookies::wrong($ok), $ok);
        }
        foreach (['ap_sessao', '__Host-ap_painel', '__Secure-x', 'PHPSESSID', 'connect.sid', 'session_id', 'auth', 'access_token', 'csrftoken', 'XSRF-TOKEN', 'wordpress_logged_in', 'jwt', 'senha', 'api-key', 'a b', 'a;b', ''] as $no) {
            self::assertNotSame('', VisitCookies::wrong($no), $no);
            self::assertSame('', VisitCookies::value([$no => 'valor'], $no), $no);
        }
        self::assertSame('fb.1.2', VisitCookies::value(['_fbc' => 'fb.1.2'], '_fbc'));
        self::assertSame('v', VisitCookies::value(['a_b' => 'v'], 'a.b'), 'o PHP troca o ponto do nome');
        self::assertSame('', VisitCookies::value(['_fbc' => ['x']], '_fbc'));
        self::assertSame('', VisitCookies::value(['_fbc' => str_repeat('x', 1001)], '_fbc'), 'cortado, ele não serviria');
    }

    public function testCookiesOfTheLinksAreReadInPairs(): void
    {
        self::assertSame([['gclid' => 'casa_gclid', '_fbp' => '_fbp'], ''], VisitCookies::pairs("gclid=casa_gclid,\n_fbp"));
        self::assertSame([], VisitCookies::pairs('x=ap_sessao')[0]);
        self::assertStringContainsString('ap_sessao', VisitCookies::pairs('x=ap_sessao')[1]);
    }

    public function testNextPageGetsOnlyWhatTheFormNames(): void
    {
        $fields = [['name' => 'email', 'type' => 'email'], ['name' => 'senha', 'type' => 'password']];
        $read = static function (array $values, string $via = 'session', string $to = '/ok', bool $remote = true) use ($fields): array {
            $problems = [];
            $out = Handoff::read(['via' => $via, 'values' => $values], $fields, $to, $remote, ['app.example'], $problems);

            return [$out, array_column($problems, 'field')];
        };
        [$out, $bad] = $read(['passo' => '{response:user.nextStep}', 'email' => '{email}']);
        self::assertSame([], $bad);
        self::assertSame(['passo' => 'verify', 'email' => 'ana@example.com'], Handoff::values(['redirect_state' => $out], ['email' => 'ana@example.com'], ['user' => ['nextStep' => 'verify', 'token' => 'abc']]));
        self::assertSame(['email' => 'ana@example.com'], Handoff::values(['redirect_state' => $out], ['email' => 'ana@example.com'], []), 'o que a API não mandou fica de fora');
        self::assertSame('email=ana%40example.com', Handoff::query(['email' => 'ana@example.com']));
        foreach ([
            [['s' => '{senha}'], 'session', '/ok'], [['t' => '{response:accessToken}'], 'session', '/ok'], [['t' => '{response:user.session.id}'], 'session', '/ok'], [['token' => '{response:id}'], 'session', '/ok'],
            [['x' => '{outro}'], 'session', '/ok'], [['x' => 'fixo {email}'], 'session', '/ok'], [['previa' => '{email}'], 'query', '/ok'], [['x' => '{email}'], 'cookie', '/ok'], [['x' => '{email}'], 'session', ''],
            [['x' => '{email}'], 'session', 'https://app.example/ok'], [['x' => '{email}'], 'query', 'https://fora.example/ok'], [[], 'session', '/ok'],
        ] as [$values, $via, $to]) {
            self::assertNotSame([], $read($values, $via, $to)[1], json_encode([$values, $via, $to]) ?: '');
        }
        self::assertSame([], $read(['x' => '{email}'], 'query', 'https://app.example/ok')[1], 'domínio que o proprietário liberou');
        self::assertSame(['redirect_state.values.x'], $read(['x' => '{response:id}'], remote: false)[1]);
    }
}
