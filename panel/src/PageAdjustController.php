<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Content\Changeset;
use AgentPress\Content\Entries;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Content\StoredObject;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Mcp\ToolError;
use AgentPress\Media\Media;
use AgentPress\Media\MediaLibrary;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Theme\Components;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

/** Ajustes de aparência e de estrutura em páginas no ar, e os arquivos da biblioteca. O texto das páginas continua com o agente. */
final class PageAdjustController extends PanelController
{
    private const PER_PAGE = 30;

    public function __construct(private readonly Entries $entries, private readonly ObjectStore $store, private readonly Components $components, private readonly AdjustFields $fields, private readonly DirectChange $change, private readonly MediaLibrary $media, private readonly AuditLog $audit)
    {
    }

    /** @return array{StoredObject, Revision} */
    private function live(string $id): array
    {
        $o = $this->store->find($id);
        $r = $o === null || $o->kind !== 'entry' || $o->publishedRevision === null ? null : $this->store->visible($o);
        if ($o === null || $r === null || $r->operation !== 'upsert') {
            // Rascunho pertence ao pacote que o criou: publicar um ajuste dele poria no ar uma página que ninguém aprovou.
            throw new HttpError(404, 'error.not_found');
        }

        return [$o, $r];
    }

    #[Route('GET', '/painel/conteudo/{id}/ajustar', 'panel', 'admin')]
    public function page(string $id): Response
    {
        [, $r] = $this->live($id);

        return $this->pageForm($id, $r, $r->payload);
    }

    /**
     * @param array<string, mixed> $values
     * @param array{chave: string, params: array<string, string|int|float>}|null $error
     */
    private function pageForm(string $id, Revision $r, array $values, ?array $error = null): Response
    {
        return $this->view->page('conteudo_ajustar.twig', ['id' => $id, 'titulo' => Data::str($r->payload, 'title'), 'revisao' => $r->publicId, 'grupos' => $this->fields->page($values), 'erro' => $error], $error === null ? 200 : 422);
    }

    #[Route('POST', '/painel/conteudo/{id}/ajustar', 'panel', 'admin')]
    public function savePage(string $id): Response
    {
        [$o, $r] = $this->live($id);
        $in = $this->fields->readPage($this->posted());
        try {
            $this->change->run('adjust.t_page', ['name' => Data::str($r->payload, 'title')], $this->ctx->actor(), function (Changeset $c) use ($o, $in): void {
                $this->entries->update($c, $o, $in + ['base_revision' => $this->ctx->post('revisao')]);
            });
        } catch (ToolError $e) {
            return $this->pageForm($id, $r, array_replace($r->payload, $in), $this->change->problem($e));
        }

        return $this->redirect('/painel/conteudo/' . $id, 'adjusted');
    }

    #[Route('GET', '/painel/conteudo/{id}/blocos/{bloco}', 'panel', 'admin')]
    public function block(string $id, string $bloco): Response
    {
        [, $r] = $this->live($id);
        [$b, $top, $inside] = self::place(Data::maps($r->payload, 'blocks'), $bloco) ?? throw new HttpError(404, 'error.not_found');

        return $this->blockForm($id, $r, $b, $top, $inside);
    }

    /**
     * @param array<string, mixed> $b
     * @param array{chave: string, params: array<string, string|int|float>}|null $error
     */
    private function blockForm(string $id, Revision $r, array $b, bool $top, string $inside, bool $new = false, ?array $error = null): Response
    {
        $handle = Data::str($b, 'component');
        $def = $this->components->find($handle) ?? [];

        return $this->view->page('conteudo_bloco.twig', [
            'id' => $id, 'titulo' => Data::str($r->payload, 'title'), 'revisao' => $r->publicId, 'bloco' => Data::str($b, 'id'), 'componente' => $handle, 'rotulo' => Data::str($def, 'label', $handle), 'descricao' => Data::str($def, 'description'), 'novo' => $new,
            'props' => $this->fields->props($handle, Data::map($def, 'schema'), Data::map($b, 'props')), 'com_agente' => AdjustFields::partly($handle),
            'grupos' => $this->fields->style(Data::map($b, 'style'), $top, in_array($inside, ['core/layout', 'core/columns'], true), $handle) + ['visit' => $this->fields->visit($b, $def)], 'lugar' => $this->ctx->query('lugar'), 'pode_tirar' => !$new && in_array($handle, AdjustFields::ADDABLE, true), 'erro' => $error,
        ], $error === null ? 200 : 422);
    }

    #[Route('POST', '/painel/conteudo/{id}/blocos/{bloco}', 'panel', 'admin')]
    public function saveBlock(string $id, string $bloco): Response
    {
        [$o, $r] = $this->live($id);
        [$b, $top, $inside] = self::place(Data::maps($r->payload, 'blocks'), $bloco) ?? throw new HttpError(404, 'error.not_found');
        $handle = Data::str($b, 'component');
        if ($this->ctx->post('acao') === 'tirar') {
            if (!in_array($handle, AdjustFields::ADDABLE, true)) {
                throw new HttpError(404, 'error.not_found');
            }
            $ops = [['op' => 'remove', 'block' => $bloco]];
        } else {
            $b = $this->filled($b);
            $ops = [['op' => 'set', 'block' => $bloco, 'path' => 'style', 'value' => $b['style']], ['op' => 'set', 'block' => $bloco, 'path' => 'props', 'value' => $b['props']],
                ['op' => 'set', 'block' => $bloco, 'path' => 'by_param', 'value' => $b['by_param']], ['op' => 'set', 'block' => $bloco, 'path' => 'keep_campaign', 'value' => $b['keep_campaign']]];
        }
        try {
            $this->patch($o, $r, $ops);
        } catch (ToolError $e) {
            return $this->blockForm($id, $r, $b, $top, $inside, false, $this->change->problem($e));
        }

        return $this->redirect('/painel/conteudo/' . $id, 'adjusted');
    }

    #[Route('GET', '/painel/conteudo/{id}/novo-bloco', 'panel', 'admin')]
    public function newBlock(string $id): Response
    {
        [, $r] = $this->live($id);

        return $this->blockForm($id, $r, ['component' => $this->addable($this->ctx->query('componente')), 'props' => []], true, '', true);
    }

    #[Route('POST', '/painel/conteudo/{id}/novo-bloco', 'panel', 'admin')]
    public function addBlock(string $id): Response
    {
        [$o, $r] = $this->live($id);
        $b = $this->filled(['component' => $this->addable($this->ctx->post('componente')), 'props' => []]);
        try {
            $this->patch($o, $r, [['op' => 'insert', 'at' => $this->ctx->post('lugar') === 'inicio' ? 'start' : 'end', 'block' => $b]]);
        } catch (ToolError $e) {
            return $this->blockForm($id, $r, $b, true, '', true, $this->change->problem($e));
        }

        return $this->redirect('/painel/conteudo/' . $id, 'adjusted');
    }

    private function addable(string $handle): string
    {
        return in_array($handle, AdjustFields::ADDABLE, true) ? $handle : throw new HttpError(404, 'error.not_found');
    }

    /**
     * O bloco com o que veio da tela.
     *
     * @param array<string, mixed> $b
     *
     * @return array<string, mixed>
     */
    private function filled(array $b): array
    {
        $post = $this->posted();
        $handle = Data::str($b, 'component');
        $def = $this->components->find($handle) ?? [];
        $b['style'] = $this->fields->readStyle(Data::map($post, 'style'), Data::map($b, 'style'));
        $b['props'] = $this->fields->readProps($handle, Data::map($post, 'props'), Data::map($def, 'schema'), Data::map($b, 'props'));
        $b['by_param'] = $this->fields->readVisit(Data::map($post, 'visit'), $b, $def);
        $b['keep_campaign'] = Data::str($post, 'visit.keep_campaign') === '1';

        return $b;
    }

    /** @param list<array<string, mixed>> $ops */
    private function patch(StoredObject $o, Revision $r, array $ops): void
    {
        $this->change->run('adjust.t_block', ['name' => Data::str($r->payload, 'title')], $this->ctx->actor(), function (Changeset $c) use ($o, $ops): void {
            $this->entries->patchBlocks($c, $o, $ops, $this->ctx->post('revisao'));
        });
    }

    /**
     * @param list<array<string, mixed>> $tree
     *
     * @return array{array<string, mixed>, bool, string}|null bloco, se está solto na página e dentro de qual componente
     */
    private static function place(array $tree, string $id, string $inside = ''): ?array
    {
        foreach ($tree as $b) {
            $found = Data::str($b, 'id') === $id ? [$b, $inside === '', $inside] : self::place(Data::maps($b, 'children'), $id, Data::str($b, 'component'));
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    private function posted(): array
    {
        return Data::toMap($this->ctx->request->request->all());
    }

    // --- Arquivos ---

    #[Route('GET', '/painel/conteudo/arquivos', 'panel', 'viewer')]
    public function files(): Response
    {
        return $this->filesPage();
    }

    /** @param array{chave: string, params: array<string, string|int|float>}|null $error */
    private function filesPage(?array $error = null): Response
    {
        $q = Text::clean($this->ctx->query('q'), 100);
        $page = max(1, (int) $this->ctx->query('pagina'));
        $r = $this->media->search($q, '', self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        return $this->view->page('conteudo_arquivos.twig', [
            'arquivos' => array_map(fn (Media $m): array => ['id' => $m->publicId, 'nome' => $m->fileName, 'url' => $this->media->url($m), 'tipo' => $m->mime, 'kb' => (int) ceil($m->bytes / 1000), 'largura' => $m->width, 'altura' => $m->height, 'alt' => $m->alt, 'original' => $m->original, 'imagem' => $m->isImage(), 'restrito' => $m->restricted(), 'quando' => $m->createdAt], $r['rows']),
            'total' => $r['total'], 'q' => $q, 'pagina' => $page, 'paginas' => (int) ceil($r['total'] / self::PER_PAGE), 'ok' => $this->ctx->query('ok'), 'erro' => $error, 'limite' => intdiv(MediaLibrary::MAX_BYTES, 1_000_000),
        ], $error === null ? 200 : 422);
    }

    #[Route('POST', '/painel/conteudo/arquivos', 'panel', 'admin')]
    public function upload(): Response
    {
        $file = $this->ctx->request->files->all()['arquivo'] ?? null;
        if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() > MediaLibrary::MAX_BYTES) {
            return $this->filesPage(['chave' => 'adjust.e_upload', 'params' => ['mb' => intdiv(MediaLibrary::MAX_BYTES, 1_000_000)]]);
        }
        try {
            $m = $this->media->add((string) file_get_contents($file->getPathname()), $file->getClientOriginalName(), $this->ctx->post('alt'), '', null, $this->ctx->actor(), $this->ctx->post('original') === '1');
        } catch (ToolError $e) {
            $this->audit->write($this->ctx->actor(), 'media.uploaded', 'error', ['error' => $e->error]);

            return $this->filesPage($this->change->problem($e));
        }
        $this->audit->write($this->ctx->actor(), 'media.uploaded', 'ok', ['file_name' => $m->fileName, 'bytes' => $m->bytes], 'media', $m->publicId);

        return $this->redirect('/painel/conteudo/arquivos', $m->reused ? 'reused' : 'uploaded');
    }
}
