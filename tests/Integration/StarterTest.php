<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Tests\Browser;
use AgentPress\Tests\Site;
use AgentPress\Theme\Starter;
use AgentPress\Theme\Themes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Um site novo já nasce apresentável, em qualquer ponto de partida e idioma. */
final class StarterTest extends TestCase
{
    /** @return iterable<string, array{string, string, string}> */
    public static function starters(): iterable
    {
        yield 'serra' => ['serra', 'pt-BR', '/contato'];
        yield 'litoral' => ['litoral', 'en', '/contact'];
        yield 'neutro' => ['neutro', 'pt-BR', '/contato'];
    }

    #[DataProvider('starters')]
    public function testNewSiteIsPresentable(string $starter, string $locale, string $contact): void
    {
        $site = Site::create(['site' => ['starter' => $starter, 'locale' => $locale]]);
        try {
            self::assertStringContainsStringIgnoringCase($starter, (string) $site->get(Themes::class)->current()['name']);
            foreach (Themes::measure($site->get(Themes::class)->current()) as $m) {
                self::assertGreaterThanOrEqual(4.5, $m['contrast'], $m['color'] . ' / ' . $m['against']);
            }
            $b = new Browser($site);
            self::assertSame(200, $b->get('/')->status());
            self::assertStringContainsString('<h1', $b->body());
            self::assertStringContainsString('href="' . $contact . '/"', $b->body());
            self::assertSame(200, $b->get($contact)->status());
            self::assertStringContainsString('rita@example.com', $b->text());
            self::assertSame(200, $b->get($locale === 'en' ? '/privacy' : '/privacidade')->status());
            self::assertStringContainsString('Casa Aroeira Ltda', $b->text());
            // Repetir a instalação depois de uma falha não duplica o site.
            $site->get(Starter::class)->apply($starter);
            self::assertSame(1, $site->get(\AgentPress\Database\Db::class)->int('SELECT COUNT(*) FROM {changesets}'));
        } finally {
            $site->destroy();
        }
    }
}
