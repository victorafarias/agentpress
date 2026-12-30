<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Content\Changeset;
use AgentPress\Http\Route;
use AgentPress\Mcp\ToolError;
use AgentPress\Media\MediaLibrary;
use AgentPress\Settings\Settings;
use AgentPress\Settings\SettingsEditor;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Theme\Fonts;
use AgentPress\Theme\Icons;
use AgentPress\Theme\Themes;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/** Cores, cabeçalho, letras, ícones e o CSS do site, para quem prefere mexer na tela a pedir ao agente. */
final class DesignAdjustController extends PanelController
{
    public function __construct(private readonly Themes $themes, private readonly Fonts $fonts, private readonly Icons $icons, private readonly MediaLibrary $media, private readonly DirectChange $change, private readonly AuditLog $audit, private readonly AdjustFields $fields, private readonly Settings $settings, private readonly SettingsEditor $editor)
    {
    }

    #[Route('GET', '/painel/aparencia/ajustes', 'panel', 'admin')]
    public function index(): Response
    {
        return $this->screen();
    }

    /** @param array{chave: string, params: array<string, string|int|float>}|null $error */
    private function screen(?array $error = null): Response
    {
        $t = $this->themes->current();
        $variants = Data::map($t, 'variants');
        $name = $this->ctx->query('variante');
        $name = isset($variants[$name]) ? $name : '';
        $colors = Themes::pageColors($t, $name);
        $main = Themes::pageColors($t, '');
        if ($error !== null && $this->ctx->post('acao') === 'variante') {
            $colors = array_replace($colors, $this->postedColors());
            $name = $this->ctx->post('nome');
        } elseif ($error !== null && $this->ctx->post('acao') === 'cores') {
            $main = array_replace($main, $this->postedColors());
        }
        $order = array_flip(Themes::COLORS);
        // Recusado, o que a pessoa escreveu continua na tela: ninguém redigita um CSS inteiro por causa de uma linha.
        $again = $error === null ? '' : $this->ctx->post('acao');
        $shape = Data::map($t, 'shape');
        $button = Data::map($t, 'cookie_button');
        $fonts = Data::map($t, 'fonts');
        $kinds = $this->fields->kinds();
        $templates = Data::map($t, 'templates');
        $kind = $again === 'modelo' ? $this->ctx->post('modelo') : $this->ctx->query('modelo');
        $icons = [];
        foreach ($this->icons->all() as $n => $i) {
            $icons[$n] = ['rotulo' => Data::str($i, 'name'), 'svg' => Icons::html($n, $i, count($icons) + 1)];
        }

        return $this->view->page('aparencia_ajustes.twig', [
            'variantes' => array_keys($variants), 'variante' => $name, 'cores' => array_replace(array_intersect_key($order, $colors), $colors), 'principais' => array_replace(array_intersect_key($order, $main), $main),
            'troca' => Data::map($t, 'switch'), 'padrao' => Themes::MAIN, 'marcas' => ['site.logo' => $this->settings->str('site.logo'), 'site.logo_dark' => $this->settings->str('site.logo_dark'), 'site.favicon' => $this->settings->str('site.favicon')],
            'imagens' => $this->fields->images($this->settings->str('site.logo')) + $this->fields->images($this->settings->str('site.logo_dark')) + $this->fields->images($this->settings->str('site.favicon')),
            'fontes' => array_merge(array_keys(Themes::FONTS), array_keys($fonts)), 'proprias' => $fonts, 'titulos' => Data::str($t, 'type.heading'), 'texto' => Data::str($t, 'type.body'), 'google' => $this->fonts->provider() === 'google',
            'cabecalho' => $this->fields->header($again === 'cabecalho' ? array_replace($shape, $this->fields->readHeader($this->ctx->request->request->all())) : $shape),
            'tipos' => $kinds, 'modelos' => array_map(fn (mixed $own): array => $this->own(Data::toMap($own)), $templates), 'modelo' => $kind,
            'do_modelo' => $this->fields->template($again === 'modelo' ? $this->fields->readTemplate($this->posted('proprio')) : Data::map($templates, $kind)),
            'botao_cookies' => $this->fields->cookieButton($again === 'botao-cookies' ? array_replace($button, $this->fields->readCookieButton($this->posted('cookie'))) : $button), 'com_aviso' => $this->settings->bool('consent.enabled'),
            'folhas' => ['base_css' => $again === 'css' ? $this->ctx->post('base_css') : Data::str($t, 'base_css'), 'custom_css' => $again === 'css' ? $this->ctx->post('css') : Data::str($t, 'custom_css')],
            'icones' => $icons, 'ok' => $this->ctx->query('ok'), 'erro' => $error,
        ], $error === null ? 200 : 422);
    }

    /**
     * O que um tipo de página tem de próprio, em palavras.
     *
     * @param array<string, mixed> $own
     *
     * @return list<string>
     */
    private function own(array $own): array
    {
        $out = [];
        foreach ($this->fields->template($own) as $f) {
            if ($f['valor'] !== '') {
                $out[] = $f['rotulo'] . ': ' . $f['opcoes'][Data::toStr($f['valor'])];
            }
        }

        return $out;
    }

    /** @return array<string, mixed> campos com nome[parte] */
    private function posted(string $name): array
    {
        return Data::map(Data::toMap($this->ctx->request->request->all()), $name);
    }

    /** @return array<string, string|null> */
    private function postedColors(): array
    {
        $out = [];
        foreach (Themes::COLORS as $c) {
            if ($this->ctx->post($c) !== '') {
                $out[$c] = $this->ctx->post($c);
            }
        }
        if (isset($out['link']) && $out['link'] === ($out['primary'] ?? null)) {
            // Iguais na tela, continuam uma cor só: mudar o destaque depois muda os links junto.
            $out['link'] = null;
        }

        return $out;
    }

    /** A troca de esquema por quem visita. Com um dos lados em branco, ela sai do tema. */
    private function switch(): void
    {
        $between = [$this->ctx->post('de'), $this->ctx->post('para')];
        $this->theme('adjust.t_switch', '', ['switch' => in_array('', $between, true) ? null : ['between' => $between, 'start' => $this->ctx->post('inicio')]]);
    }

    #[Route('POST', '/painel/aparencia/ajustes', 'panel', 'admin')]
    public function save(): Response
    {
        $name = Text::clean($this->ctx->post('nome'), 60);
        try {
            match ($this->ctx->post('acao')) {
                'variante' => $this->theme('adjust.t_variant', $name, ['variants' => [$name => ['color' => $this->postedColors()]]]),
                'tirar-variante' => $this->theme('adjust.t_variant', $name, ['variants' => [$name => null]]),
                'cores' => $this->theme('adjust.t_colors', '', ['color' => $this->postedColors()]),
                'troca' => $this->switch(),
                'cabecalho' => $this->theme('adjust.t_header', '', ['shape' => $this->fields->readHeader($this->ctx->request->request->all())]),
                'botao-cookies' => $this->theme('adjust.t_cookie_button', '', ['cookie_button' => $this->fields->readCookieButton($this->posted('cookie'))]),
                'modelo' => $this->template($this->fields->readTemplate($this->posted('proprio'))),
                'tirar-modelo' => $this->template(null),
                'css' => $this->theme('adjust.t_custom_css', '', ['base_css' => $this->ctx->post('base_css'), 'custom_css' => $this->ctx->post('css')]),
                'marca' => $this->logos(),
                'letras' => $this->theme('adjust.t_fonts', $name, ['type' => ['heading' => $this->ctx->post('titulos'), 'body' => $this->ctx->post('texto')]]),
                'fonte' => $this->font(),
                'tirar-fonte' => $this->theme('adjust.t_fonts', $name, ['fonts' => [$name => null]]),
                'icone' => $this->icon($name),
                'tirar-icone' => $this->change->run('adjust.t_icon', ['name' => $name], $this->ctx->actor(), function (Changeset $c) use ($name): void {
                    $this->icons->remove($c, $name);
                }),
                default => throw new ToolError('invalid_arguments', ['tool' => 'ajustes']),
            };
        } catch (ToolError $e) {
            return $this->screen($this->change->problem($e));
        }

        return $this->redirect('/painel/aparencia/ajustes', 'adjusted');
    }

    /** @param array<string, mixed> $changes */
    private function theme(string $title, string $name, array $changes): void
    {
        $this->change->run($title, ['name' => $name], $this->ctx->actor(), function (Changeset $c) use ($changes): void {
            $this->themes->update($c, $changes);
        });
    }

    /** @param array<string, string|null>|null $own null tira tudo o que o tipo de página tem de próprio */
    private function template(?array $own): void
    {
        $name = $this->ctx->post('modelo');
        $this->theme('adjust.t_template', $this->fields->kinds()[$name] ?? $name, ['templates' => [$name => $own]]);
    }

    /** O logotipo é configuração do site, e não do tema: vale na hora e não entra no histórico de pacotes. */
    private function logos(): void
    {
        $new = $this->editor->save(['site.logo' => $this->ctx->post('logo'), 'site.logo_dark' => $this->ctx->post('logo_escuro'), 'site.favicon' => $this->ctx->post('favicon')]);
        $this->audit->write($this->ctx->actor(), 'settings.updated', 'ok', $new);
    }

    private function font(): void
    {
        $family = trim($this->ctx->post('familia'));
        $name = Text::slug($family, 40);
        $font = ['family' => $family, 'fallback' => $this->ctx->post('reserva')];
        if ($this->ctx->post('origem') === 'google') {
            $font += ['source' => 'google', 'weights' => array_map(intval(...), preg_split('/[\s,;]+/', $this->ctx->post('pesos'), -1, PREG_SPLIT_NO_EMPTY) ?: []), 'italic' => $this->ctx->post('italico') === '1'];
        } else {
            $bytes = $this->file('arquivo');
            $m = $this->media->add($bytes, $family . '.woff2', '', '', null, $this->ctx->actor());
            if (!str_starts_with($m->mime, 'font/')) {
                throw new ToolError('invalid_theme', [], ['problems' => [['field' => 'fonts.media', 'problem' => 'not a font']]]);
            }
            $this->audit->write($this->ctx->actor(), 'media.uploaded', 'ok', ['file_name' => $m->fileName, 'bytes' => $m->bytes], 'media', $m->publicId);
            $style = $this->ctx->post('italico') === '1' ? 'italic' : 'normal';
            // Outro arquivo da mesma família junta-se aos que ela já tem: um para o texto comum, um para o negrito.
            $old = array_filter(Data::maps($this->themes->current(), "fonts.$name.files"), fn (array $f): bool => [Data::str($f, 'weight'), Data::str($f, 'style')] !== [$this->ctx->post('peso'), $style]);
            $font += ['source' => 'media', 'files' => [...array_values($old), ['media' => $m->publicId, 'weight' => $this->ctx->post('peso'), 'style' => $style]]];
        }
        $this->theme('adjust.t_fonts', $family, ['fonts' => [$name => $font]]);
    }

    private function icon(string $name): void
    {
        $svg = $this->ctx->post('svg');
        $svg = trim($svg) === '' ? $this->file('arquivo') : $svg;
        $this->change->run('adjust.t_icon', ['name' => $name], $this->ctx->actor(), function (Changeset $c) use ($name, $svg): void {
            $this->icons->save($c, $name, $svg, '', $this->ctx->post('cor'));
        });
    }

    private function file(string $field): string
    {
        $f = $this->ctx->request->files->all()[$field] ?? null;

        return $f instanceof UploadedFile && $f->isValid() && $f->getSize() <= MediaLibrary::MAX_BYTES ? (string) file_get_contents($f->getPathname()) : throw new ToolError('media_empty');
    }
}
