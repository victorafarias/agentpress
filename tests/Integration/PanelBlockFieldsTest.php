<?php

declare(strict_types=1);

namespace AgentPress\Tests\Integration;

use AgentPress\Audit\Actor;
use AgentPress\Media\MediaLibrary;
use AgentPress\Support\Data;
use AgentPress\Tests\Browser;
use AgentPress\Tests\CasaAroeira;
use AgentPress\Tests\IntegrationTestCase;
use AgentPress\Theme\Components;

/** Uma pessoa muda na tela os textos de qualquer componente que tenha campos. O que ela não mexeu volta igual. */
final class PanelBlockFieldsTest extends IntegrationTestCase
{
    private const PLANS = [
        'title' => ['type' => 'string', 'title' => 'Chamada', 'maxLength' => 80, 'default' => 'Escolha o seu plano'],
        'intro' => ['type' => 'string', 'kind' => 'richtext', 'title' => 'Texto de abertura', 'description' => 'Duas frases.'],
        'plans' => ['type' => 'array', 'title' => 'Planos', 'maxItems' => 4, 'items' => ['type' => 'object', 'required' => ['name', 'price'], 'properties' => [
            'name' => ['type' => 'string', 'title' => 'Nome do plano', 'maxLength' => 40], 'price' => ['type' => 'string', 'title' => 'Preço'], 'period' => ['type' => 'string', 'enum' => ['mês', 'ano'], 'title' => 'Cobrança'],
            'features' => ['type' => 'array', 'title' => 'Vantagens', 'items' => ['type' => 'string']], 'code' => ['type' => 'string', 'kind' => 'handle', 'title' => 'Código do plano'],
            'button' => ['type' => 'object', 'title' => 'Botão', 'required' => ['label', 'href'], 'properties' => ['label' => ['type' => 'string', 'title' => 'Texto do botão'], 'href' => ['type' => 'string', 'kind' => 'link', 'title' => 'Link do botão']]],
        ]]],
        'faq' => ['type' => 'array', 'title' => 'Dúvidas', 'items' => ['type' => 'object', 'required' => ['question'], 'properties' => ['question' => ['type' => 'string', 'title' => 'Dúvida'], 'answer' => ['type' => 'string', 'kind' => 'richtext', 'title' => 'Resposta da dúvida']]]],
        'notes' => ['type' => 'array', 'title' => 'Observações', 'items' => ['type' => 'string']],
        'photos' => ['type' => 'array', 'title' => 'Fotos', 'items' => ['type' => 'string', 'kind' => 'media']],
        'days' => ['type' => 'integer', 'title' => 'Dias de teste', 'minimum' => 0, 'maximum' => 90, 'default' => 7],
        'discount' => ['type' => 'number', 'title' => 'Desconto'],
        'dark' => ['type' => 'boolean', 'title' => 'Fundo escuro', 'default' => true],
        'action' => ['type' => 'object', 'title' => 'Chamada final', 'properties' => ['label' => ['type' => 'string', 'title' => 'Texto da chamada'], 'href' => ['type' => 'string', 'kind' => 'link', 'title' => 'Link da chamada']], 'default' => ['label' => 'Assinar', 'href' => '/assinar']],
        'footer' => ['type' => 'string', 'kind' => 'html', 'title' => 'Rodapé em HTML'],
        'menu' => ['type' => 'string', 'title' => 'Cardápio'],
    ];
    /** Todo campo aparece em algum lugar: o que o template não lê vira aviso. */
    private const REST = '{% for p in props.plans %}{{ p.period }} {{ p.code }} {{ p.features|join(", ") }}{% endfor %}{{ props.notes|join(", ") }}{% for f in props.photos %}{{ image(f) }}{% endfor %}<p class="{{ props.dark ? "escuro" }}">{{ props.discount }} {{ props.menu }} <a href="{{ link(props.action.href) }}">{{ props.action.label }}</a></p>{{ rich(props.footer) }}';
    private const TEMPLATE = '<section><h2>{{ props.title }}</h2>{{ rich(props.intro) }}{% for p in props.plans %}<p>{{ p.name }}: {{ p.price }}{% if p.button %} <a href="{{ p.button.href }}">{{ p.button.label }}</a>{% endif %}</p>{% endfor %}{% for q in props.faq %}<h3>{{ q.question }}</h3>{{ rich(q.answer) }}{% endfor %}<small>{{ props.days }} dias</small>' . self::REST . '</section>';
    private const VALUES = [
        'title' => 'Planos da casa', 'intro' => '<p>Primeira frase.</p><p>Segunda &amp; última.</p>',
        'plans' => [
            ['name' => 'Mensal', 'price' => 'R$ 29', 'period' => 'mês', 'features' => ['Acesso total', "Suporte\npor e-mail"], 'code' => 'm-29', 'button' => ['label' => 'Assinar o mensal', 'href' => '/contato?plano=mensal']],
            ['name' => 'Anual', 'price' => 'R$ 290', 'code' => 'a-290'],
        ],
        'faq' => [['question' => 'Posso cancelar?', 'answer' => '<p>Pode, <strong>quando quiser</strong>.</p>'], ['question' => 'Tem teste?', 'answer' => '<p>Sim.</p>']],
        'notes' => ['Preços com impostos.'], 'discount' => 12.5, 'footer' => '<p class="x">Rodapé</p>', 'menu' => 'Feijoada',
    ];

    private static CasaAroeira $casa;
    private static string $photo;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        self::$casa = CasaAroeira::build(self::$site);
        $im = imagecreatetruecolor(600, 400);
        ob_start();
        imagepng($im);
        self::$photo = self::$site->get(MediaLibrary::class)->add((string) ob_get_clean(), 'capa.png', 'Capa', '', null, Actor::system())->publicId;
        $files = [
            'plugin.json' => ['name' => 'Planos', 'version' => '1.0.0', 'api' => '1.0', 'description' => 'Planos e dúvidas.'],
            'plugin.php' => "<?php\n\ndeclare(strict_types=1);\n\nnamespace Plugin\\Planos;\n\nuse AgentPress\\Plugin\\Plugin;\nuse AgentPress\\Plugin\\Registry;\n\nreturn new class implements Plugin {\n    public function register(Registry \$r): void\n    {\n    }\n};\n",
            'components/tabela/component.json' => ['label' => 'Tabela de planos', 'description' => 'Planos com preço e dúvidas.', 'schema' => ['type' => 'object', 'properties' => self::PLANS], 'example' => self::VALUES],
            'components/tabela/template.twig' => self::TEMPLATE,
            'components/fixo/component.json' => ['label' => 'Faixa fixa', 'description' => 'Sem campos.', 'schema' => ['type' => 'object'], 'example' => []],
            'components/fixo/template.twig' => '<p>Texto escrito no código.</p>',
        ];
        $w = self::$site->ok('plugin_write', ['plugin' => 'planos', 'files' => array_map(static fn (string $p, array|string $v): array => ['path' => $p, 'text' => is_string($v) ? $v : json_encode($v, JSON_THROW_ON_ERROR)], array_keys($files), $files)]);
        self::assertSame(['ok' => true], $w['check'], json_encode($w['check'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        self::$site->ok('plugin_activate', ['plugin' => 'planos']);
    }

    /** @param list<array<string, mixed>> $blocks */
    private static function put(string $path, array $blocks): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Blocos', 'reason' => 'Teste.']), 'changeset_id');
        self::$site->ok('content_update', ['changeset_id' => $cs, 'entry_id' => self::$casa->entries[$path], 'blocks' => $blocks]);
        self::$site->ok('changeset_publish', ['changeset_id' => $cs]);
    }

    /** @return list<array<string, mixed>> */
    private static function blocks(string $path): array
    {
        return Data::maps(self::$site->ok('content_get', ['entry_id' => self::$casa->entries[$path]]), 'blocks');
    }

    /** @return array<string, mixed> os campos do primeiro bloco da página */
    private static function props(string $path): array
    {
        return Data::map(self::blocks($path)[0], 'props');
    }

    private static function url(string $path, string $block): string
    {
        return '/painel/conteudo/' . self::$casa->entries[$path] . '/blocos/' . $block;
    }

    /**
     * Abre a tela do bloco, muda o que for pedido e salva.
     *
     * @param array<string, mixed> $props
     */
    private static function change(Browser $b, string $url, array $props, int $status = 303): void
    {
        $in = $b->get($url)->form($url);
        $in['props'] = array_replace_recursive(Data::map($in, 'props'), $props);
        self::assertSame($status, $b->post($url, $in, [], false)->status(), $url . ' ' . $b->text());
    }

    /**
     * Um valor aceito em cada campo do esquema, para nenhum campo novo do núcleo ficar sem teste.
     *
     * @param array<string, mixed> $s
     */
    private static function fill(string $name, array $s, int $n = 0): mixed
    {
        $fixed = ['type' => 'post', 'form' => 'contato', 'sort' => 'title', 'filters' => null, 'terms' => null, 'show' => null, 'menu' => null, 'to' => '/contato', 'question_param' => 'q', 'keep_params' => ['oppref', 'vendedor'], 'param_map' => ['referrer' => 'oppref={oppref}'], 'icon' => 'star', 'captions' => '', 'url' => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ'];
        if (array_key_exists($name, $fixed)) {
            return $fixed[$name];
        }
        if (isset($s['enum']) && is_array($s['enum'])) {
            return $s['enum'][count($s['enum']) - 1];
        }

        return match (Data::str($s, 'type')) {
            'object' => array_filter(array_combine(array_keys(Data::map($s, 'properties')), array_map(static fn (string $k, mixed $p): mixed => self::fill($k, Data::toMap($p), $n), array_keys(Data::map($s, 'properties')), Data::map($s, 'properties'))), static fn (mixed $v): bool => $v !== null),
            'array' => [self::fill('', Data::map($s, 'items')), self::fill('', Data::map($s, 'items'), 1)],
            'integer' => Data::int($s, 'maximum', 3),
            'number' => 4.5,
            'boolean' => $n === 1,
            default => match (Data::str($s, 'kind')) {
                'media' => self::$photo, 'link' => 'https://example.com/?a=1&b=2#c', 'icon' => 'star',
                'richtext' => $n === 1 ? '<p>Simples, com &lt;b&gt; escrito.</p>' : '<h2>Título</h2><p>Com <a href="/contato">link</a> &amp; <strong>força</strong>.</p><ul><li>Um</li><li>Dois</li></ul>',
                'html' => '<div class="x"><p>Livre</p></div>',
                default => mb_substr(" Texto, com \"aspas\" & < sinais;  $n", 0, Data::int($s, 'maxLength', 40)),
            },
        };
    }

    public function testOpeningAndSavingChangesNothing(): void
    {
        $components = self::$site->get(Components::class);
        $blocks = [];
        foreach (glob(dirname(__DIR__, 2) . '/themes/base/components/*', GLOB_ONLYDIR) ?: [] as $dir) {
            $handle = 'core/' . basename($dir);
            $def = $components->find($handle);
            self::assertNotNull($def, $handle);
            $more = ($def['container'] ?? false) === true ? ['children' => [['component' => 'core/text', 'props' => ['html' => '<p>Dentro</p>']]]] : [];
            $blocks[] = ['id' => 'cheio-' . basename($dir), 'component' => $handle, 'props' => self::fill('', ['type' => 'object'] + Data::map($def, 'schema')) ?: new \stdClass()] + $more;
            if (!in_array($handle, ['core/redirect', 'core/dialog'], true)) {
                // Só o obrigatório: nenhum padrão pode ser gravado porque a tela o mostrou.
                $schema = Data::map($def, 'schema');
                $least = array_intersect_key(Data::map($schema, 'properties'), array_flip(Data::strings($schema, 'required')));
                $blocks[] = ['id' => 'minimo-' . basename($dir), 'component' => $handle, 'props' => self::fill('', ['type' => 'object', 'properties' => $least]) ?: new \stdClass()] + $more;
            }
        }
        $blocks[] = ['id' => 'plugin', 'component' => 'planos/tabela', 'props' => self::VALUES + ['photos' => [self::$photo, self::$photo]]];
        $blocks[] = ['id' => 'plugin-vazio', 'component' => 'planos/tabela', 'props' => ['title' => '', 'plans' => [], 'faq' => []]];
        $blocks[] = ['id' => 'plugin-padrao', 'component' => 'planos/tabela', 'props' => new \stdClass()];
        self::put('/a-casa', $blocks);
        $before = self::blocks('/a-casa');
        self::assertGreaterThan(45, count($before));
        $b = (new Browser(self::$site))->login();
        foreach (array_column($before, 'id') as $i => $block) {
            $url = self::url('/a-casa', Data::toStr($block));
            self::change($b, $url, []);
            self::assertSame(Data::map($before[$i], 'props'), Data::map(self::blocks('/a-casa')[$i], 'props'), Data::toStr($block));
        }
        self::assertEquals($before, self::blocks('/a-casa'));
    }

    public function testAPersonChangesAPluginComponentAndUndoes(): void
    {
        self::put('/a-casa', [['id' => 'planos', 'component' => 'planos/tabela', 'props' => self::VALUES]]);
        $url = self::url('/a-casa', 'planos');
        $b = (new Browser(self::$site))->login()->get($url);
        foreach (['Chamada', 'Texto de abertura', 'Duas frases.', 'Nome do plano', 'Item 1: Mensal', 'Item 2: Posso cancelar?', 'Texto do botão', 'Esta tela não mostra: Código do plano, Rodapé em HTML'] as $x) {
            self::assertStringContainsString($x === 'Item 2: Posso cancelar?' ? 'Item 1: Posso cancelar?' : $x, $b->text());
        }
        self::assertStringNotContainsString('m-29', $b->body(), 'o que a tela não mostra não sai nela');
        self::assertStringNotContainsString(' style="', $b->body());
        self::change($b, $url, ['intro' => "Uma frase nova.\n\nSegunda & última.", 'plans' => [['price' => 'R$ 39']], 'faq' => [1 => ['answer' => 'Sim, por 7 dias.']]]);
        $wanted = self::VALUES;
        $wanted['intro'] = '<p>Uma frase nova.</p><p>Segunda &amp; última.</p>';
        $wanted['plans'][0]['price'] = 'R$ 39';
        $wanted['faq'][1]['answer'] = '<p>Sim, por 7 dias.</p>';
        self::assertEquals($wanted, self::props('/a-casa'), 'só o que mudou muda: o botão e o código do plano continuam');
        $page = (new Browser(self::$site))->get('/a-casa')->body();
        foreach (['Uma frase nova.', 'Mensal: R$ 39', 'Assinar o mensal', 'Sim, por 7 dias.'] as $x) {
            self::assertStringContainsString($x, $page);
        }
        preg_match('#/painel/historico/([0-9A-Z]{26})#', $b->get('/painel/historico')->body(), $m);
        $undo = '/painel/historico/' . ($m[1] ?? '');
        self::assertStringContainsString('Ajuste de um bloco', $b->get($undo)->text());
        self::assertSame(303, $b->post($undo . '/desfazer', [], [], false)->status(), $b->text());
        self::assertEquals(self::VALUES, self::props('/a-casa'));
        self::assertStringContainsString('Mensal: R$ 29', (new Browser(self::$site))->get('/a-casa')->body());
    }

    public function testDefaultsShowAndStayCleared(): void
    {
        self::put('/a-casa', [['id' => 'planos', 'component' => 'planos/tabela', 'props' => ['menu' => 'Feijoada']]]);
        $url = self::url('/a-casa', 'planos');
        $b = (new Browser(self::$site))->login();
        $in = Data::map($b->get($url)->form($url), 'props');
        self::assertSame(['Escolha o seu plano', '7', '1', 'Assinar', 'Feijoada'], [$in['title'], $in['days'], $in['dark'], Data::str($in, 'action.label'), $in['menu']]);
        self::change($b, $url, ['menu' => 'Moqueca']);
        self::assertSame(['menu' => 'Moqueca'], self::props('/a-casa'), 'o padrão que ninguém mudou não é gravado');
        self::change($b, $url, ['title' => '', 'action' => ['label' => '', 'href' => '']]);
        self::assertEquals(['menu' => 'Moqueca', 'title' => '', 'action' => []], self::props('/a-casa'));
        self::assertStringNotContainsString('Escolha o seu plano', (new Browser(self::$site))->get('/a-casa')->body(), 'apagar não traz o padrão de volta');
        self::assertSame('', Data::str($b->get($url)->form($url), 'props.title'));
        $in = $b->get($url)->form($url);
        $in['props'] = array_diff_key(Data::map($in, 'props'), ['dark' => 1]);
        $b->post($url, $in);
        self::assertFalse(self::props('/a-casa')['dark'], 'uma caixa desmarcada também é resposta');
        self::change($b, $url, ['days' => '30', 'discount' => '7,5', 'menu' => '']);
        self::assertEquals(['title' => '', 'action' => [], 'dark' => false, 'days' => 30, 'discount' => 7.5], self::props('/a-casa'));
    }

    public function testItemsAreAddedChangedAndRemoved(): void
    {
        self::put('/a-casa', [['id' => 'planos', 'component' => 'planos/tabela', 'props' => self::VALUES], ['id' => 'precos', 'component' => 'core/pricing', 'props' => ['items' => [['name' => 'Diária', 'price' => 'R$ 420', 'features' => ['Casal', 'Café'], 'action' => ['label' => 'Reservar', 'href' => '/contato'], 'badge' => 'Recomendado']]]]]);
        $url = self::url('/a-casa', 'planos');
        $b = (new Browser(self::$site))->login();
        $gone = ['name' => '', 'price' => '', 'period' => 'mês', 'features' => '', 'button' => ['label' => '', 'href' => '']];
        self::change($b, $url, ['plans' => [0 => $gone, 2 => ['name' => 'Vitalício', 'price' => 'R$ 900', 'features' => "Tudo\nPara sempre"]], 'notes' => "Preços com impostos.\nSem fidelidade.", 'photos' => [self::$photo], 'faq' => [0 => ['question' => 'Dá para cancelar?']]]);
        $p = self::props('/a-casa');
        self::assertEquals([self::VALUES['plans'][1], ['name' => 'Vitalício', 'price' => 'R$ 900', 'features' => ['Tudo', 'Para sempre']]], $p['plans']);
        self::assertSame([['Preços com impostos.', 'Sem fidelidade.'], [self::$photo]], [$p['notes'], $p['photos']]);
        self::assertSame('<p>Pode, <strong>quando quiser</strong>.</p>', Data::str($p, 'faq.0.answer'), 'a resposta com formatação não mudou');
        self::change($b, $url, ['plans' => [0 => ['features' => "Um\nDois"]], 'photos' => [0 => '']]);
        self::assertSame(['Um', 'Dois'], Data::list(self::props('/a-casa'), 'plans.0.features'));
        self::assertSame([], Data::list(self::props('/a-casa'), 'photos'));

        $url = self::url('/a-casa', 'precos');
        self::change($b, $url, ['items' => [0 => ['price' => 'R$ 450', 'features' => "Casal\nCafé\nTrilha", 'action' => ['label' => 'Reservar agora']]]]);
        self::assertEquals(['name' => 'Diária', 'price' => 'R$ 450', 'features' => ['Casal', 'Café', 'Trilha'], 'action' => ['label' => 'Reservar agora', 'href' => '/contato'], 'badge' => 'Recomendado'], Data::map(self::blocks('/a-casa')[1], 'props.items.0'));
        self::change($b, $url, ['items' => [0 => ['action' => ['label' => '', 'href' => '']]]]);
        self::assertArrayNotHasKey('action', Data::map(self::blocks('/a-casa')[1], 'props.items.0'), 'sem texto nem link, o botão sai');
    }

    public function testTheErrorSaysWhichFieldAndWhy(): void
    {
        self::put('/a-casa', [['id' => 'planos', 'component' => 'planos/tabela', 'props' => self::VALUES], ['id' => 'fotos', 'component' => 'core/image', 'props' => ['image' => self::$photo]], ['id' => 'ir', 'component' => 'core/redirect', 'props' => ['to' => '/contato', 'button' => 'Ir', 'delay' => 5]], ['id' => 'duvidas', 'component' => 'core/faq', 'props' => ['items' => [['question' => 'Uma?', 'answer' => '<p>Sim.</p>']]]]]);
        $b = (new Browser(self::$site))->login();
        $before = self::blocks('/a-casa');
        $cases = [
            ['planos', ['title' => str_repeat('a', 81)], 'Chamada: o texto tem 81 caracteres, e cabem 80.'],
            ['planos', ['plans' => [1 => ['price' => '']]], 'Planos, item 2, Preço: falta preencher.'],
            ['planos', ['plans' => [0 => ['button' => ['label' => '']]]], 'Planos, item 1, Botão, Texto do botão: falta preencher.'],
            ['planos', ['plans' => [0 => ['button' => ['href' => 'contato']]]], 'Planos, item 1, Botão, Link do botão: use um endereço'],
            ['planos', ['days' => '91'], 'Dias de teste: o maior valor aceito é 90.'],
            ['planos', ['days' => 'sete'], 'Dias de teste: escreva só um número.'],
            ['fotos', ['image' => ''], 'Imagem: falta preencher.'],
            ['ir', ['text' => str_repeat('a', 5000)], 'Texto: o texto tem 5000 caracteres'],
            ['ir', ['to' => 'http://a.example'], 'Confira o endereço de destino'],
            ['duvidas', ['items' => [1 => ['answer' => 'Só a resposta.']]], 'Perguntas, item 2, Pergunta: falta preencher.'],
        ];
        foreach ($cases as [$block, $props, $text]) {
            $url = self::url('/a-casa', $block);
            self::change($b, $url, $props, 422);
            self::assertStringContainsString($text, $b->text());
            $shown = Data::map($b->form($url), 'props');
            self::assertEquals($shown, array_replace_recursive($shown, $props), 'o que a pessoa escreveu continua na tela');
        }
        $url = self::url('/a-casa', 'planos');
        $in = $b->get($url)->form($url);
        $in['visit'] = ['param' => 'a', 'rows' => [['value' => 'casal', 'prop' => 'title', 'text' => str_repeat('a', 81)]]] + Data::map($in, 'visit');
        self::assertSame(422, $b->post($url, $in, [], false)->status());
        self::assertStringContainsString('Confira os textos por valor', $b->text());
        self::assertSame($before, self::blocks('/a-casa'));

        // Tirar um item, errar em outro e corrigir: cada item continua com o que a tela não mostra dele.
        $url = self::url('/a-casa', 'planos');
        $three = [...self::VALUES['plans'], ['name' => 'Família', 'price' => 'R$ 50', 'code' => 'f-50']];
        self::put('/a-casa', [['id' => 'planos', 'component' => 'planos/tabela', 'props' => ['plans' => $three] + self::VALUES], ...array_slice($before, 1)]);
        self::change($b, $url, ['plans' => [0 => ['name' => '', 'price' => '', 'features' => '', 'button' => ['label' => '', 'href' => '']], 2 => ['price' => '']]], 422);
        self::assertStringContainsString('Planos, item 2, Preço: falta preencher.', $b->text());
        self::assertStringContainsString('Item 2: Família', $b->text(), 'a mensagem e a tela contam os itens do mesmo jeito');
        $in = $b->form($url);
        $in['props'] = array_replace_recursive(Data::map($in, 'props'), ['plans' => [2 => ['price' => 'R$ 55']]]);
        self::assertSame(303, $b->post($url, $in, [], false)->status(), $b->text());
        self::assertEquals([self::VALUES['plans'][1], ['name' => 'Família', 'price' => 'R$ 55', 'code' => 'f-50']], self::props('/a-casa')['plans']);
        $before = self::blocks('/a-casa');

        // O PHP corta o fim de um formulário com campos demais. O que faltou não pode parecer apagado.
        self::assertSame(422, $b->post($url, array_diff_key($b->get($url)->form($url), ['fim' => 1]), [], false)->status());
        self::assertStringContainsString('não chegou inteiro', $b->text());
        self::assertSame($before, self::blocks('/a-casa'));
    }

    public function testBlocksThatTheScreenCannotFill(): void
    {
        self::put('/a-casa', [['id' => 'fixo', 'component' => 'planos/fixo', 'props' => new \stdClass()], ['id' => 'livre', 'component' => 'core/html', 'props' => ['html' => '<p>Livre</p>']], ['id' => 'lista', 'component' => 'core/listing', 'props' => ['type' => 'post', 'filters' => ['a' => ['min' => 2]]]], ['id' => 'texto', 'component' => 'core/text', 'props' => ['html' => '<p>Oi</p>']]]);
        $b = (new Browser(self::$site))->login();
        self::assertStringContainsString('peça ao seu agente para transformar os textos em campos', $b->get(self::url('/a-casa', 'fixo'))->text());
        self::assertStringContainsString('Esta tela não mostra: Código HTML.', $b->get(self::url('/a-casa', 'livre'))->text());
        self::assertStringNotContainsString('&lt;p&gt;Livre', $b->body());
        self::assertStringContainsString('Esta tela não mostra: Tipo de conteúdo, Ordenar por, Filtros, Categorias e etiquetas, Campos que aparecem.', $b->get(self::url('/a-casa', 'lista'))->text());

        self::$site->ok('plugin_deactivate', ['plugin' => 'planos']);
        try {
            self::assertStringContainsString('O componente deste bloco não está disponível', $b->get(self::url('/a-casa', 'fixo'))->text());
            self::change($b, self::url('/a-casa', 'texto'), ['html' => 'Olá'], 422);
            self::assertStringContainsString('por causa de outro bloco desta página: planos/fixo. O componente deste bloco não está disponível', $b->text());
        } finally {
            self::$site->ok('plugin_activate', ['plugin' => 'planos']);
        }
    }

    public function testWarnsAboutAChangeThatIsWaiting(): void
    {
        self::put('/a-casa', [['id' => 'texto', 'component' => 'core/text', 'props' => ['html' => '<p>Oi</p>']]]);
        $id = self::$casa->entries['/a-casa'];
        $url = self::url('/a-casa', 'texto');
        $b = (new Browser(self::$site))->login();
        self::assertStringNotContainsString('ainda não foi ao ar', $b->get($url)->text());
        $open = [];
        foreach (['Textos novos', 'Texto de janeiro', 'Outra página'] as $title) {
            $open[$title] = Data::str(self::$site->ok('changeset_open', ['title' => $title, 'reason' => 'Teste.']), 'changeset_id');
            self::$site->ok('content_patch_blocks', ['changeset_id' => $open[$title], 'entry_id' => $title === 'Outra página' ? self::$casa->entries['/'] : $id, 'ops' => [$title === 'Outra página' ? ['op' => 'set', 'block' => 'abertura', 'path' => 'props.title', 'value' => 'Outra'] : ['op' => 'set', 'block' => 'texto', 'path' => 'props.html', 'value' => "<p>$title</p>"]]]);
        }
        self::$site->ok('changeset_publish', ['changeset_id' => $open['Texto de janeiro'], 'publish_at' => ((int) date('Y') + 1) . '-01-15T09:00']);
        foreach ([$url, "/painel/conteudo/$id/ajustar"] as $screen) {
            $text = $b->get($screen)->text();
            self::assertStringContainsString('tem uma mudança desta página que ainda não foi ao ar: Textos novos.', $text);
            self::assertMatchesRegularExpression('/agendou para .+ uma mudança desta página: Texto de janeiro\./', $text);
            self::assertStringNotContainsString('Outra página', $text);
            self::assertStringContainsString('/painel/historico/' . $open['Textos novos'], $b->body());
        }
        self::change($b, $url, ['html' => 'Texto da pessoa']);
        self::assertSame('revision_conflict', Data::str(self::$site->call('changeset_publish', ['changeset_id' => $open['Textos novos']])->data, 'error.code'), 'é o que o aviso diz');
        foreach ($open as $cs) {
            self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
        }
        self::assertStringNotContainsString('ainda não foi ao ar', $b->get($url)->text());
    }

    public function testTheAgentIsToldAboutFieldsWithoutATitle(): void
    {
        $cs = Data::str(self::$site->ok('changeset_open', ['title' => 'Componente', 'reason' => 'Teste.']), 'changeset_id');
        $save = static fn (array $title): array => self::$site->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/horario', 'label' => 'Horário', 'template' => '<p>{{ props.text }}</p>', 'example' => ['text' => 'Das 8h às 18h'], 'schema' => ['type' => 'object', 'properties' => ['text' => ['type' => 'string'] + $title, 'code' => ['type' => 'string', 'kind' => 'html'], 'items' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['day' => ['type' => 'string']]]] + $title]]]);
        self::assertStringContainsString('text, items, items.day.', implode(Data::strings($save([]), 'warnings')), 'avisa, e salva mesmo assim');
        self::assertStringContainsString('schema: items.day.', implode(Data::strings($save(['title' => 'Texto']), 'warnings')));
        self::$site->ok('changeset_discard', ['changeset_id' => $cs]);
    }
}
