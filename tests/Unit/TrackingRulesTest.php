<?php

declare(strict_types=1);

namespace AgentPress\Tests\Unit;

use AgentPress\Support\Json;
use AgentPress\Support\Query;
use AgentPress\Tracking\Markers;
use AgentPress\Tracking\TrackingRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Quando um evento sai e o que ele pode levar. O resto da conferência está em TrackingTest, pela ferramenta. */
final class TrackingRulesTest extends TestCase
{
    private const ADS = ['id' => 'anuncios', 'provider' => 'google_ads', 'config' => ['measurement_id' => 'AW-123456789']];

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function wrong(): iterable
    {
        $event = static fn (array $e): array => ['events' => [$e + ['name' => 'a']]] + self::ADS;
        yield 'gatilho que não existe' => [$event(['on' => 'hover']), 'events.0.on'];
        yield 'clique sem dizer em quê' => [$event(['on' => 'click']), 'events.0.selector'];
        foreach (['', '[data-cta', 'a[href="x]', '#planos >', '> a', 'a {}', 'a:not()', 'a)', "a\nb", '<b>', 'a::before', str_repeat('a', 201)] as $s) {
            yield 'clique em ' . mb_substr($s, 0, 12) => [$event(['on' => 'click', 'selector' => $s]), 'events.0.selector'];
        }
        foreach (['nada' => null, 'vazio' => [], 'zero' => [0], 'além do fim' => [101], 'texto' => ['50'], 'meio' => [12.5], 'demais' => range(1, 11)] as $k => $d) {
            yield 'rolagem com ' . $k => [$event(['on' => 'scroll', 'depths' => $d]), 'events.0.depths'];
        }
        yield 'formulário com outro nome' => [$event(['on' => 'form_submit', 'form' => '#contato']), 'events.0.form'];
        yield 'campo de outro gatilho' => [$event(['on' => 'form_submit', 'selector' => 'a']), 'events.0.selector'];
        yield 'uma vez como texto' => [$event(['once' => 'sim']), 'events.0.once'];
        foreach (['{attr:value}', '{attr:data-}', '{query:email}', '{query:}', '{field:email}', '{error}', '{ path }', '{{Page URL}}', 'a {PATH}'] as $m) {
            yield 'marcador ' . $m => [$event(['on' => 'click', 'selector' => 'a', 'params' => ['x' => $m]]), 'events.0.params'];
        }
        yield 'marcador por dentro' => [$event(['params' => ['itens' => [['nome' => '{query:email}']]]]), 'events.0.params'];
        yield 'marcador que nunca tem valor ali' => [$event(['params' => ['x' => '{depth}']]), 'events.0.params'];
        yield 'atributo sem clique' => [$event(['on' => 'form_submit', 'params' => ['x' => '{attr:data-cta}']]), 'events.0.params'];
        foreach (['com endereço' => ['https://exemplo.com'], 'com curinga' => ['*.exemplo.com'], 'em texto' => 'exemplo.com', 'demais' => array_map(static fn (int $n): string => "a$n.example.com", range(1, 11))] as $k => $d) {
            yield 'domínio ligado ' . $k => [['config' => ['measurement_id' => 'AW-123456789', 'linker_domains' => $d]] + self::ADS, 'config.linker_domains'];
        }
        $custom = static fn (string $url, array $origins = []): array => ['id' => 'x', 'provider' => 'custom', 'config' => ['name' => 'Empresa', 'script_url' => $url, 'origins' => $origins]];
        foreach (['https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234', 'https://WWW.GoogleTagManager.com/gtag/js?id=G-ABC1234567', 'https://dados.example.com/gtm.js?id=GTM-ABC1234', 'https://dados.example.com/carregar?x=1&id=GTM-ABC1234'] as $n => $url) {
            yield "Tag Manager por fora $n" => [$custom($url), 'config.script_url'];
            yield "Tag Manager no lugar do Plausible $n" => [['id' => 'x', 'provider' => 'plausible', 'config' => ['script_url' => $url]], 'config.script_url'];
        }
        yield 'Tag Manager chamado por outro script' => [$custom('https://medidor.example.com/a.js', ['script' => ['https://*.googletagmanager.com']]), 'config.origins.script'];
        yield 'página com senha em texto' => [['password_pages' => 'sim'] + self::ADS, 'password_pages'];
        $tag = static fn (array $e): array => ['id' => 'visitas', 'provider' => 'google_tag', 'config' => ['measurement_id' => 'GT-ABC1234'], 'events' => $e];
        yield 'evento para o nome da tag' => [$tag([['on' => 'custom', 'name' => 'lp_view']]), 'config.measurement_id'];
        yield 'evento que repete o nome da tag' => [$tag([['name' => 'lp_view', 'params' => ['send_to' => ['GT-ABC1234']]]]), 'config.measurement_id'];
        yield 'um evento com destino e outro sem' => [$tag([['name' => 'a', 'params' => ['send_to' => 'G-ABC1234567']], ['name' => 'b']]), 'config.measurement_id'];
        yield 'domínio ligado em quem não é do Google' => [['id' => 'meta', 'provider' => 'meta_pixel', 'config' => ['pixel_id' => '123456789012345', 'linker_domains' => ['exemplo.com']]], 'config.linker_domains'];
    }

    /** @param array<string, mixed> $item */
    #[DataProvider('wrong')]
    public function testWhatIsWrongIsPointedOut(array $item, string $field): void
    {
        [$items, $problems] = TrackingRules::read([$item], 'casa.example', ['cupom']);
        self::assertSame([], $items);
        self::assertSame(['integrations.tracking.0.' . $field], array_values(array_unique(array_column($problems, 'field'))), Json::encode($problems));
    }

    public function testSelectorsPeopleReallyUse(): void
    {
        foreach (['a', '[data-cta]', '#planos a', '.cartao > a.botao', 'a[href^="https://loja.example.com/?a=1&b={x}"]', "button:not([type='submit']), summary", 'li:nth-child(2n + 1) a', '.sm\\:oculto a', '[aria-label="Ação > ver"]'] as $s) {
            [$items, $problems] = TrackingRules::read([['events' => [['on' => 'click', 'name' => 'a', 'selector' => $s]]] + self::ADS], 'casa.example');
            self::assertSame([], $problems, $s);
            self::assertSame($s, $items[0]['events'][0]['selector'] ?? null);
        }
    }

    public function testMarkersThatWork(): void
    {
        foreach (['click' => ['{path}', 'em {attr:data-cta} de {query:utm_source}', '{query:cupom}', '{query:fbclid}'], 'scroll' => ['{depth}%'], 'form_start' => ['{form}'], 'custom' => ['{path}'], 'pageview' => ['{query:utm_id}', '{"json": 1}', '{}', '{ 10 }', 'a { b']] as $on => $list) {
            self::assertSame('', Markers::problem(['x' => $list, 'y' => ['z' => $list], 'n' => 1], $on, ['cupom']), $on);
        }
        self::assertSame(['a' => 'x', 'c' => [2]], Markers::current(['a' => 'x', 'b' => 'de {query:plano}', 'c' => ['{query:plano}', 2]], ['cupom']));
    }

    public function testPersonalNamesNeverLeaveEvenWhenListed(): void
    {
        foreach (['email', 'user_email', 'customerEmail', 'e-mail', 'Nome', 'first_name', 'telefone', 'cpf', 'access_token', 'code'] as $name) {
            self::assertSame($name, Query::personal(['oppref', $name]));
            self::assertStringContainsString('personal data', Markers::problem(['x' => "{query:$name}"], 'pageview', [$name]), $name);
            self::assertSame([], Markers::current(['x' => "{query:$name}"], [$name]), 'nem o que foi gravado antes desta regra');
        }
        self::assertSame('', Query::personal(['oppref', 'plan_name', 'coupon_code', 'mc_eid', 'aff_id', 'utm_source', 'ref', 'cupom', 'origem']));
    }

    public function testWhatIsAlreadySavedDoesNotStopTheOthers(): void
    {
        $old = ['id' => 'velho', 'provider' => 'custom', 'enabled' => true, 'category' => 'marketing', 'hosts' => ['casa.example'], 'routes' => ['/*'], 'config' => ['name' => 'Google', 'script_url' => 'https://www.googletagmanager.com/gtm.js?id=GTM-ABC1234'], 'events' => []];
        [$items, $problems] = TrackingRules::read([array_reverse($old), self::ADS], 'casa.example', [], [$old]);
        self::assertSame([], $problems);
        self::assertSame([$old, 'anuncios'], [$items[0], $items[1]['id']]);
        [, $problems] = TrackingRules::read([['enabled' => false] + $old], 'casa.example', [], [$old]);
        self::assertSame(['integrations.tracking.0.config.script_url'], array_column($problems, 'field'), 'mudado, passa pela regra de hoje');
    }

    /** O Google descarta o evento enviado a GT-, mas conta as visitas, e entrega o que diz outro destino. */
    public function testTheNameOfTheTagServesWhereGoogleListensToIt(): void
    {
        $tag = ['id' => 'visitas', 'provider' => 'google_tag', 'config' => ['measurement_id' => 'GT-ABC1234']];
        foreach (['só visitas' => [], 'destino próprio' => [['name' => 'a', 'params' => ['send_to' => 'G-ABC1234567']]], 'um dos destinos recebe' => [['name' => 'a', 'params' => ['send_to' => ['GT-ABC1234', 'G-ABC1234567']]]]] as $k => $events) {
            [$items, $problems] = TrackingRules::read([['events' => $events] + $tag], 'casa.example');
            self::assertSame([[], 1], [$problems, count($items)], $k);
        }
        [, $problems] = TrackingRules::read([['config' => ['measurement_id' => 'G-ABC1234567'], 'events' => [['name' => 'a']]] + $tag], 'casa.example');
        self::assertSame([], $problems);
    }

    public function testAnItemFromBeforeStaysTheSame(): void
    {
        [$items, $problems] = TrackingRules::read([self::ADS + ['events' => [['name' => 'conversion', 'routes' => ['/obrigado*'], 'params' => ['value' => 10.5]]]]], 'casa.example');
        self::assertSame([], $problems);
        self::assertSame([['on' => 'pageview', 'routes' => ['/obrigado*'], 'name' => 'conversion', 'params' => ['value' => 10.5]]], $items[0]['events']);
        self::assertSame(['measurement_id' => 'AW-123456789'], $items[0]['config']);
    }
}
