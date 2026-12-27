<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Content\Redirects;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Mcp\ToolError;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;
use Symfony\Component\HttpFoundation\Response;

/** Endereços que levam a outros. Como na ferramenta do agente, a mudança vale na hora e não passa por um pacote. */
final class RedirectsController extends PanelController
{
    private const PER_PAGE = 50;

    public function __construct(private readonly Redirects $redirects, private readonly DirectChange $change, private readonly AuditLog $audit, private readonly PageCache $cache)
    {
    }

    #[Route('GET', '/painel/conteudo/redirecionamentos', 'panel', 'admin')]
    public function index(): Response
    {
        return $this->screen();
    }

    /**
     * @param array<string, mixed>|null $form o que preenche o formulário
     * @param array{chave: string, params: array<string, string|int|float>}|null $error
     */
    private function screen(?array $form = null, ?array $error = null): Response
    {
        $page = max(1, (int) $this->ctx->query('pagina'));
        $rows = [];
        foreach ($this->redirects->list(self::PER_PAGE, ($page - 1) * self::PER_PAGE) as $x) {
            $r = $x['redirect'];
            $rows[] = ['de' => $x['from'], 'para' => $r['target'], 'permanente' => in_array($r['status'], [301, 308], true), 'mapa' => AdjustFields::mapText($r['param_map']), 'regras' => count($r['rules']), 'problema' => $this->redirects->problems($x['from'], $r) !== []];
        }
        $edit = $this->ctx->query('de');
        if ($form === null && $edit !== '') {
            $r = $this->redirects->list(1, 0, $edit)[0]['redirect'] ?? throw new HttpError(404, 'error.not_found');
            $form = ['de' => $edit, 'para' => $r['target'], 'permanente' => $r['status'] === 301, 'repassar' => $r['preserve_query'], 'mapa' => AdjustFields::mapText($r['param_map']), 'regras' => count($r['rules'])];
        }

        return $this->view->page('conteudo_redirecionamentos.twig', ['linhas' => $rows, 'form' => $form ?? ['permanente' => true, 'repassar' => true], 'ok' => $this->ctx->query('ok'), 'erro' => $error, 'pagina' => $page, 'paginas' => (int) ceil($this->redirects->count() / self::PER_PAGE)], $error === null ? 200 : 422);
    }

    #[Route('POST', '/painel/conteudo/redirecionamentos', 'panel', 'admin')]
    public function save(): Response
    {
        $c = $this->ctx;
        $from = trim($c->post('de'));
        if ($c->post('acao') === 'tirar') {
            if ($this->redirects->delete($from)) {
                $this->cache->clear();
                $this->audit->write($c->actor(), 'redirect.saved', 'ok', ['from' => $from, 'removed' => true]);
            }

            return $this->redirect('/painel/conteudo/redirecionamentos', 'saved');
        }
        // As regras por aparelho são do agente: a tela diz que existem e não as perde.
        $rules = $this->redirects->list(1, 0, $from)[0]['redirect']['rules'] ?? [];
        $permanent = $c->post('permanente') === '1' && $rules === [];
        $map = AdjustFields::readMap($c->post('mapa'));
        try {
            if (trim($c->post('para')) === '' && $rules === []) {
                throw new ToolError('redirect_needs_target');
            }
            $this->redirects->save($from, $c->post('para'), $permanent ? 301 : 302, $c->post('repassar') === '1', array_map(Data::toMap(...), $rules), $map);
        } catch (ToolError $e) {
            return $this->screen(['de' => $from, 'para' => $c->post('para'), 'permanente' => $permanent, 'repassar' => $c->post('repassar') === '1', 'mapa' => $c->post('mapa'), 'regras' => count($rules)], $this->change->problem($e));
        }
        $this->cache->clear();
        $this->audit->write($c->actor(), 'redirect.saved', 'ok', ['from' => $from, 'to' => $c->post('para')]);

        return $this->redirect('/painel/conteudo/redirecionamentos', 'saved');
    }
}
