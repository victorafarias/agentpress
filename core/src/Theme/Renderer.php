<?php

declare(strict_types=1);

namespace AgentPress\Theme;

use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use Psr\Log\LoggerInterface;

/** Monta blocos, modelos e a moldura do site. */
final class Renderer
{
    /** @var array<string, string> CSS dos modelos usados */
    private array $extraCss = [];

    /** Blocos que pintam o próprio fundo, e a opção que decide a cor dele. */
    private const PAINTED = ['core/cta' => 'tone', 'core/group' => 'background'];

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
        $bar = Data::str($style, 'position') === 'top_bar';
        $s->needsScript = $s->needsScript || $bar;

        return '<div class="bloco k-' . Components::id($handle) . (in_array($extra, ['narrow', 'wide', 'full'], true) ? ' larga-' . $extra : '') . ($style === [] ? '' : ' ' . BlockStyle::name($style)) . '"' . ($bar ? ' data-barra' : '') . ' id="' . htmlspecialchars(Data::str($b, 'id')) . '">' . $html . '</div>';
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
        $children = Data::maps($b, 'children');
        $this->functions->inner = $children === [] ? null : fn (): string => $this->blocks($children);

        // Só o componente de plugin pode ter dados que não são conteúdo do site: quem os calcula é o código dele.
        $data = ($def['source'] ?? '') === 'plugin' ? $this->data->data($handle, $props, $this->functions->state) : [];

        return $this->sandbox->render($this->components->compiled($handle)['template'], [
            'props' => $props, 'data' => $data, 'block' => ['id' => Data::str($b, 'id'), 'children' => count($children)], 'site' => $this->site(), 'entry' => $this->functions->state->entry,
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
            $s->refresh = '0;url=' . $this->functions->link(Data::str($props, 'to'));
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

        return '<div class="bloco k-' . Components::id($handle) . '">' . $this->component($handle, $def, ['id' => 'exemplo', 'props' => Components::fillImages($props, Data::map($def, 'schema'), Components::EXAMPLE_IMAGE), 'children' => ($def['container'] ?? false) === true ? [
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
        foreach ($names as $n) {
            // Criar um modelo mais específico também muda a página.
            $s->tag('template:' . $n);
        }
        $this->functions->body = $body;
        try {
            $html = $this->sandbox->render($t['template'], $vars + ['site' => $this->site(), 'entry' => $s->entry]);
        } catch (TemplateError $e) {
            $s->errors[] = 'template ' . $t['name'] . ': ' . $e->getMessage();
            $this->log->error('Modelo com defeito: ' . $t['name'], ['motivo' => $e->getMessage(), 'linha' => $e->atLine]);
            // Modelo do site quebrado: a página volta para o do tema base, em vez de sair em branco.
            $base = $t['core'] ? null : $this->templates->base(self::baseOf($t['name']));
            $t['css'] = '';
            $html = $base === null ? $body : $this->sandbox->render($base, $vars + ['site' => $this->site(), 'entry' => $s->entry]);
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

        return [
            'name' => $this->settings->str('site.name'), 'description' => $this->settings->str('site.description'), 'locale' => $l, 'home' => $this->config->basePath() . '/', 'url' => $this->config->url(),
            'logo' => $this->settings->str('site.logo'), 'header_menu' => $this->settings->str('site.header_menu'), 'footer_menu' => $this->settings->str('site.footer_menu'), 'footer_text' => $this->settings->str('site.footer_text'),
            'search' => $this->config->basePath() . ($l === 'en' ? '/search' : '/busca'), 'year' => gmdate('Y'), 'consent' => $this->settings->bool('consent.enabled'),
            'policy' => $this->settings->str('privacy.policy_path') === '' ? '' : $this->config->basePath() . $this->settings->str('privacy.policy_path'),
            'header' => Data::str($this->themes->current(), 'shape.header', 'side'),
        ];
    }

    /** A variante de cor desta página. Se ela saiu do tema, a página usa as cores do site. */
    public function variant(): string
    {
        $name = $this->functions->state->variant;

        return isset(Data::map($this->themes->current(), 'variants')[$name]) ? $name : '';
    }

    /** Folha de estilo desta página: variáveis do tema e só os componentes usados. Devolve o endereço dela. */
    public function stylesheet(): string
    {
        $s = $this->functions->state;
        $theme = $this->themes->current();
        $css = Themes::css($theme, $this->config->basePath() . '/assets', $this->fonts->used($theme, $s)) . Themes::variantCss($theme, $this->variant());
        foreach (array_keys($s->components) as $h) {
            try {
                $css .= $this->components->compiled($h)['css'];
            } catch (TemplateError $e) {
                $s->errors[] = $h . ': ' . $e->getMessage();
            }
        }
        $css .= implode('', $this->extraCss);
        $colors = Themes::pageColors($theme, $this->variant());
        $css .= BlockStyle::pageCss($s->style, $colors);
        foreach ($s->blockStyles as $style) {
            $css .= BlockStyle::css($style, $colors);
        }
        foreach (array_keys($s->focal) as $f) {
            $css .= '.' . $f . '{object-position:' . implode(' ', array_map(static fn (string $v): string => (int) $v . '%', array_slice(explode('-', $f), 1))) . '}';
        }
        $css = (string) preg_replace(['/\s+/', '/\s*([{};,>])\s*/'], [' ', '$1'], $css);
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

    public function asset(string $file): string
    {
        return $this->config->basePath() . '/assets/' . $file . '?v=' . \AgentPress\Kernel\Version::asset($this->paths->public . '/assets/' . $file);
    }
}
