<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Content\Changeset;
use AgentPress\Http\Route;
use AgentPress\Mcp\ToolError;
use AgentPress\Media\MediaLibrary;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Theme\Fonts;
use AgentPress\Theme\Icons;
use AgentPress\Theme\Themes;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/** Variantes de cor, letras e ícones do site, para quem prefere mexer na tela a pedir ao agente. */
final class DesignAdjustController extends PanelController
{
    public function __construct(private readonly Themes $themes, private readonly Fonts $fonts, private readonly Icons $icons, private readonly MediaLibrary $media, private readonly DirectChange $change, private readonly AuditLog $audit)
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
        if ($error !== null && $this->ctx->post('acao') === 'variante') {
            $colors = array_replace($colors, $this->postedColors());
            $name = $this->ctx->post('nome');
        }
        $fonts = Data::map($t, 'fonts');
        $icons = [];
        foreach ($this->icons->all() as $n => $i) {
            $icons[$n] = ['rotulo' => Data::str($i, 'name'), 'svg' => Icons::html($n, $i, count($icons) + 1)];
        }

        return $this->view->page('aparencia_ajustes.twig', [
            'variantes' => array_keys($variants), 'variante' => $name, 'cores' => array_intersect_key($colors, array_flip(Themes::COLORS)),
            'fontes' => array_merge(array_keys(Themes::FONTS), array_keys($fonts)), 'proprias' => $fonts, 'titulos' => Data::str($t, 'type.heading'), 'texto' => Data::str($t, 'type.body'), 'google' => $this->fonts->provider() === 'google',
            'icones' => $icons, 'ok' => $this->ctx->query('ok'), 'erro' => $error,
        ], $error === null ? 200 : 422);
    }

    /** @return array<string, string> */
    private function postedColors(): array
    {
        $out = [];
        foreach (Themes::COLORS as $c) {
            if ($this->ctx->post($c) !== '') {
                $out[$c] = $this->ctx->post($c);
            }
        }

        return $out;
    }

    #[Route('POST', '/painel/aparencia/ajustes', 'panel', 'admin')]
    public function save(): Response
    {
        $name = Text::clean($this->ctx->post('nome'), 60);
        try {
            match ($this->ctx->post('acao')) {
                'variante' => $this->theme('adjust.t_variant', $name, ['variants' => [$name => ['color' => $this->postedColors()]]]),
                'tirar-variante' => $this->theme('adjust.t_variant', $name, ['variants' => [$name => null]]),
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
