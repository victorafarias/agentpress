<?php

declare(strict_types=1);

/**
 * Site para os testes de navegador: Casa Aroeira e uma página com todos os blocos do núcleo.
 * Uso: php preparar.php <pasta de dados> <banco> <endereço> <ponto de partida | vazio>
 */

use AgentPress\Audit\Actor;
use AgentPress\Installer\Setup;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Kernel;
use AgentPress\Kernel\Paths;
use AgentPress\Media\MediaLibrary;
use AgentPress\Queue\Queue;
use AgentPress\Security\Passwords;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Tests\Avaliado;
use AgentPress\Tests\Site;
use AgentPress\Theme\Components;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
[, $dir, $db, $url, $theme] = $argv;
Site::pdo()->exec("CREATE DATABASE `$db` CHARACTER SET utf8mb4");
if ($theme === 'vazio') {
    exit;
}
mkdir($dir, 0o777, true);
[$host, $port] = explode(':', getenv('AP_TEST_DB') ?: 'mysql:3306');
$paths = new Paths($root, $root . '/public', $dir);
$values = Setup::config($url, ['host' => $host, 'port' => (int) $port, 'name' => $db, 'user' => 'root', 'prefix' => 'ap_'], getenv('AP_TEST_DB_PASSWORD') ?: 'raiz');
[$c, $owner] = Setup::run($paths, $values, [
    'locale' => 'pt-BR', 'site' => ['name' => 'Casa Aroeira', 'locale' => 'pt-BR', 'timezone' => 'America/Sao_Paulo', 'starter' => 'nenhum'],
    'account' => ['name' => 'Rita', 'email' => 'rita@example.com'], 'password_hash' => Passwords::hash(Site::PASSWORD),
    'privacy' => ['controller' => 'Casa Aroeira Ltda', 'contact' => 'rita@example.com', 'consent' => true],
]);
Config::write($paths->config(), $values);
$s = new Avaliado($c, $owner, $paths);
$s->casa()->guests(fn (string $t, array $a): array => $s->ok($t, $a));

$im = imagecreatetruecolor(1200, 800);
for ($y = 0; $y < 800; ++$y) {
    imageline($im, 0, $y, 1200, $y, (int) imagecolorallocate($im, 90 + intdiv($y, 8), 120, 110));
}
ob_start();
imagejpeg($im, null, 80);
$photo = Kernel::service($c, MediaLibrary::class)->add((string) ob_get_clean(), 'serra.jpg', 'Serra coberta de neblina', '', null, Actor::system())->publicId;

$cs = Data::str($s->ok('changeset_open', ['title' => 'Página com todos os blocos', 'reason' => 'Teste de navegador']), 'changeset_id');
$theme !== 'base' && $s->ok('theme_update', ['changeset_id' => $cs] + Json::map((string) file_get_contents("$root/themes/base/starters/$theme.json")));
// Página de campanha: outras cores, sem topo nem rodapé, com um cadastro que envia a uma API. O final .invalid nunca existe: o envio falha sem sair daqui.
$s->get(Settings::class)->set('forms.remote_hosts', 'api.casa.invalid');
$s->ok('theme_update', ['changeset_id' => $cs, 'variants' => ['escuro' => ['color' => ['background' => '#111111', 'surface' => '#1c1c1c', 'text' => '#f5f5f5', 'text_soft' => '#b8b8b8', 'line' => '#4a4a4a', 'primary' => '#d4af37', 'on_primary' => '#111111', 'accent' => '#d4af37', 'on_accent' => '#111111']]]]);
$s->ok('form_save', ['changeset_id' => $cs, 'form' => 'cadastro', 'name' => 'Criar conta', 'submit' => 'Criar conta', 'store_submissions' => false, 'remote_action' => ['url' => 'https://api.casa.invalid/cadastro'], 'fields' => [
    ['name' => 'nome', 'type' => 'text', 'label' => 'Nome', 'required' => true],
    ['name' => 'celular', 'type' => 'phone', 'label' => 'Celular com DDD', 'mask' => '(00) 0000-0000|(00) 00000-0000'],
    ['name' => 'senha', 'type' => 'password', 'label' => 'Senha', 'required' => true, 'min_length' => 8, 'error_message' => 'Use pelo menos 8 caracteres.', 'toggle' => true],
]]);
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Campanha de inverno', 'path' => '/campanha', 'theme_variant' => 'escuro', 'hide_header' => true, 'hide_footer' => true, 'blocks' => [['component' => 'core/form', 'props' => ['form' => 'cadastro', 'title' => 'Crie sua conta']]]]);
// Quem visita troca entre as cores do site e as da campanha.
$s->ok('theme_update', ['changeset_id' => $cs, 'switch' => ['between' => ['default', 'escuro']]]);
$blocks = [];
foreach (Kernel::service($c, Components::class)->all() as $h => $def) {
    $props = Components::fillImages(Data::map($def, 'example'), Data::map($def, 'schema'), $photo);
    // Sem isto a página iria embora no meio do teste.
    $h === 'core/redirect' && $props['automatic'] = false;
    $blocks[] = ['component' => $h, 'props' => $props] + (in_array($h, ['core/columns', 'core/group', 'core/layout', 'core/dialog'], true) ? ['children' => [
        ['component' => 'core/text', 'props' => ['html' => '<p>Texto na primeira parte, com um <a href="/contato">link</a>.</p>']], ['component' => 'core/image', 'props' => ['image' => $photo]],
    ]] : []);
}
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Todos os blocos', 'path' => '/blocos', 'blocks' => $blocks]);
// Estilo de aplicativo: barra no topo, menu lateral preso e um bloco flutuante, sobre fundos próprios.
$long = static fn (string $t, int $n): array => ['component' => 'core/text', 'props' => ['html' => "<h2>$t</h2>" . str_repeat('<p>Um parágrafo para a página rolar, com um <a href="/contato">link no meio</a> dele.</p>', $n)]];
$s->ok('icon_save', ['changeset_id' => $cs, 'icon' => 'folha', 'label' => 'Folha', 'color' => 'original', 'svg' => '<svg viewBox="0 0 24 24"><defs><linearGradient id="v"><stop offset="0" stop-color="#1b5e3a"/><stop offset="1" stop-color="#0b3d24"/></linearGradient></defs><path fill="url(#v)" d="M4 20C4 10 10 4 20 4c0 10-6 16-16 16z"/></svg>']);
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Área do hóspede', 'path' => '/aplicativo', 'hide_header' => true, 'page_style' => ['background' => ['from' => '#eef3ee', 'to' => '#ffffff', 'angle' => 90], 'width' => 'wide', 'spacing' => 'compact'], 'blocks' => [
    ['id' => 'topo', 'component' => 'core/text', 'props' => ['html' => '<p>A recepção não abre no domingo.</p>'], 'style' => ['position' => 'top_bar', 'background' => 'primary', 'text_align' => 'center']],
    ['id' => 'moldura', 'component' => 'core/layout', 'props' => ['arrangement' => 'sidebar-left', 'sidebar' => 'app'], 'children' => [
        ['id' => 'lado', 'component' => 'core/nav', 'props' => ['label' => 'Seções da conta', 'phone' => 'row', 'items' => [['label' => 'Reservas', 'href' => '/aplicativo', 'icon' => 'calendar'], ['label' => 'Jardim', 'href' => '/a-casa', 'icon' => 'folha'], ['label' => 'Falar com a pousada', 'href' => '/contato', 'icon' => 'mail']]]],
        ['id' => 'miolo', 'component' => 'core/group', 'props' => new stdClass(), 'children' => [$long('Reservas', 40), ['id' => 'destaque', 'component' => 'core/cta', 'props' => ['title' => 'Fique mais uma noite', 'action' => ['label' => 'Ver datas', 'href' => '/quartos']], 'style' => ['background' => ['from' => '#12351f', 'to' => '#285a41', 'angle' => 135], 'radius' => 'large', 'shadow' => 'medium', 'border' => 'thin', 'phone' => ['padding' => 'small']]]]],
    ]],
    ['id' => 'flutua', 'component' => 'core/text', 'props' => ['html' => '<p><a href="/contato">Fale com a gente</a></p>'], 'style' => ['position' => 'floating']],
]]);
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Conta criada', 'path' => '/conta-criada', 'hide_header' => true, 'hide_footer' => true, 'seo' => ['title' => 'Conta criada', 'title_exact' => true], 'blocks' => [
    ['component' => 'core/redirect', 'props' => ['to' => '/contato?origem=site', 'title' => 'Tudo certo', 'text' => 'Vamos abrir a página de contato.', 'button' => 'Abrir agora', 'delay' => 4, 'keep_campaign' => true, 'keep_params' => ['oppref']]],
]]);
// Tudo que o navegador faz sozinho: textos por parâmetro, janela, barra que recolhe, faixa, chamada que espera, conversa e campanha nos links.
$text = static fn (string $html): array => ['component' => 'core/text', 'props' => ['html' => $html]];
$s->get(Settings::class)->set('links.campaign_hosts', 'app.casa.invalid');
$s->get(Settings::class)->set('links.campaign_params', 'oppref');
$s->get(Settings::class)->set('links.campaign_cookies', 'gclid=casa_gclid, _fbp');
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Interativa', 'path' => '/interativa', 'hide_header' => true, 'hide_footer' => true, 'blocks' => [
    ['id' => 'app', 'component' => 'core/layout', 'props' => ['sidebar' => 'app', 'collapsible' => 'icons', 'phone_sidebar' => 'drawer', 'drawer_button' => 'Conversas', 'height' => 'screen'], 'children' => [
        ['id' => 'lado', 'component' => 'core/nav', 'props' => ['label' => 'Aplicativo', 'items' => [['label' => 'Criar conta', 'href' => '#cadastro', 'icon' => 'mail'], ['label' => 'Quartos', 'href' => '/quartos', 'icon' => 'folha']]]],
        ['id' => 'miolo', 'component' => 'core/group', 'props' => new stdClass(), 'children' => [
            ['id' => 'abre', 'component' => 'core/hero', 'props' => ['title' => 'Descanse na serra', 'text' => 'Para todo mundo.', 'layout' => 'plain'], 'by_param' => ['param' => 'a', 'cases' => ['familia' => ['title' => 'Traga as crianças'], 'casal' => ['title' => 'Só vocês dois', 'text' => 'Sem pressa.']]]],
            ['id' => 'conversa', 'component' => 'core/chat-demo', 'props' => ['label' => 'Sua pergunta', 'answer' => '<p>Boa pergunta. Isto é uma demonstração.</p>', 'invite_title' => 'Continue a conversa', 'action' => ['label' => 'Criar conta agora', 'href' => 'https://app.casa.invalid/entrar'], 'question_param' => 'q', 'suggestions' => ['Aceita cachorro?']]],
        ]],
    ]],
    ['id' => 'cores', 'component' => 'core/theme-toggle', 'props' => new stdClass()],
    ['id' => 'fotos', 'component' => 'core/image', 'props' => ['image' => $photo, 'image_dark' => $photo]],
    ['id' => 'faixa', 'component' => 'core/cards', 'props' => ['title' => 'Quem já veio', 'layout' => 'marquee', 'items' => [['title' => 'Marta', 'badge' => 'Em breve'], ['title' => 'Nilo'], ['title' => 'Joana']]]],
    ['id' => 'capa', 'component' => 'core/layout', 'props' => ['arrangement' => '1-1'], 'style' => ['width' => 'full', 'min_height' => 'half', 'background_image' => ['media' => $photo, 'overlay' => ['color' => ['from' => '#0b3d24', 'to' => '#000000', 'angle' => 90], 'opacity' => 75]]], 'children' => [$text('<h2>Escreva para nós</h2><p>Com um <a href="/contato">link</a> no texto.</p>'), ['component' => 'core/form', 'props' => ['form' => 'cadastro']]]],
    ['id' => 'saida', 'keep_campaign' => true] + $text('<p><a href="https://fora.casa.invalid/ver?utm_source=fixo">Sair com a campanha</a></p>'),
    ['id' => 'comum'] + $text('<p><a href="https://outro.casa.invalid/ver">Sair sem nada</a> e <a href="/contato">contato</a></p>' . str_repeat('<p>Mais um parágrafo, para a página rolar.</p>', 30)),
    ['id' => 'cadastro', 'component' => 'core/dialog', 'props' => ['title' => 'Crie sua conta', 'kind' => 'drawer-right'], 'children' => [$text('<p>Leva um minuto. <a href="/contato">Fale com a gente</a> se precisar.</p>')]],
    ['id' => 'chamada', 'component' => 'core/text', 'props' => ['html' => '<p><a href="#cadastro">Reservar agora</a></p>'], 'style' => ['position' => 'floating', 'corner' => 'bottom_bar', 'appear' => 'after_first', 'hide_on' => ['tablet', 'desktop'], 'background' => 'primary']],
]]);
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Confirme', 'path' => '/confirme', 'blocks' => [
    ['component' => 'core/hero', 'props' => ['title' => 'Quase lá', 'layout' => 'plain'], 'by_param' => ['param' => 'passo', 'cases' => ['verify-email' => ['title' => 'Confirme o seu e-mail']]]], $text('<p>Enviamos um link para {form:email|o seu e-mail}.</p>'),
]]);
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Abrindo a loja', 'path' => '/abrir-loja', 'hide_header' => true, 'blocks' => [
    ['component' => 'core/redirect', 'props' => ['to' => '/contato?id=app', 'button' => 'Abrir agora', 'delay' => 1, 'param_map' => ['referrer' => 'oppref={oppref}'], 'replace' => true]],
]]);
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Mudada pela tela', 'path' => '/mudada', 'blocks' => [
    ['component' => 'core/layout', 'props' => ['arrangement' => '2-1'], 'children' => [$long('Texto', 2), ['component' => 'core/nav', 'props' => ['label' => 'Veja também', 'items' => [['label' => 'Contato', 'href' => '/contato', 'icon' => 'folha']]], 'style' => ['background' => 'accent', 'position' => 'sticky']]]],
]]);
// Os textos desta página mudam pela tela do painel.
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Textos da tela', 'path' => '/textos', 'blocks' => [
    $text("<h2>Antes de vir</h2><p>Com um <a href=\"/contato\">link</a>,\numa quebra e um sinal &amp; de e.</p><ul><li>Um</li><li>Dois</li></ul>"),
    ['component' => 'core/faq', 'props' => ['title' => 'Dúvidas', 'items' => [['question' => 'Aceitam animais?', 'answer' => '<p>Sim, <strong>até dois</strong> por quarto.</p>'], ['question' => 'Tem estacionamento?', 'answer' => "<p>Sim.</p>\n<p>Sem custo.</p>"]]]],
    ['component' => 'core/pricing', 'props' => ['items' => [['name' => 'Diária', 'price' => 'R$ 420', 'features' => ['Casal', 'Café'], 'action' => ['label' => 'Reservar', 'href' => '/contato'], 'highlighted' => true]]]],
]]);
// Tela cheia: só os blocos, do primeiro ao último ponto da tela.
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Tela cheia', 'path' => '/tela', 'canvas_mode' => true, 'blocks' => [
    ['id' => 'primeiro', 'component' => 'core/text', 'props' => ['html' => '<h2>Do topo</h2><p>Com um <a href="/contato">link</a>.</p>'], 'style' => ['background' => 'primary', 'padding' => 'medium']],
    ['id' => 'meio', 'component' => 'core/hero', 'props' => ['title' => 'Sem moldura', 'layout' => 'plain']],
    ['id' => 'ultimo', 'component' => 'core/text', 'props' => ['html' => '<p>Até o fim. ' . str_repeat('Mais uma frase para a página passar da altura da tela. ', 60) . '</p>'], 'style' => ['background' => 'primary', 'padding' => 'medium']],
]]);
foreach (['/medida' => 'Página medida', '/medida-fim' => 'Pedido feito', '/conteiner' => 'Página com contêiner', '/conteiner-dois' => 'Contêiner e anúncio direto'] as $path => $title) {
    $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => $title, 'path' => $path, 'blocks' => [$long($title, 3)]]);
}
// Tudo que pode virar um evento: um clique, a rolagem e um formulário.
$s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Página de eventos', 'path' => '/eventos', 'blocks' => [
    ['id' => 'plano', 'component' => 'core/cta', 'props' => ['title' => 'Plano anual', 'action' => ['label' => 'Assinar', 'href' => '#plano']]], $long('Página de eventos', 160), ['component' => 'core/form', 'props' => ['form' => 'cadastro']],
]]);
if ($theme === 'litoral') {
    // A moldura que o tema decide: cabeçalho que fica na tela, botão do aviso preso a um canto e uma regra para o site inteiro.
    $s->ok('theme_update', ['changeset_id' => $cs, 'shape' => ['header_position' => 'sticky', 'top_space' => 'small'], 'cookie_button' => ['position' => 'bottom_right'], 'base_css' => '.etiqueta { letter-spacing: 3px; word-spacing: 3px; text-indent: 3px; }', 'custom_css' => '.site-topo { box-shadow: 0 1px 0 var(--linha); } .etiqueta { word-spacing: 5px; }']);
    // As duas folhas do site em volta do CSS de um componente, em uma página que tem o próprio cabeçalho.
    $s->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/etiqueta', 'label' => 'Etiqueta', 'template' => '<p class="etiqueta">{{ props.text }}</p>', 'css' => '.etiqueta { letter-spacing: 1px; word-spacing: 1px; }', 'schema' => ['type' => 'object', 'properties' => ['text' => ['type' => 'string', 'title' => 'Texto']]], 'example' => ['text' => 'Aberto agora']]);
    $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Cabeçalho próprio', 'path' => '/cabecalho-proprio', 'page_style' => ['header_position' => 'fixed', 'top_space' => 'none'], 'blocks' => [['component' => 'site/etiqueta', 'props' => ['text' => 'Aberto agora']], $long('A casa', 40)]]);
    $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Abertura com foto', 'path' => '/abertura', 'blocks' => [['component' => 'core/hero', 'props' => ['title' => 'Acorde vendo a serra', 'text' => 'Doze quartos e café até as onze.', 'layout' => 'overlay', 'image' => $photo]], $long('A casa', 40)]]);
    // Um tema com submenu: ele abre por cima da página e precisa fechar com Escape.
    $s->ok('menu_save', ['changeset_id' => $cs, 'handle' => 'principal', 'label' => 'Principal', 'items' => [
        ['label' => 'Quartos', 'href' => '/quartos', 'children' => [['label' => 'Quarto Ipê', 'href' => '/quartos/quarto-ipe']]], ['label' => 'Como chegar', 'href' => '/como-chegar'], ['label' => 'Contato', 'href' => '/contato'],
    ]]);
}
$s->ok('changeset_publish', ['changeset_id' => $cs]);
Kernel::service($c, Queue::class)->work(20);
if ($theme === 'serra') {
    // Serviços de fora, só nas páginas deles: o teste responde no lugar das empresas, e nada sai daqui.
    $only = ['hosts' => ['localhost'], 'routes' => ['/medida*']];
    // Os mesmos eventos em um serviço de cada tipo.
    $events = [
        ['on' => 'pageview', 'name' => 'lp_view', 'params' => ['source' => '{query:utm_source}', 'term' => '{query:utm_term}', 'page' => 'em {path}']],
        ['on' => 'scroll', 'depths' => [25, 50, 100], 'name' => 'lp_scroll', 'params' => ['depth' => '{depth}']],
        ['on' => 'click', 'selector' => '[data-cta]', 'name' => 'cta_click', 'params' => ['section' => '{attr:data-cta}', 'plan' => '{attr:data-plan}']],
        ['on' => 'click', 'selector' => '#plano a', 'name' => 'plan_click', 'once' => true],
        ['on' => 'form_start', 'name' => 'lead_start', 'params' => ['form_id' => '{form}']],
        ['on' => 'form_submit', 'form' => 'cadastro', 'name' => 'Lead', 'params' => ['form_id' => '{form}']],
        ['on' => 'form_submit', 'form' => 'outro', 'name' => 'nunca'],
        ['on' => 'form_error', 'name' => 'lead_error', 'params' => ['form_id' => '{form}']],
        ['on' => 'custom', 'name' => 'begin_signup', 'params' => ['method' => 'email', 'page' => '{path}']],
        ['on' => 'custom', 'name' => 'fora_daqui', 'routes' => ['/outra']],
    ];
    // A página tem um campo de senha: sem a permissão de cada serviço, nenhum carregaria nela.
    $seen = ['routes' => ['/eventos*'], 'password_pages' => true, 'events' => $events] + $only;
    $s->ok('settings_update', ['settings' => ['integrations.tracking' => [
        ['id' => 'visitas', 'provider' => 'google_tag', 'config' => ['measurement_id' => 'G-TESTE12345']] + $only,
        ['id' => 'anuncios', 'provider' => 'google_ads', 'config' => ['measurement_id' => 'AW-123456789'], 'events' => [['name' => 'conversion', 'routes' => ['/medida-fim'], 'params' => ['send_to' => 'AW-123456789/abc']]]] + $only,
        ['id' => 'meta', 'provider' => 'meta_pixel', 'config' => ['pixel_id' => '123456789012345'], 'events' => [['name' => 'Lead', 'routes' => ['/medida-fim'], 'params' => ['value' => 10]]]] + $only,
        ['id' => 'tiktok', 'provider' => 'tiktok_pixel', 'config' => ['pixel_id' => 'C4TESTETESTE12345678']] + $only,
        ['id' => 'proprio', 'provider' => 'custom', 'config' => ['name' => 'Medidor', 'script_url' => 'https://medidor.casa.invalid/m.js', 'attributes' => ['data-chave' => 'abc'], 'data' => ['plano' => 'anual']]] + $only,
        ['id' => 'conteiner', 'provider' => 'google_tag_manager', 'config' => ['container_id' => 'GTM-TESTE12', 'services' => ['google_tag', 'meta_pixel'], 'others' => [['name' => 'Medidor', 'origins' => ['script' => ['https://medidor.casa.invalid']]]]], 'events' => [['name' => 'comprou', 'params' => ['valor' => 10]]], 'routes' => ['/conteiner*']] + $only,
        ['id' => 'anuncios-dois', 'provider' => 'google_ads', 'config' => ['measurement_id' => 'AW-987654321'], 'routes' => ['/conteiner-dois']] + $only,
        ['id' => 'ev-visitas', 'provider' => 'google_tag', 'config' => ['measurement_id' => 'G-EVENTOS123', 'linker_domains' => ['loja.casa.invalid']]] + $seen,
        ['id' => 'ev-anuncios', 'provider' => 'google_ads', 'config' => ['measurement_id' => 'AW-555555555', 'linker_domains' => ['ajuda.casa.invalid', 'loja.casa.invalid']]] + $seen,
        ['id' => 'ev-conteiner', 'provider' => 'google_tag_manager', 'config' => ['container_id' => 'GTM-EVENTOS', 'services' => ['google_ads']]] + $seen,
        ['id' => 'ev-meta', 'provider' => 'meta_pixel', 'config' => ['pixel_id' => '555555555555555']] + $seen,
        ['id' => 'ev-tiktok', 'provider' => 'tiktok_pixel', 'config' => ['pixel_id' => 'C5EVENTOSEVENTOS1234']] + $seen,
        ['id' => 'ev-plausible', 'provider' => 'plausible', 'config' => ['domain' => 'casa.invalid', 'script_url' => 'https://plausible.casa.invalid/p.js']] + $seen,
        ['id' => 'ev-matomo', 'provider' => 'matomo', 'config' => ['url' => 'https://matomo.casa.invalid', 'site_id' => '7']] + $seen,
        ['id' => 'ev-proprio', 'provider' => 'custom', 'config' => ['name' => 'Medidor', 'script_url' => 'https://medidor.casa.invalid/e.js']] + $seen,
    ]]]);
    // Pessoas: um membro de cada situação e algumas mensagens, para as telas terem o que mostrar.
    $s->get(Settings::class)->set('members.registration', true);
    foreach (['Marta Reis' => 'marta', 'Nilo Dias' => 'nilo'] as $name => $user) {
        $s->ok('member_save', ['email' => "$user@example.com", 'name' => $name] + ($user === 'marta' ? ['groups' => [['group' => 'hospedes', 'until' => date('Y-m-d', time() + 5 * 86400)]]] : []));
    }
    $s->db()->update('members', ['password_hash' => Passwords::hash(Site::PASSWORD), 'status' => 'active', 'email_verified_at' => AgentPress\Support\Clock::sql()], ['email' => 'marta@example.com']);
    $s->message('Joana Prado', 'joana@example.com', 'Vocês têm quarto para duas pessoas no carnaval? Vamos com um cachorro pequeno.');
    $s->message('Caio Lins', 'caio@example.com', "Quero saber o preço do quarto Manacá.\nObrigado!");
    // Plugins: um em observação, com scripts de duas categorias; um que falhou no ar; um só escrito.
    $files = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/tests/plugins/recados", FilesystemIterator::SKIP_DOTS)) as $f) {
        $files[] = ['path' => str_replace('\\', '/', substr((string) $f, strlen("$root/tests/plugins/recados/"))), 'text' => (string) file_get_contents((string) $f)];
    }
    $s->ok('plugin_write', ['plugin' => 'recados', 'files' => $files]);
    $s->ok('plugin_activate', ['plugin' => 'recados']);
    foreach (['previsao' => 'Previsão do tempo', 'reservas' => 'Reservas'] as $slug => $name) {
        $s->ok('plugin_write', ['plugin' => $slug, 'files' => [
            ['path' => 'plugin.json', 'text' => Json::encode(['name' => $name, 'version' => '1.0.0', 'api' => '1.0', 'description' => 'Só para os testes.'])],
            ['path' => 'plugin.php', 'text' => 'namespace Plugin\\' . ucfirst($slug) . '; return new class implements \\AgentPress\\Plugin\\Plugin { public function register(\\AgentPress\\Plugin\\Registry $r): void {} };'],
        ]]);
    }
    $s->ok('plugin_activate', ['plugin' => 'previsao']);
    $p = $s->db()->row('SELECT id, active_version_id FROM {plugins} WHERE slug = ?', ['previsao']) ?? [];
    $s->get(AgentPress\Plugins\Lifecycle::class)->failed(['plugin_id' => $p['id'], 'version_id' => $p['active_version_id'], 'kind' => 'fatal', 'message' => 'Call to undefined function chuva()', 'file' => 'plugin.php', 'line' => 1, 'point' => 'component previsao/semana', 'path' => '/como-chegar']);
    // As três regras do guia sobre as folhas de estilo: na base, nos ajustes e no componente de um plugin.
    $s->ok('plugin_write', ['plugin' => 'aparelho', 'files' => [
        ['path' => 'plugin.json', 'text' => Json::encode(['name' => 'Aparelho', 'version' => '1.0.0', 'api' => '1.0', 'description' => 'Só para os testes.'])],
        ['path' => 'plugin.php', 'text' => 'namespace Plugin\\Aparelho; return new class implements \\AgentPress\\Plugin\\Plugin { public function register(\\AgentPress\\Plugin\\Registry $r): void {} };'],
        ['path' => 'components/fone/component.json', 'text' => Json::encode(['label' => 'Fone', 'description' => 'Mostra três telas.', 'schema' => ['type' => 'object', 'properties' => new stdClass()], 'example' => new stdClass()])],
        ['path' => 'components/fone/template.twig', 'text' => '<div><p class="jrn-fone">sem variação</p><p class="jrn-fone jrn-fone--dia">dia</p><p class="jrn-fone jrn-fone--noite">noite</p></div>'],
        ['path' => 'components/fone/style.css', 'text' => '.jrn-fone { --l: 250px; width: var(--l); } .jrn-fone::before { content: ", "; }'],
    ]]);
    $s->ok('plugin_activate', ['plugin' => 'aparelho']);
    $cs = Data::str($s->ok('changeset_open', ['title' => 'Mural de recados']), 'changeset_id');
    $s->ok('theme_update', ['changeset_id' => $cs, 'base_css' => '.jrn-fone.jrn-fone--dia { --l: min(23vw, calc(72vh * .4611), 330px); } .jrn-fone.jrn-fone--noite.jrn-fone--noite { --l: 200px; }', 'custom_css' => ':where(.miolo--canvas) .jrn-fone { --l: 300px; }']);
    foreach (['/folhas' => false, '/folhas-em-tela-cheia' => true] as $path => $canvas) {
        $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Folhas', 'path' => $path, 'canvas_mode' => $canvas, 'blocks' => [['component' => 'aparelho/fone', 'props' => new stdClass()]]]);
    }
    // Uma página sem moldura, com navegação própria e o próprio link para pular ao conteúdo.
    $s->ok('component_save', ['changeset_id' => $cs, 'handle' => 'site/vitrine', 'label' => 'Vitrine', 'template' => '<a class="pular" href="#{{ block.id }}-inicio">Ir para o conteúdo</a><nav aria-label="Vitrine"><a href="/quartos">Quartos</a></nav><div id="{{ block.id }}-inicio" tabindex="-1"><h2>Acorde vendo a serra</h2><p><a href="/contato">Fale com a pousada</a></p></div>', 'capabilities' => ['skip-link']]);
    $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Vitrine', 'path' => '/vitrine', 'canvas_mode' => true, 'blocks' => [['component' => 'site/vitrine', 'props' => new stdClass()]]]);
    $s->ok('content_create', ['changeset_id' => $cs, 'type' => 'page', 'title' => 'Mural', 'path' => '/mural', 'blocks' => [['component' => 'recados/mural', 'props' => ['title' => 'Recados']]]]);
    $s->ok('changeset_publish', ['changeset_id' => $cs]);
    // Visitas nos últimos dias, para as telas de indicadores terem o que mostrar.
    $days = Kernel::service($c, AgentPress\Analytics\Days::class);
    $from = AgentPress\Analytics\Days::add($days->today(), -12);
    (new AgentPress\Tests\Traffic($c, ['/', '/quartos', '/contato', '/a-casa'], '', 5))->run($from, AgentPress\Analytics\Days::add($days->today(), -1), static fn (string $d): int => 5);
    foreach (AgentPress\Analytics\Days::between($from, $days->today()) as $d) {
        Kernel::service($c, AgentPress\Analytics\Summaries::class)->recompute($d);
    }
}
