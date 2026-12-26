<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Mcp\Outcome;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Theme\Color;
use AgentPress\Theme\Themes;

/** Cores próprias e moldura escondida em uma página, sem mudar o resto do site. */
final class PageLookTest extends IntegrationTestCase
{
    private const DARK = ['background' => '#101418', 'surface' => '#1a2026', 'text' => '#f2f4f6', 'text_soft' => '#b8c0c8', 'line' => '#3a444e', 'primary' => '#7fc8a0', 'on_primary' => '#0c1410'];

    private static function open(): string
    {
        return Data::str(self::$site->ok('changeset_open', ['title' => 'Aparência', 'reason' => 'Teste.']), 'changeset_id');
    }

    private static function code(Outcome $o): string
    {
        return Data::str($o->data, 'error.code', 'sem erro');
    }

    /** O CSS próprio da página, que é o segundo arquivo de estilo. */
    private static function css(string $html): string
    {
        self::assertSame(1, preg_match('#/media/(_estilo/[0-9a-f]+\.css)#', $html, $m));

        return (string) file_get_contents(self::$site->paths->media() . '/' . $m[1]);
    }

    public function testTwoPagesTwoSchemes(): void
    {
        $cs = self::open();
        $t = self::$site->ok('theme_update', ['changeset_id' => $cs, 'variants' => ['dark' => ['color' => self::DARK]]]);
        self::assertSame('#101418', Data::str($t, 'theme.variants.dark.color.background'));
        foreach (Data::maps($t, 'variants_contrast.dark') as $pair) {
            self::assertGreaterThanOrEqual(4.5, $pair['contrast']);
        }
        $block = [['component' => 'core/hero', 'props' => ['title' => 'Comece hoje', 'layout' => 'plain']]];
        $dark = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Comece', 'path' => '/comece', 'blocks' => $block, 'theme_variant' => 'dark', 'hide_header' => true, 'hide_footer' => true]), 'entry_id');
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Comece', 'path' => '/comece-claro', 'blocks' => $block]);
        // A prévia já mostra a página como ela vai ficar.
        $p = (new Browser(self::$site))->get(Data::str(self::$site->ok('changeset_preview', ['changeset_id' => $cs, 'path' => '/comece']), 'url'));
        self::assertStringContainsString('data-theme="dark"', $p->body());
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);

        $b = (new Browser(self::$site))->get('/comece');
        self::assertStringContainsString('<html lang="pt-BR" data-theme="dark">', $b->body());
        self::assertMatchesRegularExpression('#</a><main id="conteudo" tabindex="-1">.*</main>#s', $b->body());
        self::assertStringNotContainsString('site-topo', $b->body());
        self::assertStringNotContainsString('site-rodape', $b->body());
        self::assertStringContainsString('class="pular"', $b->body());
        $css = self::css($b->body());
        self::assertMatchesRegularExpression('/:root\[data-theme="dark"\]\{color-scheme:dark;--fundo:#101418;--superficie:#1a2026;/', $css);
        self::assertGreaterThan((int) strpos($css, ':root{'), (int) strpos($css, ':root[data-theme'), 'a variante vem depois das cores do site');
        self::assertStringContainsString('public', $b->header('Cache-Control'), 'a página com cor própria continua no cache');

        $b->get('/comece-claro');
        self::assertStringContainsString('<html lang="pt-BR">', $b->body());
        self::assertStringContainsString('site-topo', $b->body());
        self::assertStringNotContainsString('data-theme', $b->body() . self::css($b->body()));

        $e = self::$site->ok('content_get', ['entry_id' => $dark]);
        self::assertSame(['dark', true, true], [$e['theme_variant'], $e['hide_header'], $e['hide_footer']]);

        // Mudar a variante refaz a página que está em cache; apagar uma em uso é recusado.
        $cs = self::open();
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'variants' => ['dark' => ['color' => ['background' => '#000000']]]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringContainsString('--fundo:#000000', self::css($b->get('/comece')->body()));
        self::assertStringContainsString('--texto:#f2f4f6', self::css($b->body()), 'o que não foi enviado continua');
        $cs = self::open();
        $o = self::$site->call('theme_update', ['changeset_id' => $cs, 'variants' => ['dark' => null]]);
        self::assertSame('variant_in_use', self::code($o));
        self::assertSame(['/comece'], Data::strings($o->data, 'error.details.pages'));
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => $dark, 'theme_variant' => null, 'hide_header' => false]);
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'variants' => ['dark' => null]]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b->get('/comece');
        self::assertStringNotContainsString('data-theme', $b->body());
        self::assertStringContainsString('site-topo', $b->body());
        self::assertStringNotContainsString('site-rodape', $b->body(), 'só o cabeçalho voltou');
        self::$site->ok('changeset_revert', ['changeset_id' => $cs]);
        self::assertStringContainsString('data-theme="dark"', $b->get('/comece')->body());
    }

    public function testVariantsPassTheSameContrastRules(): void
    {
        $cs = self::open();
        $o = self::$site->call('theme_update', ['changeset_id' => $cs, 'variants' => ['noite' => ['color' => ['text_soft' => '#555555'] + self::DARK]]]);
        self::assertSame('low_contrast', self::code($o));
        self::assertStringContainsString('variants.noite.text_soft', Data::str($o->data, 'error.message'));
        $pair = Data::maps($o->data, 'error.details.pairs')[0];
        self::assertSame(['noite', 'text_soft'], [$pair['variant'], $pair['color']]);
        self::assertGreaterThanOrEqual(4.5, Color::contrast(Data::str($pair, 'nearest_that_passes'), '#101418'));
        self::assertGreaterThanOrEqual(4.5, Color::contrast(Data::str($pair, 'nearest_that_passes'), '#1a2026'));
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'variants' => ['noite' => ['color' => ['text_soft' => $pair['nearest_that_passes']] + self::DARK], 'quente' => ['color' => ['accent' => '#ffb199']]]]);
        // Uma cor do site que a variante não troca vale nela também: a mudança que a deixaria ilegível é recusada.
        $o = self::$site->call('theme_update', ['changeset_id' => $cs, 'color' => ['on_accent' => '#ffffff', 'accent' => '#2f5d45']]);
        self::assertSame('low_contrast', self::code($o));
        self::assertSame(['quente'], array_column(Data::maps($o->data, 'error.details.pairs'), 'variant'));
        foreach ([['Escura' => ['color' => self::DARK]], ['x' => ['shape' => ['radius' => 'none']]], ['x' => ['color' => []]], ['x' => ['color' => ['fundo' => '#000000']]], ['x' => ['color' => ['text' => 'preto']]]] as $bad) {
            self::assertSame('invalid_theme', self::code(self::$site->call('theme_update', ['changeset_id' => $cs, 'variants' => $bad])), Json::encode($bad));
        }
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }

    public function testMistakesInThePageAreExplained(): void
    {
        $cs = self::open();
        $o = self::$site->call('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'X', 'theme_variant' => 'nada']);
        self::assertSame('invalid_content', self::code($o));
        self::assertStringContainsString('Create variants with theme_update', Json::encode($o->data));
        // O rodapé leva os links de privacidade: quem o tira fica sabendo.
        $r = self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Sem rodapé', 'hide_footer' => true]);
        self::assertStringContainsString('privacy policy', Json::encode($r['warnings'] ?? null));
        self::assertStringNotContainsString('layout template', Json::encode($r));
        self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'layout', 'template' => '<header class="meu-topo">Topo</header>{{ content() }}<footer>Fim</footer>']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        // Um layout próprio que não conhece a opção continua como é, com um aviso; escondendo os dois, ele nem é usado.
        $cs = self::open();
        $r = self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Um só', 'path' => '/um-so', 'hide_header' => true]);
        self::assertStringContainsString('does not use show_header', Json::encode($r['warnings'] ?? null));
        self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Os dois', 'path' => '/os-dois', 'hide_header' => true, 'hide_footer' => true]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        self::assertStringContainsString('meu-topo', (new Browser(self::$site))->get('/um-so')->body());
        self::assertStringNotContainsString('meu-topo', (new Browser(self::$site))->get('/os-dois')->body());
        $cs = self::open();
        self::$site->ok('template_save', ['changeset_id' => $cs, 'name' => 'layout', 'reset' => true]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        $b = (new Browser(self::$site))->get('/um-so');
        self::assertStringNotContainsString('site-topo', $b->body());
        self::assertStringContainsString('site-rodape', $b->body());
    }

    public function testAThemeWithoutVariantsIsStoredAsBefore(): void
    {
        $cs = self::open();
        self::$site->ok('theme_update', ['changeset_id' => $cs, 'name' => 'Simples']);
        $p = Json::map(self::db()->value("SELECT r.payload FROM {revisions} r JOIN {objects} o ON o.id = r.object_id JOIN {changesets} c ON c.id = r.changeset_id WHERE o.kind = 'theme' AND c.public_id = ?", [$cs]));
        ksort($p);
        self::assertSame(['color', 'name', 'shape', 'type'], array_values(array_diff(array_keys($p), ['variants'])));
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
        self::assertSame('', Themes::variantCss(Themes::DEFAULT, ''));
    }
}
