<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Analytics\ConsentNotice;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Settings\Settings;
use AgentPress\Site\Addresses;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Support\Data;
use Psr\Log\LoggerInterface;

/** Monta blocos, modelos e a moldura do site. */
final class Renderer
{
    /** @var array<string, string> CSS dos modelos usados */
    private array $extraCss = [];

    /** Blocos que pintam o próprio fundo, e a opção que decide a cor dele. */
    private const PAINTED = ['core/cta' => 'tone', 'core/group' => 'background'];
    /** Blocos que só fazem o que prometem com o script dos blocos interativos. Sem ele, mostram o conteúdo de outro jeito. */
    private const INTERACTIVE = ['core/dialog', 'core/theme-toggle', 'core/chat-demo'];
    /** Texto que um formulário deste site deixou para a página seguinte: {form:email|seu e-mail}. */
    private const TOKEN = '/\{form:([A-Za-z_][A-Za-z0-9_.-]{0,59})(?:\|([^{}<>]{0,200}))?\}/';

    public function __construct(
        private readonly Components $components,
        private readonly Templates $templates,
        private readonly Themes $themes,
        private readonly Sandbox $sandbox,
        private readonly TemplateFunctions $functions,
        private readonly Settings $settings,
        private readonly Config $config,
        private readonly Paths $paths,
        private readonly LoggerInterface $log,
        private readonly ComponentData $data,
        private readonly Fonts $fonts,
        private readonly Addresses $addresses,
    ) {
    }

    /** Começa uma página. Tudo que for montado depois é anotado neste estado. */
    public function begin(PageState $s): void
    {
        $this->functions->state = $s;
        $this->functions->inner = null;
        $this->functions->body = '';
        $this->extraCss = [];
        $s->tag('settings', 'theme');
    }

    /** @param list<array<string, mixed>> $tree */
    public function blocks(array $tree): string
    {
        $out = '';
        foreach ($tree as $b) {
            $out .= $this->block($b);
        }

        return $out;
    }

    /** @param array<string, mixed> $b */
    private function block(array $b): string
    {
        $s = $this->functions->state;
        $handle = Data::str($b, 'component');
        $s->tag('component:' . $handle);
        $before = $this->functions->inner;
        try {
            $def = $this->components->find($handle) ?? throw new TemplateError('unknown component "' . $handle . '"');
            $html = $this->component($handle, $def, $b);
            $html .= trim($html) === '' ? '' : $this->cases($handle, $def, $b);
        } catch (TemplateError $e) {
            $s->errors[] = $handle . ' (' . Data::str($b, 'id') . '): ' . $e->getMessage();
            $this->log->warning('Bloco não exibido: ' . $handle, ['motivo' => $e->getMessage(), 'linha' => $e->atLine]);

            // No ar, o bloco com defeito some e o resto da página continua. Na prévia, o motivo aparece.
            return $s->preview ? '<div class="bloco bloco-erro"><p><strong>' . htmlspecialchars($handle) . '</strong>: ' . htmlspecialchars($e->getMessage()) . '</p></div>' : '';
        } finally {
            $this->functions->inner = $before;
        }
        if (trim($html) === '') {
            return '';
        }
        $s->components[$handle] = true;
        $extra = Data::str($b, 'props.width');
        $style = Data::map($b, 'style');
        if ($style !== []) {
            $s->blockStyles[BlockStyle::name($style)] = $style;
        }
        $photo = Data::str($style, 'background_image.media');
        if ($photo !== '') {
            $this->functions->photo($photo);
        }
        $bar = Data::str($style, 'position') === 'top_bar';
        $s->needsScript = $s->needsScript || $bar;
        $html = $this->told($html);
        $marks = $bar ? ' data-barra' : (Data::str($style, 'position') === 'floating' ? ' data-flutua' : '');
        if (Data::bool($b, 'keep_campaign')) {
            $marks .= ' data-campanha';
            $s->interactive = true;
        }
        if (Data::str($style, 'appear') === 'after_first') {
            $marks .= ' data-aparece';
            $s->interactive = true;
        }
        if (Data::map($b, 'by_param') !== []) {
            $marks .= ' data-por="' . htmlspecialchars(Data::str($b, 'by_param.param')) . '"';
        }

        return '<div class="bloco k-' . Components::id($handle) . (in_array($extra, ['narrow', 'wide', 'full'], true) ? ' larga-' . $extra : '') . ($style === [] ? '' : ' ' . BlockStyle::name($style)) . '"' . $marks . ' id="' . htmlspecialchars(Data::str($b, 'id')) . '">' . $html . '</div>';
    }

    /**
     * As outras versões do bloco, uma por valor do parâmetro. Ficam fora da página até o script escolher uma:
     * a página em cache é igual para todos, e buscadores e quem está sem script veem a versão padrão.
     *
     * @param array<string, mixed> $def
     * @param array<string, mixed> $b
     *
     * @throws TemplateError
     */
    private function cases(string $handle, array $def, array $b): string
    {
        $out = '';
        foreach (Data::map($b, 'by_param.cases') as $value => $changes) {
            $this->functions->state->interactive = true;
            $out .= '<template data-caso="' . htmlspecialchars((string) $value) . '">' . $this->component($handle, $def, ['props' => array_replace(Data::map($b, 'props'), Data::toMap($changes))] + $b) . '</template>';
        }

        return $out;
    }

    /**
     * Troca {form:email|seu e-mail} pelo texto padrão, marcado para o script preencher com o que o formulário deixou neste navegador.
     * O valor nunca passa pelo servidor. Dentro de um atributo fica só o texto padrão.
     */
    private function told(string $html): string
    {
        if (!str_contains($html, '{form:')) {
            return $html;
        }
        $out = '';
        foreach (preg_split('/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html] as $n => $part) {
            $out .= preg_replace_callback(self::TOKEN, fn (array $m): string => $n % 2 === 1 ? $m[2] ?? '' : '<span data-visita="' . $m[1] . '">' . ($m[2] ?? '') . '</span>', $part);
        }
        $this->functions->state->interactive = true;

        return $out;
    }

    /**
     * @param array<string, mixed> $def
     * @param array<string, mixed> $b
     *
     * @throws TemplateError
     */
    private function component(string $handle, array $def, array $b): string
    {
        $props = self::defaults(Data::map($b, 'props'), Data::map($def, 'schema'));
        if ($handle === 'core/html') {
            return '<div class="prosa livre">' . $this->functions->free(Data::str($props, 'html')) . '</div>';
        }
        if (isset(self::PAINTED[$handle]) && Data::map($b, 'style') !== [] && isset(Data::map($b, 'style')['background'])) {
            // O fundo escolhido para o bloco vale no lugar do que ele pintaria por cima.
            $props[self::PAINTED[$handle]] = 'none';
        }
        if ($handle === 'core/redirect') {
            $this->leave($props);
        }
        $s = $this->functions->state;
        if (in_array($handle, self::INTERACTIVE, true) || ($handle === 'core/layout' && (Data::str($props, 'collapsible', 'no') !== 'no' || Data::str($props, 'phone_sidebar') === 'drawer'))) {
            $s->interactive = true;
        }
        if ($handle === 'core/layout' && Data::str($props, 'phone_sidebar') === 'drawer') {
            // A gaveta é a mesma de core/dialog, com o mesmo estilo.
            $s->components['core/dialog'] = true;
        }
        if ($handle === 'core/theme-toggle' && $this->functions->schemes() === []) {
            $s->errors[] = 'core/theme-toggle: the theme has no switch for the colors of this page. Set theme_update {"switch": {"between": ["default", "dark"]}}';
        }
        $to = $handle === 'core/chat-demo' ? Data::str($props, 'action.href') : '';
        if (str_starts_with($to, 'https://')) {
            // Sem script, a pergunta segue como formulário para o destino do botão, e a política de conteúdo o barraria.
            $s->allow('https://' . strtolower((string) parse_url($to, PHP_URL_HOST)), 'form-action');
        }
        $children = Data::maps($b, 'children');
        $this->functions->inner = $children === [] ? null : fn (): string => $this->blocks($children);

        // Só o componente de plugin pode ter dados que não são conteúdo do site: quem os calcula é o código dele.
        $data = ($def['source'] ?? '') === 'plugin' ? $this->data->data($handle, $props, $this->functions->state) : [];

        return $this->sandbox->render($this->components->compiled($handle)['template'], [
            'props' => $props, 'data' => $data, 'block' => ['id' => Data::str($b, 'id'), 'children' => count($children), 'sample' => Data::bool($b, 'sample')], 'site' => $this->site(), 'entry' => $this->functions->state->entry,
        ]);
    }

    /**
     * Anota que esta página leva a outra. O destino vem sempre do conteúdo gravado, nunca do endereço da visita.
     *
     * @param array<string, mixed> $props
     */
    private function leave(array $props): void
    {
        $s = $this->functions->state;
        $s->needsScript = true;
        // Com tempo para ler, só o script leva, porque só ele deixa cancelar (WCAG 2.2.1). Sem script fica o botão.
        if (Data::bool($props, 'automatic', true) && Data::int($props, 'delay', 5) === 0) {
            $s->refresh = '0;url=' . (HtmlCleaner::safeLink(Data::str($props, 'to')) ? $this->addresses->link(Data::str($props, 'to')) : '');
        }
    }

    /**
     * Um componente sozinho, para o catálogo e para component_save conferir.
     *
     * @param array<string, mixed> $props
     *
     * @throws TemplateError
     */
    public function preview(string $handle, array $props): string
    {
        $def = $this->components->find($handle) ?? throw new TemplateError('unknown component "' . $handle . '"');
        $this->functions->state->components[$handle] = true;

        return '<div class="bloco k-' . Components::id($handle) . '">' . $this->component($handle, $def, ['id' => 'exemplo', 'sample' => true, 'props' => Components::fillImages($props, Data::map($def, 'schema'), Components::EXAMPLE_IMAGE), 'children' => ($def['container'] ?? false) === true ? [
            ['id' => 'e1', 'component' => 'core/text', 'props' => ['html' => '<p>1</p>']], ['id' => 'e2', 'component' => 'core/text', 'props' => ['html' => '<p>2</p>']],
        ] : []]) . '</div>';
    }

    /**
     * Preenche os valores padrão declarados no esquema.
     *
     * @param array<string, mixed> $props
     * @param array<string, mixed> $schema
     *
     * @return array<string, mixed>
     */
    private static function defaults(array $props, array $schema): array
    {
        foreach (Data::map($schema, 'properties') as $k => $p) {
            if (!array_key_exists($k, $props) && is_array($p) && array_key_exists('default', $p)) {
                $props[$k] = $p['default'];
            }
        }

        return $props;
    }

    /**
     * O miolo da página: modelo escolhido, com os blocos disponíveis em content().
     *
     * @param list<string> $names
     * @param array<string, mixed> $vars
     */
    public function template(array $names, array $vars, string $body = ''): string
    {
        $t = $this->templates->pick($names);
        $s = $this->functions->state;
        if ($names !== ['layout']) {
            $s->templates = $names;
        }
        foreach ($names as $n) {
            // Criar um modelo mais específico também muda a página.
            $s->tag('template:' . $n);
        }
        $this->functions->body = $body;
        try {
            $html = $this->sandbox->render($t['template'], $vars + ['site' => $this->site(), 'entry' => $s->entry, 'canvas' => $s->canvas]);
        } catch (TemplateError $e) {
            $s->errors[] = 'template ' . $t['name'] . ': ' . $e->getMessage();
            $this->log->error('Modelo com defeito: ' . $t['name'], ['motivo' => $e->getMessage(), 'linha' => $e->atLine]);
            // Modelo do site quebrado: a página volta para o do tema base, em vez de sair em branco.
            $base = $t['core'] ? null : $this->templates->base(self::baseOf($t['name']));
            $t['css'] = '';
            $html = $base === null ? $body : $this->sandbox->render($base, $vars + ['site' => $this->site(), 'entry' => $s->entry, 'canvas' => $s->canvas]);
        }
        if ($t['css'] !== '') {
            $this->extraCss[$t['id']] = $t['css'];
        }

        return $html;
    }

    private static function baseOf(string $name): string
    {
        return str_starts_with($name, 'archive') ? 'archive' : (str_starts_with($name, 'entry') || str_starts_with($name, 'custom-') ? 'entry' : $name);
    }

    /** @return array<string, mixed> */
    public function site(): array
    {
        $l = $this->settings->str('site.locale');
        $theme = $this->themes->current();
        $consent = $this->settings->bool('consent.enabled');

        return [
            'name' => $this->settings->str('site.name'), 'description' => $this->settings->str('site.description'), 'locale' => $l, 'home' => $this->config->basePath() . '/', 'url' => $this->config->url(),
            'logo' => $this->settings->str('site.logo'), 'logo_dark' => $this->settings->str('site.logo_dark'), 'theme_switch' => $this->functions->schemes() !== [], 'dark' => $this->functions->dark(), 'header_menu' => $this->settings->str('site.header_menu'), 'footer_menu' => $this->settings->str('site.footer_menu'), 'footer_text' => $this->settings->str('site.footer_text'),
            'search' => $this->config->href($l === 'en' ? '/search' : '/busca'), 'year' => gmdate('Y'), 'consent' => $consent, 'cookie_link' => $consent && !Frame::alone($theme),
            'policy' => $this->settings->str('privacy.policy_path') === '' ? '' : $this->config->basePath() . $this->settings->str('privacy.policy_path'),
            'header' => Data::str($theme, 'shape.header', 'side'), 'header_position' => Frame::own($theme, $this->functions->state, 'header_position') ?: Data::str($theme, 'shape.header_position', 'static'),
        ];
    }

    /** A variante de cor desta página. Se ela saiu do tema, a página usa as cores do site. */
    public function variant(): string
    {
        $name = $this->functions->state->variant;

        return isset(Data::map($this->themes->current(), 'variants')[$name]) ? $name : '';
    }

    /** @return array{light: string, dark: string, start: string}|array{} a troca de esquema desta página */
    public function schemes(): array
    {
        $s = $this->functions->schemes();

        return isset($s['light'], $s['dark']) ? ['light' => $s['light'], 'dark' => $s['dark'], 'start' => Data::str($this->themes->current(), 'switch.start', 'page')] : [];
    }

    /** Folha de estilo desta página: variáveis do tema e só os componentes usados. Devolve o endereço dela. */
    public function stylesheet(): string
    {
        $s = $this->functions->state;
        $theme = $this->themes->current();
        $own = '';
        foreach (array_keys($s->components) as $h) {
            try {
                $own .= $this->components->compiled($h)['css'];
            } catch (TemplateError $e) {
                $s->errors[] = $h . ': ' . $e->getMessage();
            }
        }
        // O site tem duas folhas. A de base vem antes de cada componente e de cada modelo: é o ponto de partida deles.
        // A de ajustes vem depois deles, e antes do que alguém escolheu para um tipo de página, uma página ou um bloco.
        $own = $this->shared($theme, $s, 'base_css') . $own . implode('', $this->extraCss) . $this->shared($theme, $s, 'custom_css');
        $fonts = $this->fonts->used($theme, $s, $own . ' ' . $this->noticeFamilies($theme));
        $css = Themes::css($theme, $this->config->basePath() . '/assets', $fonts) . Themes::variantCss($theme, $this->variant()) . $own;
        $colors = Themes::pageColors($theme, $this->variant());
        // Em tela cheia o modelo não põe espaço nenhum, e só a própria página pode pedir um.
        $top = $s->canvas ? '' : Frame::ofTemplate($theme, $s, 'top_space');
        $css .= $top === '' ? '' : ':root:root,.miolo.miolo{--miolo-topo:' . Themes::topSpace($top) . ';}';
        $css .= BlockStyle::pageCss($s->style, $colors);
        $page = BlockStyle::pageColors($s->style, $colors);
        foreach ($s->blockStyles as $style) {
            $css .= BlockStyle::css($style, $colors, $s->photos, $page);
        }
        $css .= $this->noticeLetters($fonts) . $this->notice($theme, $s, $this->variant()) . $this->other($theme, $s);
        foreach (array_keys($s->focal) as $f) {
            $css .= '.' . $f . '{object-position:' . implode(' ', array_map(static fn (string $v): string => (int) $v . '%', array_slice(explode('-', $f), 1))) . '}';
        }
        $css = CssText::compact($css);
        $name = substr(hash('sha256', $css), 0, 24) . '.css';
        $file = $this->paths->media() . '/_estilo/' . $name;
        if (is_file($file)) {
            @touch($file);
        } else {
            @mkdir(dirname($file), 0o755, true);
            $tmp = $file . '.' . bin2hex(random_bytes(3));
            if (@file_put_contents($tmp, $css) !== false) {
                @rename($tmp, $file);
            }
        }

        return $this->config->basePath() . '/media/_estilo/' . $name;
    }

    /**
     * Uma folha do site inteiro. Já foi conferida ao gravar: se uma versão nova passar a recusá-la, a página sai sem ela, e não quebrada.
     *
     * @param array<string, mixed> $theme
     */
    private function shared(array $theme, PageState $s, string $sheet): string
    {
        try {
            return CssScope::site(Data::str($theme, $sheet), $sheet === 'base_css');
        } catch (TemplateError $e) {
            $s->errors[] = $sheet . ': ' . $e->getMessage();
            $this->log->error('CSS do site com defeito', ['folha' => $sheet, 'motivo' => $e->getMessage(), 'linha' => $e->atLine]);

            return '';
        }
    }

    /**
     * O outro esquema de cor da página, para quando a pessoa troca: as cores dele, as dos blocos e qual das duas imagens aparece.
     *
     * @param array<string, mixed> $theme
     */
    private function other(array $theme, PageState $s): string
    {
        $schemes = $this->functions->schemes();
        if (!isset($schemes['light'], $schemes['dark'])) {
            return '';
        }
        $other = $schemes['light'] === $this->variant() ? $schemes['dark'] : $schemes['light'];
        $mark = Themes::marked($other);
        $colors = Themes::pageColors($theme, $other);
        $css = Themes::variantCss($theme, $other);
        $css .= in_array('', $schemes, true) ? Themes::marked('') . '{color-scheme:' . ($schemes['dark'] === '' ? 'dark' : 'light') . ';}' : '';
        $css .= Themes::marked($schemes['light']) . ' .so-escuro,' . Themes::marked($schemes['dark']) . ' .so-claro{display:none!important;}';
        $css .= BlockStyle::pageCss($s->style, $colors, $mark);
        $page = BlockStyle::pageColors($s->style, $colors);
        foreach ($s->blockStyles as $style) {
            $css .= BlockStyle::recolor($style, $colors, $mark, $s->photos, $page);
        }

        return $css . $this->notice($theme, $s, $other, $mark);
    }

    /**
     * As cores e as medidas que o dono escolheu para o aviso de cookies, nesta página.
     *
     * @param array<string, mixed> $theme
     */
    private function notice(array $theme, PageState $s, string $variant, string $mark = ''): string
    {
        if (!$this->settings->bool('consent.enabled')) {
            return '';
        }

        return ($mark === '' ? ConsentNotice::cardCss($this->settings->get('consent.card')) : '')
            . ConsentNotice::css($theme, $this->settings->str('consent.surface'), $this->settings->map('consent.colors'), $variant, $s->style, $mark, $this->settings->get('consent.buttons'));
    }

    /** @param array<string, mixed> $theme */
    private function noticeFamilies(array $theme): string
    {
        return $this->settings->bool('consent.enabled') ? ConsentNotice::families($theme, $this->settings->map('consent.fonts')) : '';
    }

    /** @param array<string, array{string, string}> $fonts */
    private function noticeLetters(array $fonts): string
    {
        return $this->settings->bool('consent.enabled') ? ConsentNotice::fontCss($this->settings->map('consent.fonts'), $this->config->basePath() . '/assets', $fonts) : '';
    }

    public function asset(string $file): string
    {
        return $this->config->basePath() . '/assets/' . $file . '?v=' . \AgentPress\Kernel\Version::asset($this->paths->public . '/assets/' . $file);
    }
}
