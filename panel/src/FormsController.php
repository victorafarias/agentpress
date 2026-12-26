<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Content\Changeset;
use AgentPress\Content\ObjectStore;
use AgentPress\Forms\Captcha;
use AgentPress\Forms\Forms;
use AgentPress\Forms\Handoff;
use AgentPress\Forms\RemoteAction;
use AgentPress\Forms\Submissions;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Mcp\ToolError;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use Symfony\Component\HttpFoundation\Response;

/** Formulários do site na tela: campos, destino, verificação antirrobô e o que acontece depois do envio. */
final class FormsController extends PanelController
{
    private const BLANK = 3;

    public function __construct(private readonly Forms $forms, private readonly ObjectStore $store, private readonly DirectChange $change, private readonly Captcha $captcha, private readonly RemoteAction $remote, private readonly Submissions $submissions)
    {
    }

    /** @param array<string, mixed> $vars */
    private function screen(string $template, array $vars, int $status = 200): Response
    {
        return $this->view->page($template, $vars + ['aba' => 'formularios', 'novas' => $this->submissions->unread(), 'ok' => $this->ctx->query('ok'), 'erro' => null], $status);
    }

    #[Route('GET', '/painel/pessoas/formularios', 'panel', 'admin')]
    public function list(): Response
    {
        $out = [];
        foreach ($this->store->all('form') as $h => $f) {
            $out[] = ['nome' => $h, 'rotulo' => Data::str($f, 'name', $h), 'campos' => count(Data::maps($f, 'fields')), 'destino' => RemoteAction::host(Data::map($f, 'remote_action')), 'captcha' => Data::str($f, 'captcha') !== '',
                'parado' => $this->remote->blocked(Data::map($f, 'remote_action')) !== [] || (Data::str($f, 'captcha') !== '' && !$this->captcha->ready(Data::str($f, 'captcha_mode') === 'forward'))];
        }

        return $this->screen('formularios.twig', ['formularios' => $out]);
    }

    #[Route('GET', '/painel/pessoas/formularios/novo', 'panel', 'admin')]
    public function fresh(): Response
    {
        return $this->form('', []);
    }

    #[Route('GET', '/painel/pessoas/formularios/{nome}', 'panel', 'admin')]
    public function show(string $nome): Response
    {
        return $this->form($nome, $this->store->get('form', $nome) ?? throw new HttpError(404, 'error.not_found'));
    }

    /**
     * @param array<string, mixed> $f
     * @param array{chave: string, params: array<string, string|int|float>}|null $error
     */
    private function form(string $handle, array $f, ?array $error = null): Response
    {
        $rows = Data::maps($f, 'fields');
        for ($i = 0; $i < self::BLANK; ++$i) {
            $rows[] = [];
        }

        return $this->screen('formulario.twig', ['nome' => $handle, 'form' => $f, 'linhas' => $rows, 'tipos' => Forms::TYPES, 'formatos' => RemoteAction::FORMATS, 'dominios' => $this->remote->hosts(), 'chaves' => $this->captcha->ready(), 'modos' => Captcha::MODES, 'vias' => Handoff::VIA, 'erro' => $error,
            'situacoes' => self::padded(array_map(static fn (string|int $k, mixed $v): array => ['status' => (string) $k] + Data::toMap($v), array_keys(Data::map($f, 'remote_action.on_status')), Data::map($f, 'remote_action.on_status'))),
            'repasse' => self::padded(array_map(static fn (string|int $k, mixed $v): array => ['nome' => (string) $k, 'valor' => Data::toStr($v)], array_keys(Data::map($f, 'redirect_state.values')), Data::map($f, 'redirect_state.values'))),
            'corpo' => $this->json('corpo', Data::map($f, 'remote_action.body'), $error), 'cabecalhos' => $this->json('cabecalhos', Data::map($f, 'remote_action.headers'), $error)], $error === null ? 200 : 422);
    }

    /**
     * @param list<array<string, mixed>> $rows
     *
     * @return list<array<string, mixed>> com linhas em branco no fim, para acrescentar
     */
    private static function padded(array $rows): array
    {
        return [...$rows, [], []];
    }

    /**
     * O que a pessoa escreveu volta como estava quando há erro. Uma chave aqui é só o nome dela: o valor nunca aparece.
     *
     * @param array<string, mixed> $saved
     * @param array<string, mixed>|null $error
     */
    private function json(string $field, array $saved, ?array $error): string
    {
        return $error !== null ? $this->ctx->post($field) : ($saved === [] ? '' : Json::encode($saved, JSON_PRETTY_PRINT));
    }

    /** @return array<string, mixed> */
    private function posted(string $field, string $where): array
    {
        $text = trim($this->ctx->post($field));
        if ($text === '') {
            return [];
        }
        $v = json_decode($text, true, 32);

        return is_array($v) ? Data::toMap($v) : throw new ToolError('invalid_form', ['form' => $where, 'n' => 1], ['problems' => [['field' => $where, 'problem' => 'not JSON']]]);
    }

    /** @return array<string, array<string, string>> situação da API => o que dizer */
    private static function answers(mixed $rows): array
    {
        $out = [];
        foreach (Data::toMap($rows) as $r) {
            $r = array_map(static fn (mixed $v): string => trim(Data::toStr($v)), Data::toMap($r));
            if (($r['status'] ?? '') !== '') {
                $out[$r['status']] = array_filter(array_intersect_key($r, ['message' => 1, 'link_label' => 1, 'link_url' => 1]), static fn (string $v): bool => $v !== '');
            }
        }

        return $out;
    }

    /** @return array<string, string> */
    private static function handed(mixed $rows): array
    {
        $out = [];
        foreach (Data::toMap($rows) as $r) {
            $r = Data::toMap($r);
            if (trim(Data::str($r, 'nome')) !== '') {
                $out[trim(Data::str($r, 'nome'))] = trim(Data::str($r, 'valor'));
            }
        }

        return $out;
    }

    #[Route('POST', '/painel/pessoas/formularios/novo', 'panel', 'admin')]
    public function create(): Response
    {
        $label = Text::clean($this->ctx->post('name'), 120);
        $handle = Text::slug($label, 38);
        $handle = preg_match('/^[a-z]/', $handle) === 1 ? $handle : 'f-' . $handle;
        for ($i = 2, $base = $handle; $handle === 'novo' || $this->store->get('form', $handle) !== null; ++$i) {
            $handle = $base . '-' . $i;
        }

        return $this->store($handle, [], true);
    }

    #[Route('POST', '/painel/pessoas/formularios/{nome}', 'panel', 'admin')]
    public function save(string $nome): Response
    {
        return $this->store($nome, $this->store->get('form', $nome) ?? throw new HttpError(404, 'error.not_found'), false);
    }

    /** @param array<string, mixed> $old */
    private function store(string $handle, array $old, bool $new): Response
    {
        $p = Data::toMap($this->ctx->request->request->all());
        $url = trim(Data::str($p, 'url'));
        // O caminho do erro e o tempo de espera são de quem configurou a integração: a tela não os mostra e não os perde.
        $action = $url === '' ? null : ['url' => $url, 'format' => Data::str($p, 'format', 'json'), 'on_status' => self::answers($p['situacoes'] ?? null)] + Data::map($old, 'remote_action');
        $state = self::handed($p['repasse'] ?? null);
        $in = [
            'name' => Data::str($p, 'name'), 'submit' => Data::str($p, 'submit'), 'success' => Data::str($p, 'success'), 'redirect' => trim(Data::str($p, 'redirect')), 'redirect_preserve_query' => Data::str($p, 'campaign') === '1',
            'redirect_params' => preg_split('/[\s,;]+/', Data::str($p, 'params'), -1, PREG_SPLIT_NO_EMPTY) ?: [], 'captcha' => Data::str($p, 'captcha') === '1' ? Captcha::TURNSTILE : 'none', 'captcha_mode' => Data::str($p, 'captcha_mode', 'check'),
            'redirect_state' => $state === [] ? null : ['via' => Data::str($p, 'via', 'session'), 'values' => $state],
            'store_submissions' => Data::str($p, 'keep') === '1', 'remote_action' => $action, 'fields' => self::fields(Data::maps($p, 'fields'), array_column(Data::maps($old, 'fields'), null, 'name')),
        ];
        try {
            if ($action !== null) {
                $in['remote_action'] = array_replace($action, ['body' => $this->posted('corpo', 'body'), 'headers' => $this->posted('cabecalhos', 'headers')]);
            }
            $this->change->run('adjust.t_form', ['name' => $in['name'] === '' ? $handle : $in['name']], $this->ctx->actor(), function (Changeset $c) use ($handle, $in): void {
                $this->forms->save($c, $handle, $in);
            });
        } catch (ToolError $e) {
            return $this->form($new ? '' : $handle, $in, $this->change->problem($e));
        }

        return $this->redirect('/painel/pessoas/formularios/' . $handle, 'adjusted');
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @param array<array-key, array<string, mixed>> $old nome => campo
     *
     * @return list<array<string, mixed>>
     */
    private static function fields(array $rows, array $old): array
    {
        $out = [];
        $names = array_filter(array_map(static fn (array $r): string => Data::str($r, 'name'), $rows));
        foreach ($rows as $i => $r) {
            $label = trim(Data::str($r, 'label'));
            if ($label === '') {
                // Pergunta em branco: linha que sobrou, ou campo que a pessoa quis tirar.
                continue;
            }
            $name = Data::str($r, 'name');
            if ($name === '') {
                $base = $name = trim(substr((string) preg_replace('/^[^a-z]+/', '', str_replace('-', '_', Text::slug($label, 36))), 0, 36), '_') ?: 'campo';
                for ($n = 2; in_array($name, $names, true); ++$n) {
                    $name = $base . '_' . $n;
                }
                $names[] = $name;
            }
            $kept = Data::toMap($old[$name] ?? []);
            $type = Data::str($r, 'type', 'text');
            if (Data::str($kept, 'type') !== $type) {
                // As regras de um telefone não servem para uma data.
                $kept = [];
            }
            $out[] = [(int) Data::str($r, 'order', (string) (10 * ($i + 1))), ['name' => $name, 'label' => $label, 'type' => $type, 'required' => Data::str($r, 'required') === '1', 'help' => Data::str($r, 'help'), 'options' => array_values(array_filter(array_map(trim(...), explode("\n", Data::str($r, 'options')))))] + $kept];
        }
        usort($out, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($out, 1);
    }
}
