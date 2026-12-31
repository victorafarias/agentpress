<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Content\Actors;
use AgentPress\Content\Changeset;
use AgentPress\Content\ChangesetExtensions;
use AgentPress\Content\Changesets;
use AgentPress\Content\Diff;
use AgentPress\Content\ObjectStore;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Data;
use Symfony\Component\HttpFoundation\Response;

/** Cada mudança: quem, quando, por quê e o que mudou. A única ação é desfazer a última. */
final class HistoryController extends PanelController
{
    private const PER_PAGE = 30;
    private const STATUSES = ['published', 'reverted', 'open', 'discarded'];

    public function __construct(private readonly Changesets $changesets, private readonly ChangesetExtensions $extensions, private readonly ObjectStore $store, private readonly Actors $actors, private readonly AuditLog $audit)
    {
    }

    #[Route('GET', '/painel/historico', 'panel', 'viewer')]
    public function list(): Response
    {
        $status = $this->ctx->query('situacao');
        $page = max(1, (int) $this->ctx->query('pagina'));
        $statuses = in_array($status, self::STATUSES, true) ? [$status] : self::STATUSES;
        $rows = [];
        foreach ($this->changesets->list($statuses, self::PER_PAGE, ($page - 1) * self::PER_PAGE) as $r) {
            $rows[] = $r + ['quem' => $this->actors->name(Data::str($r, 'actor_type'), Data::intOrNull($r, 'actor_id'))];
        }
        $total = $this->changesets->count($statuses);

        return $this->view->page('historico.twig', ['mudancas' => $rows, 'total' => $total, 'pagina' => $page, 'paginas' => (int) ceil($total / self::PER_PAGE), 'situacao' => $status, 'situacoes' => self::STATUSES, 'ok' => $this->ctx->query('ok')]);
    }

    #[Route('GET', '/painel/historico/{id}', 'panel', 'viewer')]
    public function show(string $id): Response
    {
        return $this->detail($this->find($id));
    }

    #[Route('POST', '/painel/historico/{id}/desfazer', 'panel', 'admin')]
    public function undo(string $id): Response
    {
        $c = $this->find($id);
        // Pelo painel, só a última mudança. Desfazer uma antiga pode apagar trabalho mais novo: isso é decisão para o agente.
        if ($this->changesets->last()?->id !== $c->id) {
            return $this->detail($c, 'history.not_last');
        }
        try {
            $b = $this->changesets->revert($c, $this->ctx->actor());
        } catch (ToolError $e) {
            $this->audit->write($this->ctx->actor(), 'changeset.reverted', 'error', ['error' => $e->error], 'changeset', $c->publicId, $c->id);

            return $this->detail($c, 'tool.' . $e->error, $e->params);
        }
        $this->audit->write($this->ctx->actor(), 'changeset.reverted', 'ok', ['by' => $b->publicId], 'changeset', $c->publicId, $c->id);

        return $this->redirect('/painel/historico', 'undone');
    }

    private function find(string $id): Changeset
    {
        try {
            return $this->changesets->find($id);
        } catch (ToolError) {
            throw new HttpError(404, 'error.not_found');
        }
    }

    /** @param array<string, string|int|float> $params */
    private function detail(Changeset $c, string $erro = '', array $params = []): Response
    {
        $items = [];
        foreach ($this->store->stagedIn($c->id) as $r) {
            $o = $this->store->byId($r->objectId);
            $base = $r->base === null ? null : $this->store->revision($r->base);
            $items[] = [
                'tipo' => $o === null ? '' : $o->kind, 'nome' => Data::str($r->payload, 'title', Data::str($r->payload, 'label', Data::str($r->payload, 'name', $o === null ? '' : (string) $o->handle))),
                'acao' => $r->operation === 'upsert' ? ($base === null ? 'create' : 'update') : $r->operation, 'caminho' => Data::str($r->payload, 'path'), 'id' => $o?->kind === 'entry' ? $o->publicId : '',
                'diferencas' => Diff::of($base?->payload, $r->payload, 60),
            ];
        }
        $plugins = [];
        foreach ($this->extensions->describe($c) as $x) {
            if ($x['kind'] === 'plugin') {
                $plugins[] = $x;
            } else {
                $items[] = ['tipo' => $x['kind'], 'nome' => $x['title'], 'acao' => $x['operation'], 'caminho' => '', 'id' => '', 'diferencas' => $x['changes'] ?? []];
            }
        }
        $last = $this->changesets->last();

        return $this->view->page('historico_item.twig', [
            'pacote' => $c, 'quem' => $this->actors->name($c->actorType, $c->actorId), 'itens' => $items, 'plugins' => $plugins, 'erro' => $erro, 'erro_params' => $params,
            'pode_desfazer' => $last?->id === $c->id && $this->ctx->user()->atLeast('admin'), 'desfaz' => $c->revertsId === null ? null : $this->changesets->byId($c->revertsId),
        ], $erro === '' ? 200 : 409);
    }
}
