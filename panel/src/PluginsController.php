<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Kernel\Emergency;
use AgentPress\Mcp\ToolError;
use AgentPress\Plugins\Lifecycle;
use AgentPress\Plugins\Operations;
use AgentPress\Plugins\PluginSettings;
use AgentPress\Plugins\Tables;
use AgentPress\Plugins\Versions;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Symfony\Component\HttpFoundation\Response;

/**
 * Situação, incidentes, configurações e código dos plugins. Tudo vem do banco e dos arquivos como texto:
 * nenhum código de plugin roda no painel, então a tela abre com todos eles quebrados.
 */
final class PluginsController extends PanelController
{
    private const MAX_SHOWN = 300_000;

    public function __construct(
        private readonly Versions $versions,
        private readonly Operations $operations,
        private readonly Lifecycle $lifecycle,
        private readonly PluginSettings $values,
        private readonly Tables $tables,
        private readonly Emergency $emergency,
        private readonly PageCache $cache,
        private readonly AuditLog $audit,
    ) {
    }

    #[Route('GET', '/painel/plugins', 'panel', 'viewer')]
    public function list(): Response
    {
        return $this->view->page('plugins.twig', ['plugins' => $this->versions->overview(), 'desligados' => $this->emergency->safeMode(), 'ok' => $this->ctx->query('ok')]);
    }

    #[Route('POST', '/painel/plugins/todos', 'panel', 'admin')]
    public function all(): Response
    {
        $off = $this->ctx->post('acao') === 'desligar';
        $off ? $this->emergency->pluginsOff($this->ctx->user()->email) : $this->emergency->pluginsOn();
        $this->cache->clear();
        $this->audit->write($this->ctx->actor(), $off ? 'plugins.off' : 'plugins.on', 'ok');

        return $this->redirect('/painel/plugins', $off ? 'all_off' : 'all_on');
    }

    #[Route('GET', '/painel/plugins/{slug}', 'panel', 'viewer')]
    public function show(string $slug): Response
    {
        return $this->detail($this->plugin($slug));
    }

    /** O código como está no servidor, só para leitura. */
    #[Route('GET', '/painel/plugins/{slug}/codigo', 'panel', 'admin')]
    public function code(string $slug): Response
    {
        $p = $this->plugin($slug);
        $v = $this->versions->find($slug, $this->ctx->query('versao') === '' ? ($p['active_version_id'] === null ? 'latest' : 'active') : $this->ctx->query('versao')) ?? throw new HttpError(404, 'error.not_found');
        $all = $this->versions->contents($v);
        $file = $this->ctx->query('arquivo');
        $file = $file === '' ? (isset($all['plugin.php']) ? 'plugin.php' : (string) array_key_first($all)) : $file;
        $text = $all[$file] ?? throw new HttpError(404, 'error.not_found');

        return $this->view->page('plugin_codigo.twig', [
            'plugin' => $p, 'versao' => $v, 'versoes' => $this->versions->all(Data::int($p, 'id')), 'arquivos' => array_keys($all), 'arquivo' => $file,
            'linhas' => mb_check_encoding($text, 'UTF-8') && strlen($text) <= self::MAX_SHOWN ? explode("\n", rtrim($text)) : null, 'bytes' => strlen($text),
        ]);
    }

    #[Route('POST', '/painel/plugins/{slug}/desligar', 'panel', 'admin')]
    public function off(string $slug): Response
    {
        // Sem pedir a senha: desligar é a saída de emergência.
        return $this->change($slug, 'deactivated', fn (): array => $this->operations->deactivate($slug, $this->ctx->actor()));
    }

    #[Route('POST', '/painel/plugins/{slug}/ligar', 'panel', 'admin', true)]
    public function on(string $slug): Response
    {
        return $this->change($slug, 'activated', fn (): array => $this->operations->activate($slug, $this->ctx->post('versao'), $this->ctx->actor()));
    }

    #[Route('POST', '/painel/plugins/{slug}/voltar', 'panel', 'admin', true)]
    public function rollback(string $slug): Response
    {
        return $this->change($slug, 'rolled_back', fn (): array => $this->operations->rollback($slug, $this->ctx->post('versao'), $this->ctx->post('tabelas') === '1', $this->ctx->actor()));
    }

    #[Route('POST', '/painel/plugins/{slug}/ajustes', 'panel', 'admin', true)]
    public function settings(string $slug): Response
    {
        $p = $this->plugin($slug);
        $manifest = $this->manifest($slug);
        $in = [];
        foreach (Data::maps($manifest, 'settings') as $f) {
            $name = Data::str($f, 'name');
            $v = $this->ctx->post('s_' . $name);
            $type = Data::str($f, 'type');
            if ($type === 'secret' && $v === '') {
                // Vazio mantém o que está guardado; para apagar há uma caixa própria.
                if ($this->ctx->post('apagar_' . $name) === '1') {
                    $in[$name] = '';
                }
                continue;
            }
            $in[$name] = match ($type) {
                'boolean' => $v === '1',
                'number' => str_replace(',', '.', $v),
                default => $v,
            };
        }

        return $this->change($slug, 'saved', function () use ($p, $manifest, $in): void {
            $this->values->save(Data::int($p, 'id'), $manifest, $in);
            $this->cache->clear();
        }, ['fields' => array_keys($in)]);
    }

    /**
     * @param \Closure(): mixed $do
     * @param array<string, mixed> $detail
     */
    private function change(string $slug, string $done, \Closure $do, array $detail = []): Response
    {
        $p = $this->plugin($slug);
        $what = 'plugin.' . $done;
        try {
            $do();
        } catch (ToolError $e) {
            $this->audit->write($this->ctx->actor(), $what, 'error', ['error' => $e->error], 'plugin', Data::str($p, 'public_id'));

            return $this->detail($this->plugin($slug), $e);
        }
        if ($detail !== []) {
            // Ligar, desligar e voltar já são registrados por quem publica o pacote.
            $this->audit->write($this->ctx->actor(), $what, 'ok', $detail, 'plugin', Data::str($p, 'public_id'));
        }

        return $this->redirect('/painel/plugins/' . $slug, $done);
    }

    /** @param array<string, mixed> $p */
    private function detail(array $p, ?ToolError $error = null): Response
    {
        $slug = Data::str($p, 'slug');
        $id = Data::int($p, 'id');
        $live = $this->versions->find($slug, 'active');
        $latest = $this->versions->find($slug, 'latest');
        $m = $this->manifest($slug);
        $copy = $this->tables->noted($slug);
        $new = $latest !== null && $latest['id'] !== ($live['id'] ?? null) && $latest['check_status'] === 'passed' ? $latest : null;
        $previous = $this->operations->previous($p);
        $problems = $error === null ? [] : [...Data::maps($error->details, 'errors'), ...array_merge(...array_map(static fn (array $s): array => Data::maps($s, 'problems'), Data::maps($error->details, 'untrusted_content.failed_steps')))];

        return $this->view->page('plugin.twig', [
            'plugin' => $p, 'no_ar' => $live, 'nova' => $new, 'manifesto' => $m, 'ferramentas' => Data::maps(Json::map(($live ?? $new)['rehearsal'] ?? null), 'summary.tools'),
            'anterior' => $previous !== null && $previous['id'] !== ($new['id'] ?? null) ? $previous : null, 'copia' => $copy === [] ? null : $copy['at'], 'incidentes' => $this->lifecycle->incidents($id, 30), 'versoes' => $this->versions->all($id, 15),
            'ajustes' => $this->values->describe($id, $m), 'tabelas' => $this->tables->list($slug), 'permissao' => $this->versions->toolScopes()['plugin:' . $slug] ?? null, 'desligados' => $this->emergency->safeMode(),
            'erro' => $error === null ? null : 'tool.' . $error->error, 'erro_params' => $error->params ?? [], 'problemas' => array_slice($problems, 0, 8), 'ok' => $this->ctx->query('ok'),
        ], $error === null ? 200 : 409);
    }

    /** @return array<string, mixed> */
    private function manifest(string $slug): array
    {
        return Json::map(($this->versions->find($slug, 'active') ?? $this->versions->find($slug, 'latest') ?? [])['manifest'] ?? null);
    }

    /** @return array<string, mixed> */
    private function plugin(string $slug): array
    {
        return $this->versions->plugin($slug) ?? throw new HttpError(404, 'error.not_found');
    }
}
