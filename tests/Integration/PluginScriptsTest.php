<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Analytics\Consent;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Browser;
use AgentPress\Tests\IntegrationTestCase;

/** Conferir pelo conector se a medição de uma página está completa, sem abrir o código do plugin. */
final class PluginScriptsTest extends IntegrationTestCase
{
    private const JS = "document.querySelectorAll('.cadastro').forEach((f) => {\n  f.addEventListener('submit', () => window.agentpress?.track('begin_signup', {method: 'email'}));\n  window.agentpress.track(\"view_plan\");\n  outra.track('de_outra_empresa');\n});\n";

    /** O último tem o nome de um cookie do sistema: um plugin não pode encerrar a sessão de quem recusa. */
    private const COOKIES = ['cadastro_sessao' => 'necessary', 'cadastro_visita' => 'statistics', 'cadastro.clique' => 'marketing', 'cadastro_idioma' => 'preferences', '__Host-ap_painel' => 'marketing'];

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        $component = static fn (string $label): string => Json::encode(['label' => $label, 'description' => 'Teste.', 'schema' => ['type' => 'object'], 'example' => (object) []]);
        self::$site->ok('plugin_write', ['plugin' => 'cadastro', 'files' => [
            ['path' => 'plugin.json', 'text' => Json::encode(['name' => 'Cadastro', 'version' => '1.4.0', 'api' => '1.2', 'description' => 'Teste.', 'scripts' => [
                ['file' => 'assets/cadastro.js', 'category' => 'necessary', 'on' => 'component:formulario', 'events' => ['begin_signup', 'signup_error']],
            ], 'cookies' => array_map(static fn (string $n, string $c): array => ['name' => $n, 'category' => $c, 'purpose' => 'Teste.', 'days' => 90], array_keys(self::COOKIES), self::COOKIES)])],
            ['path' => 'plugin.php', 'text' => "<?php\n\nnamespace Plugin\\Cadastro;\n\nuse AgentPress\\Plugin\\Plugin;\nuse AgentPress\\Plugin\\Registry;\n\nreturn new class implements Plugin {\n    public function register(Registry \$r): void\n    {\n    }\n};\n"],
            ['path' => 'assets/cadastro.js', 'text' => self::JS],
            ['path' => 'components/formulario/component.json', 'text' => $component('Formulário')], ['path' => 'components/formulario/template.twig', 'text' => '<div class="cadastro">Cadastro</div>'],
            ['path' => 'components/faixa/component.json', 'text' => $component('Faixa')], ['path' => 'components/faixa/template.twig', 'text' => '<p>Faixa</p>'],
        ]]);
        self::$site->ok('plugin_activate', ['plugin' => 'cadastro']);
    }

    /** @return array<string, mixed> */
    private static function component(string $handle): array
    {
        return self::$site->ok('component_get', ['component' => $handle], self::$site->agent('leitura', ['content:read']));
    }

    /** O teste de aceite pedido. */
    public function testAComponentTellsWhatRunsWithItAndWhatThatSends(): void
    {
        self::$site->ok('settings_update', ['settings' => ['integrations.tracking' => [
            ['id' => 'ga', 'provider' => 'google_tag', 'enabled' => true, 'config' => ['measurement_id' => 'G-ABC123'], 'events' => [['on' => 'custom', 'name' => 'begin_signup'], ['on' => 'pageview', 'name' => 'view_plan']]],
            ['id' => 'desligado', 'provider' => 'meta_pixel', 'enabled' => false, 'config' => ['pixel_id' => '123456789'], 'events' => [['on' => 'custom', 'name' => 'signup_error']]],
        ]]]);
        $c = self::component('cadastro/formulario');
        self::assertSame([['file' => 'assets/cadastro.js', 'bytes' => strlen(self::JS), 'version' => '1.4.0', 'category' => 'necessary', 'on' => 'component:formulario']], $c['scripts']);
        self::assertSame([
            ['event' => 'begin_signup', 'script' => 'assets/cadastro.js', 'declared' => true, 'received_by' => ['ga']],
            ['event' => 'signup_error', 'script' => 'assets/cadastro.js', 'declared' => true, 'received_by' => []],
            ['event' => 'view_plan', 'script' => 'assets/cadastro.js', 'declared' => false, 'received_by' => []],
        ], $c['events']);
        self::assertStringNotContainsString('addEventListener', Json::encode($c), 'o conteúdo do arquivo não sai por aqui');

        // Sem script, no plugin ou no site: a lista vem vazia.
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Cadastro', 'reason' => 'Teste.']), 'changeset_id');
        self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/cadastro', 'label' => 'Cadastro', 'description' => 'Teste.', 'schema' => ['type' => 'object', 'properties' => (object) []], 'example' => (object) [], 'template' => '<p>Do site</p>']);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
        foreach (['cadastro/faixa', 'site/cadastro'] as $without) {
            $c = self::component($without);
            self::assertSame([[], []], [$c['scripts'], $c['events']], $without);
        }
        self::assertArrayNotHasKey('scripts', self::component('core/hero'), 'os do sistema não vêm de plugin');
    }

    /** Quem só lê conteúdo não lê o código: isso pede a permissão de plugins. */
    public function testTheContentOfTheFileNeedsThePermissionForPlugins(): void
    {
        self::assertTrue(self::$site->call('plugin_read', ['plugin' => 'cadastro', 'files' => ['assets/cadastro.js']], self::$site->agent('leitura', ['content:read']))->error);
        self::assertStringContainsString('addEventListener', Json::encode(self::$site->ok('plugin_read', ['plugin' => 'cadastro', 'files' => ['assets/cadastro.js']])));
    }

    /** Um plugin de antes, sem "events", e um script que vale para toda página ou vem de fora. */
    public function testAPluginWrittenBeforeStillShowsWhatItSends(): void
    {
        $files = [];
        $root = dirname(__DIR__) . '/plugins/recados';
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f instanceof \SplFileInfo) {
                $files[] = ['path' => substr($f->getPathname(), strlen($root) + 1), 'text' => (string) file_get_contents($f->getPathname())];
            }
        }
        self::$site->ok('plugin_write', ['plugin' => 'recados', 'files' => $files]);
        self::$site->ok('plugin_activate', ['plugin' => 'recados']);
        $c = self::component('recados/mural');
        self::assertSame(['assets/mural.js', 'https://estatistica.example/medir.js'], array_map(static fn (array $s): string => Data::str($s, 'file', Data::str($s, 'src')), Data::maps($c, 'scripts')));
        self::assertSame(['src' => 'https://estatistica.example/medir.js', 'category' => 'statistics', 'on' => 'all'], Data::maps($c, 'scripts')[1], 'de fora não se sabe o tamanho');
        self::assertSame([], $c['events']);
    }

    /** Recusar ou retirar apaga os cookies que o plugin declara na categoria, em qualquer página, também onde o script dele não está. */
    public function testRefusingACategoryErasesTheCookiesThePluginDeclares(): void
    {
        $sent = implode('; ', array_map(static fn (string $n): string => $n . '=1', [...array_keys(self::COOKIES), 'de_outro_lugar']));
        $erased = static function (string $action, bool $statistics = false, bool $marketing = false, ?string $header = null) use ($sent): array {
            $b = new Browser(self::$site);
            $b->json('/_ap/consentimento', ['acao' => $action, 'id' => '', 'estatisticas' => $statistics, 'marketing' => $marketing], ['Cookie' => $header ?? $sent]);
            self::assertSame(204, $b->status());
            $out = [];
            foreach ($b->last->headers->getCookies() as $c) {
                if ($c->isCleared() && !in_array($c->getName(), [Consent::VISITOR, Consent::SESSION], true)) {
                    self::assertSame(['/', null, true], [$c->getPath(), $c->getDomain(), $c->isSecure()]);
                    $out[] = $c->getName();
                }
            }

            return $out;
        };
        self::assertSame(['cadastro_visita', 'cadastro.clique', 'cadastro_idioma'], $erased('withdraw'), 'o necessário, o do sistema e o que ninguém declarou ficam');
        self::assertSame(['cadastro_visita', 'cadastro.clique', 'cadastro_idioma'], $erased('reject_all'));
        self::assertSame(['cadastro.clique', 'cadastro_idioma'], $erased('custom', statistics: true), 'só o das categorias recusadas');
        self::assertSame([], $erased('accept_all'));
        self::assertSame([], $erased('withdraw', header: 'cadastro_visita_velha=1; outro=cadastro.clique'), 'só o que o navegador mostrou que tem, pelo nome inteiro');
    }
}
