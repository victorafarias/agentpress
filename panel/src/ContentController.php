<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Content\Actors;
use AgentPress\Content\EntrySearch;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Types;
use AgentPress\Database\Db;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Support\Data;
use AgentPress\Support\Text;
use AgentPress\Theme\Components;
use Symfony\Component\HttpFoundation\Response;

/** O que existe no site e como cada página está montada. Os ajustes ficam em PageAdjustController. */
final class ContentController extends PanelController
{
    private const PER_PAGE = 30;

    public function __construct(private readonly EntrySearch $search, private readonly Types $types, private readonly ObjectStore $store, private readonly Actors $actors, private readonly Db $db, private readonly Components $components)
    {
    }

    #[Route('GET', '/painel/conteudo', 'panel', 'viewer')]
    public function list(): Response
    {
        $types = array_map(static fn (array $t): string => Data::str($t, 'label_plural'), $this->types->all());
        $type = $this->ctx->query('tipo');
        $status = $this->ctx->query('situacao');
        $page = max(1, (int) $this->ctx->query('pagina'));
        $q = ['query' => Text::clean($this->ctx->query('q'), 100), 'statuses' => in_array($status, EntrySearch::STATUSES, true) ? [$status] : EntrySearch::STATUSES] + (isset($types[$type]) ? ['type' => $type] : []);
        $r = $this->search->find($q, self::PER_PAGE, ($page - 1) * self::PER_PAGE);

        return $this->view->page('conteudo.twig', [
            'entradas' => $r['rows'], 'total' => $r['total'], 'tipos' => $types, 'tipo' => $type, 'situacao' => $status, 'situacoes' => EntrySearch::STATUSES, 'q' => $q['query'],
            'pagina' => $page, 'paginas' => (int) ceil($r['total'] / self::PER_PAGE), 'sem_pagina' => $this->types->pageless(), 'filtrado' => $type !== '' || $status !== '' || $q['query'] !== '',
        ]);
    }

    #[Route('GET', '/painel/conteudo/{id}', 'panel', 'viewer')]
    public function show(string $id): Response
    {
        $o = $this->store->find($id);
        $e = $o === null || $o->kind !== 'entry' ? null : $this->db->row('SELECT * FROM {entries} WHERE object_id = ?', [$o->id]);
        if ($o === null || $e === null) {
            throw new HttpError(404, 'error.not_found');
        }
        $versions = [];
        foreach ($this->db->rows('SELECT r.public_id, r.id, r.operation, r.created_at, c.public_id AS changeset, c.title, c.status, c.published_at, c.actor_type, c.actor_id FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id WHERE r.object_id = ? ORDER BY r.id DESC LIMIT 50', [$o->id]) as $r) {
            $versions[] = $r + ['quem' => $this->actors->name(Data::str($r, 'actor_type'), Data::intOrNull($r, 'actor_id')), 'atual' => $r['id'] === $o->publishedRevision];
        }

        $live = $o->publishedRevision === null ? null : $this->store->visible($o);
        $p = $live === null || $live->operation !== 'upsert' ? [] : $live->payload;

        return $this->view->page('conteudo_item.twig', ['ok' => $this->ctx->query('ok'), 'pagina' => $p, 'blocos' => $this->blocks(Data::maps($p, 'blocks')), 'novos' => array_map(fn (string $h): array => ['nome' => $h, 'rotulo' => Data::str($this->components->find($h) ?? [], 'label', $h)], AdjustFields::ADDABLE), 'entrada' => $e, 'id' => $id, 'tem_pagina' => !in_array(Data::str($e, 'type_handle'), $this->types->pageless(), true), 'tipo' => Data::str($this->types->find(Data::str($e, 'type_handle')) ?? [], 'label', Data::str($e, 'type_handle')), 'versoes' => $versions]);
    }

    /**
     * Os blocos da página em uma lista, com a profundidade de cada um.
     *
     * @param list<array<string, mixed>> $tree
     *
     * @return list<array{id: string, rotulo: string, resumo: string, nivel: int, estilo: bool}>
     */
    private function blocks(array $tree, int $level = 0): array
    {
        $out = [];
        foreach ($tree as $b) {
            $h = Data::str($b, 'component');
            $text = '';
            foreach (['title', 'label', 'text', 'html', 'to', 'form'] as $k) {
                $text = $text === '' ? trim(html_entity_decode(strip_tags(Data::str($b, 'props.' . $k)))) : $text;
            }
            $out[] = ['id' => Data::str($b, 'id'), 'rotulo' => Data::str($this->components->find($h) ?? [], 'label', $h), 'resumo' => mb_strimwidth($text, 0, 80, '…'), 'nivel' => $level, 'estilo' => Data::map($b, 'style') !== []];
            array_push($out, ...$this->blocks(Data::maps($b, 'children'), $level + 1));
        }

        return $out;
    }
}
