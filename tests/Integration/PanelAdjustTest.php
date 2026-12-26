<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Http\Headers;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\CasaAroeira;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Tests\Site;
use AgentPress\Users\Users;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** O que se ajusta na tela segue o caminho do agente: fica no histórico, pode ser desfeito e não perde o que a tela não mostra. */
final class PanelAdjustTest extends IntegrationTestCase
{
    private static CasaAroeira $casa;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$casa = CasaAroeira::build(self::$site);
        self::$site->get(Users::class)->create('vera@example.com', 'Vera', Site::PASSWORD, 'viewer', 'pt-BR');
    }

    /**
     * Os campos de um formulário da tela, como o navegador os enviaria.
     *
     * @return array<string, mixed>
     */
    private static function fields(Browser $b, string $action): array
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML('<?xml encoding="utf-8">' . $b->body());
        $x = new \DOMXPath($doc);
        $form = $x->query("//form[@method='post' and @action='$action']");
        self::assertNotFalse($form);
        $form = $form->item(0);
        self::assertInstanceOf(\DOMElement::class, $form, $action);
        $pairs = [];
        foreach ($x->query('.//input|.//select|.//textarea', $form) ?: [] as $f) {
            self::assertInstanceOf(\DOMElement::class, $f);
            $name = $f->getAttribute('name');
            $type = $f->getAttribute('type');
            if ($name === '' || $type === 'file' || (in_array($type, ['checkbox', 'radio'], true) && !$f->hasAttribute('checked'))) {
                continue;
            }
            $value = $f->getAttribute('value');
            if ($f->nodeName === 'textarea') {
                $value = $f->textContent;
            } elseif ($f->nodeName === 'select') {
                $o = $x->query('.//option[@selected]', $f)?->item(0) ?? $x->query('.//option', $f)?->item(0);
                $value = $o instanceof \DOMElement ? $o->getAttribute('value') : '';
            }
            $pairs[] = rawurlencode($name) . '=' . rawurlencode($value);
        }
        parse_str(implode('&', $pairs), $out);

        return Data::toMap($out);
    }

    /** @return array<string, mixed> */
    private static function entry(string $path): array
    {
        return self::$site->ok('content_get', ['entry_id' => self::$casa->entries[$path]]);
    }

    private static function site(string $path): string
    {
        return (new Browser(self::$site))->get($path)->body();
    }

    public function testAdjustsAPageAndUndoes(): void
    {
        $id = self::$casa->entries['/a-casa'];
        $at = "/painel/conteudo/$id";
        $b = (new Browser(self::$site))->login()->get($at);
        self::assertStringContainsString($at . '/ajustar', $b->body());
        $b->get($at . '/ajustar');
        $before = self::entry('/a-casa');
        $in = self::fields($b, $at . '/ajustar');
        // Salvar sem mexer em nada não muda a página.
        self::assertSame(303, $b->post($at . '/ajustar', $in, [], false)->status(), $b->text());
        self::assertSame($before['blocks'], self::entry('/a-casa')['blocks']);
        self::assertSame(array_diff_key($before, ['revision' => 1, 'updated_at' => 1, 'versions' => 1]), array_diff_key(self::entry('/a-casa'), ['revision' => 1, 'updated_at' => 1, 'versions' => 1]));

        $in = self::fields($b->get($at . '/ajustar'), $at . '/ajustar');
        $new = ['hide_footer' => '1', 'seo_title' => 'A casa por dentro', 'title_exact' => '1', 'page_style' => ['background' => '_propria', 'background_propria' => '#0b1d3a', 'background_to' => 'primary', 'angle' => '90', 'width' => 'narrow', 'text' => '', 'spacing' => '']];
        self::assertStringContainsString('Mudança no ar', $b->post($at . '/ajustar', $new + $in)->text());
        $h = self::site('/a-casa');
        self::assertStringContainsString('<title>A casa por dentro</title>', $h);
        self::assertStringNotContainsString('site-rodape', $h);
        self::assertStringContainsString('site-topo', $h);
        $e = self::entry('/a-casa');
        self::assertEquals(['from' => '#0b1d3a', 'to' => 'primary', 'angle' => 90], Data::map($e, 'page_style.background'));
        self::assertSame(Data::str($before, 'seo.description'), Data::str($e, 'seo.description'), 'o que a tela não mostra continua');
        self::assertStringContainsString('Ajuste da página A casa', $b->get('/painel/historico')->text());
        self::assertStringContainsString('Rita', $b->text());

        // A tela aberta antes da mudança não passa por cima dela.
        self::assertSame(422, $b->post($at . '/ajustar', $in)->status());
        self::assertStringContainsString('enquanto a tela estava aberta', $b->text());
        $in = self::fields($b->get($at . '/ajustar'), $at . '/ajustar');
        self::assertSame(422, $b->post($at . '/ajustar', ['page_style' => ['background' => '_propria', 'background_propria' => '#000000', 'background_to' => '_propria', 'background_to_propria' => '#ffffff']] + $in)->status());
        self::assertStringContainsString('nenhum texto fica fácil de ler', $b->text());

        preg_match('#/painel/historico/([0-9A-Z]{26})#', $b->get('/painel/historico')->body(), $m);
        $b->post('/painel/historico/' . ($m[1] ?? '') . '/desfazer');
        self::assertStringContainsString('site-rodape', self::site('/a-casa'));
    }

    public function testAdjustsAddsAndRemovesBlocks(): void
    {
        $id = self::$casa->entries['/'];
        $at = "/painel/conteudo/$id";
        $b = (new Browser(self::$site))->login()->get($at . '/blocos/incluido');
        $before = Data::maps(self::entry('/'), 'blocks');
        $in = self::fields($b, $at . '/blocos/incluido');
        self::assertSame(1, substr_count($b->body(), 'O texto deste bloco continua com o seu agente'));
        self::assertSame([], array_intersect(['title', 'text'], array_keys(array_merge(...array_values(Data::maps($in, 'props.items')) ?: [[]]))), 'o texto dos cartões continua com o agente');
        $style = ['background' => 'surface', 'padding' => 'large', 'border' => 'thin', 'hide_on' => ['phone'], 'position' => 'floating', 'corner' => 'bottom_left', 'tablet' => ['padding' => 'small']];
        self::assertSame(303, $b->post($at . '/blocos/incluido', ['style' => $style] + $in, [], false)->status(), $b->text());
        $after = Data::maps(self::entry('/'), 'blocks');
        self::assertSame($before[2]['props'], $after[2]['props']);
        self::assertEquals(['background' => 'surface', 'padding' => 'large', 'border' => 'thin', 'position' => 'floating', 'corner' => 'bottom_left', 'hide_on' => ['phone'], 'tablet' => ['padding' => 'small']], $after[2]['style']);
        self::assertSame([$before[0], $before[1], $before[3]], [$after[0], $after[1], $after[3]]);

        $new = $at . '/novo-bloco';
        $in = self::fields($b->get($new . '?componente=core/redirect'), $new);
        self::assertSame('5', Data::str($in, 'props.delay'));
        self::assertSame(422, $b->post($new, $in)->status(), 'sem destino');
        self::assertStringContainsString('falta algum obrigatório', $b->text());
        $props = ['to' => '/contato', 'button' => 'Falar agora', 'delay' => '0', 'keep_params' => 'oppref, vendedor'] + Data::map($in, 'props');
        self::assertSame(303, $b->post($new, ['props' => $props, 'lugar' => 'inicio'] + $in, [], false)->status(), $b->text());
        $first = Data::maps(self::entry('/'), 'blocks')[0];
        self::assertSame('core/redirect', $first['component']);
        self::assertEquals(['to' => '/contato', 'button' => 'Falar agora', 'delay' => 0, 'keep_params' => ['oppref', 'vendedor'], 'automatic' => true], Data::map($first, 'props') + ['automatic' => true]);
        self::assertStringContainsString('content="0;url=/contato"', self::site('/'));
        $block = $at . '/blocos/' . Data::str($first, 'id');
        self::assertSame(303, $b->post($block, ['acao' => 'tirar'] + self::fields($b->get($block), $block), [], false)->status(), $b->text());
        self::assertCount(4, Data::maps(self::entry('/'), 'blocks'));

        // Navegação com linhas: as em branco não entram.
        $in = self::fields($b->get($new . '?componente=core/nav'), $new);
        $items = [['label' => 'Quartos', 'href' => '/quartos', 'icon' => 'star'], ['label' => '', 'href' => '', 'icon' => 'star'], ['label' => 'Contato', 'href' => '/contato', 'icon' => '']];
        self::assertSame(303, $b->post($new, ['props' => ['label' => 'Atalhos', 'items' => $items] + Data::map($in, 'props')] + $in, [], false)->status(), $b->text());
        $blocks = Data::maps(self::entry('/'), 'blocks');
        self::assertSame([['label' => 'Quartos', 'href' => '/quartos', 'icon' => 'star'], ['label' => 'Contato', 'href' => '/contato']], array_map(static function (array $i): array {
            return array_replace(array_intersect_key(['label' => '', 'href' => '', 'icon' => ''], $i), $i);
        }, Data::maps($blocks[count($blocks) - 1], 'props.items')));
        self::assertSame(404, $b->get($new . '?componente=core/html')->status());
        self::assertSame(404, $b->get($at . '/blocos/nao-existe')->status());
    }

    public function testDesignScreenSavesVariantFontAndIcon(): void
    {
        $at = '/painel/aparencia/ajustes';
        $b = (new Browser(self::$site))->login()->get($at);
        $dark = ['background' => '#101418', 'surface' => '#1a2026', 'text' => '#f2f4f6', 'text_soft' => '#b8c0c8', 'line' => '#3a444e', 'primary' => '#7fc8a0', 'on_primary' => '#0c1410', 'accent' => '#c9d8b6', 'on_accent' => '#22301f'];
        self::assertStringContainsString('Mudança no ar', $b->post($at, ['acao' => 'variante', 'nome' => 'noite'] + $dark)->text());
        self::assertSame(422, $b->post($at, ['acao' => 'variante', 'nome' => 'ruim', 'text' => '#eeeeee', 'background' => '#ffffff'] + $dark)->status());
        self::assertStringContainsString('não dá para ler', $b->text());
        $b->post($at, ['acao' => 'letras', 'titulos' => 'inter', 'texto' => 'inter']);
        $t = self::$site->ok('theme_get');
        self::assertSame(['#101418', 'inter'], [Data::str($t, 'theme.variants.noite.color.background'), Data::str($t, 'theme.type.heading')]);
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 9 9"><path d="M0 0h9" onclick="alert(1)"/></svg>';
        self::assertStringContainsString('<path d="M0 0h9"/>', $b->post($at, ['acao' => 'icone', 'nome' => 'traco', 'svg' => $svg, 'cor' => 'current'])->body());
        self::assertStringNotContainsString('alert(1)', $b->body());
        self::assertSame(422, $b->post($at, ['acao' => 'icone', 'nome' => 'star', 'svg' => $svg])->status());
        self::assertStringContainsString('Mudança no ar', $b->post($at, ['acao' => 'tirar-icone', 'nome' => 'traco'])->text());
        self::assertSame(422, $b->post($at, ['acao' => 'fonte', 'origem' => 'google', 'familia' => 'Lora', 'pesos' => '400', 'reserva' => 'serif'])->status(), 'o Google Fonts está desligado');
        $b->post('/painel/pessoas/integracoes', ['acao' => 'fontes', 'provider' => 'google']);
        self::assertStringContainsString('Lora', $b->post($at, ['acao' => 'fonte', 'origem' => 'google', 'familia' => 'Lora', 'pesos' => '400 700', 'reserva' => 'serif'])->text());
        self::assertSame(200, $b->get($at . '?variante=noite')->status());
        self::assertStringContainsString('value="#101418"', $b->body());
    }

    public function testFormScreenKeepsWhatItDoesNotShow(): void
    {
        $s = self::$site;
        $s->get(Settings::class)->set('forms.remote_hosts', 'api.exemplo.com.br');
        $cs = Data::str($s->ok('changeset_open', ['title' => 'Cadastro']), 'changeset_id');
        $s->ok('form_save', ['changeset_id' => $cs, 'form' => 'cadastro', 'name' => 'Cadastro', 'fields' => [['name' => 'celular', 'type' => 'phone', 'label' => 'Celular', 'mask' => '(00) 00000-0000', 'required' => true], ['name' => 'email', 'type' => 'email', 'label' => 'E-mail', 'required' => true]], 'notify' => ['rita@example.com'],
            'remote_action' => ['url' => 'https://api.exemplo.com.br/a', 'headers' => ['X-Origem' => 'site'], 'body' => ['tel' => '{celular|digits}'], 'timeout' => 5]]);
        $s->ok('changeset_publish', ['changeset_id' => $cs]);
        $at = '/painel/pessoas/formularios/cadastro';
        $b = (new Browser($s))->login();
        self::assertStringContainsString('api.exemplo.com.br', $b->get('/painel/pessoas/formularios')->text());
        $before = Data::maps($s->ok('form_list', ['form' => 'cadastro']), 'forms')[0];
        $in = self::fields($b->get($at), $at);
        self::assertSame(303, $b->post($at, $in, [], false)->status(), $b->text());
        self::assertEquals($before, Data::maps($s->ok('form_list', ['form' => 'cadastro']), 'forms')[0], 'salvar sem mexer não muda nada');

        $fields = Data::maps($in, 'fields');
        $fields[1]['order'] = '5';
        $fields[2] = ['name' => '', 'label' => 'Quer novidades?', 'type' => 'checkbox', 'order' => '40'];
        self::assertSame(303, $b->post($at, ['fields' => $fields, 'format' => 'form', 'redirect' => 'https://app.exemplo.com.br/ok', 'params' => 'oppref', 'campaign' => '1'] + $in, [], false)->status(), $b->text());
        $after = Data::maps($s->ok('form_list', ['form' => 'cadastro']), 'forms')[0];
        self::assertSame(['email', 'celular', 'quer_novidades'], array_column(Data::maps($after, 'fields'), 'name'));
        self::assertSame('(00) 00000-0000', Data::maps($after, 'fields')[1]['mask']);
        self::assertEquals(['url' => 'https://api.exemplo.com.br/a', 'format' => 'form', 'headers' => ['X-Origem' => 'site'], 'body' => ['tel' => '{celular|digits}'], 'timeout' => 5], $after['remote_action']);
        self::assertSame(['https://app.exemplo.com.br/ok', ['oppref'], true, ['rita@example.com']], [$after['redirect'], $after['redirect_params'], $after['redirect_preserve_query'], $after['notify']]);

        // Destino não liberado e verificação sem chave: explicados na tela, sem gravar.
        self::assertSame(422, $b->post($at, ['url' => 'https://outro.example/x'] + $in)->status());
        self::assertStringContainsString('o domínio precisa estar liberado', $b->text());
        self::assertSame(422, $b->post($at, ['captcha' => '1'] + $in)->status());
        $b->post('/painel/pessoas/integracoes', ['acao' => 'turnstile', 'site_key' => '1x00AA', 'turnstile_secret' => 'segredo-turnstile-123']);
        self::assertStringNotContainsString('segredo-turnstile-123', $b->body());
        self::assertSame(303, $b->post($at, ['captcha' => '1'] + $in, [], false)->status(), $b->text());

        $new = '/painel/pessoas/formularios/novo';
        $in = self::fields($b->get($new), $new);
        self::assertSame(422, $b->post($new, $in)->status(), 'sem campos');
        self::assertSame(303, $b->post($new, ['name' => 'Novo', 'fields' => [['label' => 'Seu nome', 'type' => 'text', 'required' => '1']]] + $in, [], false)->status(), $b->text());
        self::assertStringEndsWith('/painel/pessoas/formularios/novo-2?ok=adjusted', $b->header('Location'));
    }

    public function testFilesScreen(): void
    {
        $at = '/painel/conteudo/arquivos';
        $b = (new Browser(self::$site))->login()->get($at);
        self::assertStringContainsString('Nenhum arquivo', $b->text());
        $im = imagecreatetruecolor(40, 30);
        self::assertNotFalse($im);
        $file = tempnam(sys_get_temp_dir(), 'ap');
        self::assertIsString($file);
        imagepng($im, $file, 1);
        $b->files = ['arquivo' => new UploadedFile($file, 'marca.png', null, null, true)];
        self::assertStringContainsString('Arquivo enviado', $b->post($at, ['alt' => 'Marca', 'original' => '1'])->text());
        self::assertStringContainsString('Original preservado', $b->text());
        self::assertSame(422, $b->post($at, ['alt' => ''])->status(), 'sem arquivo');
    }

    public function testViewerSeesAndCannotChange(): void
    {
        $v = (new Browser(self::$site))->login('vera@example.com');
        $id = self::$casa->entries['/'];
        self::assertSame(200, $v->get("/painel/conteudo/$id")->status());
        self::assertStringNotContainsString('/ajustar', $v->body());
        self::assertSame(200, $v->get('/painel/conteudo/arquivos')->status());
        self::assertStringNotContainsString('type="file"', $v->body());
        foreach (["/painel/conteudo/$id/ajustar", "/painel/conteudo/$id/blocos/abertura", "/painel/conteudo/$id/novo-bloco?componente=core/icon", '/painel/aparencia/ajustes', '/painel/pessoas/formularios'] as $p) {
            self::assertSame(403, $v->get($p)->status(), $p);
        }
        foreach (["/painel/conteudo/$id/ajustar", "/painel/conteudo/$id/blocos/abertura", "/painel/conteudo/$id/novo-bloco", '/painel/aparencia/ajustes', '/painel/pessoas/formularios/novo', '/painel/conteudo/arquivos'] as $p) {
            self::assertSame(403, $v->get('/painel/conteudo')->post($p, [])->status(), $p);
        }
        // Rascunho pertence ao pacote dele: a tela não o põe no ar.
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Rascunho']), 'changeset_id');
        $draft = Data::str(self::$site->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Rascunho', 'path' => '/rascunho', 'blocks' => []]), 'entry_id');
        $b = (new Browser(self::$site))->login();
        self::assertSame(200, $b->get("/painel/conteudo/$draft")->status());
        self::assertStringNotContainsString('/ajustar', $b->body());
        self::assertSame(404, $b->get("/painel/conteudo/$draft/ajustar")->status());
        self::assertSame(Headers::PANEL_CSP, $b->get('/painel/aparencia/ajustes')->header('Content-Security-Policy'));
        self::assertStringNotContainsString(' style="', $b->body());
    }
}
