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
use Symfony\Component\HttpFoundation\Response;

/** O que existe no site, somente leitura. Quem edita é o agente. */
final class ContentController extends PanelController
{
    private const PER_PAGE = 30;

    public function __construct(private readonly EntrySearch $search, private readonly Types $types, private readonly ObjectStore $store, private readonly Actors $actors, private readonly Db $db)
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
            'pagina' => $page, 'paginas' => (int) ceil($r['total'] / self::PER_PAGE), 'filtrado' => $type !== '' || $status !== '' || $q['query'] !== '',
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

        return $this->view->page('conteudo_item.twig', ['entrada' => $e, 'id' => $id, 'tipo' => Data::str($this->types->find(Data::str($e, 'type_handle')) ?? [], 'label', Data::str($e, 'type_handle')), 'versoes' => $versions]);
    }
}
