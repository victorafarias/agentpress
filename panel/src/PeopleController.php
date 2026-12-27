<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Audit\AuditLog;
use AgentPress\Content\ObjectStore;
use AgentPress\Forms\RemoteAction;
use AgentPress\Forms\Submissions;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Log\Redactor;
use AgentPress\Mcp\ToolError;
use AgentPress\Members\Groups;
use AgentPress\Members\Member;
use AgentPress\Members\Members;
use AgentPress\Security\Secrets;
use AgentPress\Settings\Settings;
use AgentPress\Settings\SettingsEditor;
use AgentPress\Site\PageCache;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Query;
use AgentPress\Support\Text;
use AgentPress\Support\VisitCookies;
use AgentPress\Theme\Fonts;
use AgentPress\Users\User;
use AgentPress\Users\Users;
use Symfony\Component\HttpFoundation\Response;

/** Equipe, membros, grupos e mensagens. Dados pessoais de membros e visitantes só aparecem para administradores. */
final class PeopleController extends PanelController
{
    private const PER_PAGE = 30;

    public function __construct(
        private readonly Users $users,
        private readonly Members $members,
        private readonly Groups $groups,
        private readonly Submissions $submissions,
        private readonly ObjectStore $store,
        private readonly Settings $settings,
        private readonly AuditLog $audit,
        private readonly PageCache $cache,
        private readonly RemoteAction $remote,
        private readonly Secrets $secrets,
    ) {
    }

    /** @param array<string, mixed> $vars */
    private function screen(string $template, string $tab, array $vars, int $status = 200): Response
    {
        return $this->view->page($template, $vars + ['aba' => $tab, 'novas' => $this->ctx->user()->atLeast('admin') ? $this->submissions->unread() : 0, 'ok' => $this->ctx->query('ok'), 'erro' => null], $status);
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array{chave: string, params: array<string, mixed>}
     */
    private static function problem(ToolError $e, array $params = []): array
    {
        return ['chave' => 'tool.' . $e->error, 'params' => $e->params + $params];
    }

    // --- Equipe ---

    #[Route('GET', '/painel/pessoas', 'panel', 'viewer')]
    public function team(): Response
    {
        return $this->teamPage();
    }

    /** @param array<string, mixed> $vars */
    private function teamPage(array $vars = [], int $status = 200): Response
    {
        return $this->screen('pessoas.twig', 'equipe', $vars + ['equipe' => $this->users->all(), 'convites' => $this->ctx->user()->atLeast('admin') ? $this->users->invites() : [], 'convite' => null, 'nome' => '', 'email' => ''], $status);
    }

    #[Route('POST', '/painel/pessoas/convidar', 'panel', 'admin', true)]
    public function invite(): Response
    {
        $c = $this->ctx;
        $name = Text::clean($c->post('name'), 120);
        $email = Text::email($c->post('email'));
        $role = $c->post('role') === 'admin' ? 'admin' : 'viewer';
        if ($role === 'admin' && !$c->user()->atLeast('owner')) {
            throw new HttpError(403, 'error.forbidden');
        }
        $erro = $email === null ? 'tool.invalid_email' : ($name === '' ? 'people.name_needed' : ($this->users->byEmail($email) !== null ? 'tool.user_exists' : null));
        if ($erro !== null || $email === null) {
            return $this->teamPage(['erro' => ['chave' => $erro, 'params' => []], 'nome' => $name, 'email' => $c->post('email')], 422);
        }

        // O link aparece aqui também: se o e-mail da hospedagem falhar, a pessoa pode ser avisada por outro meio.
        return $this->teamPage(['convite' => $this->users->invite($email, $name, $role, $c->actor())]);
    }

    #[Route('POST', '/painel/pessoas/convites/{id}/cancelar', 'panel', 'admin')]
    public function cancelInvite(string $id): Response
    {
        $this->users->cancelInvite($id, $this->ctx->actor());

        return $this->redirect('/painel/pessoas', 'cancelled');
    }

    private function user(string $id): User
    {
        $u = $this->users->byPublicId($id) ?? throw new HttpError(404, 'error.not_found');
        if ($u->role === 'owner' || $u->id === $this->ctx->user()->id) {
            throw new HttpError(403, 'error.forbidden');
        }

        return $u;
    }

    #[Route('POST', '/painel/pessoas/equipe/{id}/papel', 'panel', 'owner', true)]
    public function role(string $id): Response
    {
        $this->users->setRole($this->user($id), $this->ctx->post('role') === 'admin' ? 'admin' : 'viewer', $this->ctx->actor());

        return $this->redirect('/painel/pessoas', 'saved');
    }

    #[Route('POST', '/painel/pessoas/equipe/{id}/situacao', 'panel', 'admin', true)]
    public function userStatus(string $id): Response
    {
        $u = $this->user($id);
        if ($u->role === 'admin' && !$this->ctx->user()->atLeast('owner')) {
            throw new HttpError(403, 'error.forbidden');
        }
        $this->users->setStatus($u, $this->ctx->post('status') === 'active' ? 'active' : 'suspended', $this->ctx->actor());

        return $this->redirect('/painel/pessoas', 'saved');
    }

    // --- Membros ---

    #[Route('GET', '/painel/pessoas/membros', 'panel', 'admin')]
    public function members(): Response
    {
        return $this->membersPage();
    }

    /** @param array<string, mixed> $vars */
    private function membersPage(array $vars = [], int $status = 200): Response
    {
        $c = $this->ctx;
        $q = ['query' => Text::clean($c->query('q'), 100), 'status' => in_array($c->query('situacao'), Members::STATUSES, true) ? $c->query('situacao') : '', 'group' => $c->query('grupo')];
        $page = max(1, (int) $c->query('pagina'));
        $r = $this->members->search($q, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $rows = array_map(fn (Member $m): array => ['id' => $m->publicId, 'nome' => $m->name, 'email' => $m->email, 'situacao' => $m->status, 'entrou' => $m->lastLoginAt, 'grupos' => array_column(array_filter($this->groups->of($m->id), static fn (array $g): bool => $g['active']), 'name')], $r['rows']);

        return $this->screen('pessoas_membros.twig', 'membros', $vars + [
            'membros' => $rows, 'total' => $r['total'], 'q' => $q['query'], 'situacao' => $q['status'], 'situacoes' => Members::STATUSES, 'grupo' => $q['group'], 'grupos' => $this->groups->all(), 'pagina' => $page, 'paginas' => (int) ceil($r['total'] / self::PER_PAGE),
            'filtrado' => implode('', $q) !== '', 'cadastro' => $this->settings->bool('members.registration'), 'nome' => '', 'email' => '', 'apagado' => null, 'confirmar' => null,
        ], $status);
    }

    #[Route('POST', '/painel/pessoas/membros', 'panel', 'admin')]
    public function createMember(): Response
    {
        $c = $this->ctx;
        try {
            if ($this->members->byEmail($c->post('email')) !== null) {
                throw new ToolError('member_email_taken');
            }
            $groups = array_map(static fn (string $g): array => ['group' => $g, 'until' => $c->post('until')], array_filter([$c->post('group')], static fn (string $g): bool => $g !== ''));
            [$m] = $this->members->save(['email' => $c->post('email'), 'name' => $c->post('name'), 'groups' => $groups]);
        } catch (ToolError $e) {
            return $this->membersPage(['erro' => self::problem($e), 'nome' => $c->post('name'), 'email' => $c->post('email')], 422);
        }
        $this->audit->write($c->actor(), 'member.created', 'ok', [], 'member', $m->publicId);

        return $this->redirect('/painel/pessoas/membros/' . $m->publicId, 'invited');
    }

    #[Route('POST', '/painel/pessoas/cadastro', 'panel', 'admin')]
    public function registration(): Response
    {
        $on = $this->ctx->post('registration') === '1';
        $this->settings->set('members.registration', $on);
        $this->cache->clear();
        $this->audit->write($this->ctx->actor(), 'settings.updated', 'ok', ['members.registration' => $on]);

        return $this->redirect('/painel/pessoas/membros', 'saved');
    }

    private function memberOf(string $id): Member
    {
        return $this->members->find($id) ?? throw new HttpError(404, 'error.not_found');
    }

    #[Route('GET', '/painel/pessoas/membros/{id}', 'panel', 'admin')]
    public function member(string $id): Response
    {
        return $this->memberPage($this->memberOf($id));
    }

    /** @param array{chave: string, params: array<string, mixed>}|null $error */
    private function memberPage(Member $m, ?array $error = null, int $status = 200): Response
    {
        $mine = $this->groups->of($m->id);

        return $this->screen('pessoas_membro.twig', 'membros', ['membro' => $m, 'acessos' => $mine, 'grupos' => $this->groups->all(), 'mensagens' => $this->submissions->withEmail($m->email), 'erro' => $error, 'sem_senha' => !$this->members->hasPassword($m)], $status);
    }

    #[Route('POST', '/painel/pessoas/membros/{id}', 'panel', 'admin')]
    public function changeMember(string $id): Response
    {
        $c = $this->ctx;
        $m = $this->memberOf($id);
        $do = $c->post('acao');
        try {
            match ($do) {
                'dados' => $this->members->save(['member_id' => $m->publicId, 'name' => $c->post('name'), 'email' => $c->post('email')]),
                'grupo' => $this->members->save(['member_id' => $m->publicId, 'groups' => [['group' => $c->post('group'), 'until' => $c->post('until')]]]),
                'sair-do-grupo' => $this->members->save(['member_id' => $m->publicId, 'remove_groups' => [$c->post('group')]]),
                'suspender' => $this->members->save(['member_id' => $m->publicId, 'status' => 'suspended']),
                'reativar' => $this->members->save(['member_id' => $m->publicId, 'status' => 'active']),
                'convidar' => $this->members->invite($m),
                default => throw new HttpError(404, 'error.not_found'),
            };
        } catch (ToolError $e) {
            return $this->memberPage($m, self::problem($e), 422);
        }
        $this->audit->write($c->actor(), 'member.changed', 'ok', ['what' => $do] + ($c->post('group') === '' ? [] : ['group' => $c->post('group')]), 'member', $m->publicId);

        return $this->redirect('/painel/pessoas/membros/' . $m->publicId, $do === 'convidar' ? 'invited' : 'saved');
    }

    /** Pedido de titular: cópia ou exclusão de tudo que traz um e-mail, seja de membro ou de quem só escreveu. */
    #[Route('POST', '/painel/pessoas/dados', 'panel', 'admin', true)]
    public function personalData(): Response
    {
        $email = Text::email($this->ctx->post('email'));
        if ($email === null) {
            return $this->membersPage(['erro' => ['chave' => 'tool.invalid_email', 'params' => []]], 422);
        }
        $m = $this->members->byEmail($email);
        if ($this->ctx->post('acao') === 'exportar') {
            $this->audit->write($this->ctx->actor(), 'member.exported', 'ok', [], 'member', $m?->publicId);

            return new Response(Json::encode($this->members->export($email), JSON_PRETTY_PRINT), 200, ['Content-Type' => 'application/json; charset=utf-8', 'Content-Disposition' => 'attachment; filename="dados.json"']);
        }

        if ($this->ctx->post('confirmado') !== '1') {
            // Primeiro mostra o que vai sair: um e-mail digitado errado não apaga outra pessoa.
            return $this->membersPage(['confirmar' => ['email' => $email, 'nome' => $m?->name, 'mensagens' => count($this->submissions->withEmail($email))]]);
        }

        return $this->membersPage(['apagado' => $this->members->erase($email, $this->ctx->actor())]);
    }

    // --- Grupos ---

    #[Route('GET', '/painel/pessoas/grupos', 'panel', 'viewer')]
    public function groups(): Response
    {
        return $this->groupsPage();
    }

    /** @param array{chave: string, params: array<string, mixed>}|null $error */
    private function groupsPage(?array $error = null, int $status = 200): Response
    {
        return $this->screen('pessoas_grupos.twig', 'grupos', ['grupos' => array_map(fn (array $g): array => $g + ['usos' => $this->groups->uses(Data::str($g, 'slug'))], $this->groups->all()), 'erro' => $error, 'nome' => $this->ctx->post('name')], $status);
    }

    #[Route('POST', '/painel/pessoas/grupos', 'panel', 'admin')]
    public function saveGroup(): Response
    {
        $c = $this->ctx;
        try {
            if ($c->post('acao') === 'remover') {
                $this->groups->remove($c->post('group'));
                $slug = $c->post('group');
            } else {
                $slug = $this->groups->save($c->post('group'), $c->post('name'), $c->post('default') === '1')['group'];
            }
        } catch (ToolError $e) {
            return $this->groupsPage(self::problem($e), 422);
        }
        $this->audit->write($c->actor(), 'member_group.' . ($c->post('acao') === 'remover' ? 'removed' : 'saved'), 'ok', ['group' => $slug], 'member_group');

        return $this->redirect('/painel/pessoas/grupos', 'saved');
    }

    // --- Mensagens ---

    #[Route('GET', '/painel/pessoas/mensagens', 'panel', 'admin')]
    public function messages(): Response
    {
        return $this->messagesPage();
    }

    /** @param array{chave: string, params: array<string, mixed>}|null $error */
    private function messagesPage(?array $error = null, int $status = 200): Response
    {
        $c = $this->ctx;
        $q = ['form' => $c->query('formulario'), 'status' => in_array($c->query('situacao'), [...Submissions::STATUSES, 'all'], true) ? $c->query('situacao') : '', 'query' => Text::clean($c->query('q'), 100)];
        $page = max(1, (int) $c->query('pagina'));
        $r = $this->submissions->search($q, self::PER_PAGE, ($page - 1) * self::PER_PAGE);
        $rows = array_map(static function (array $m): array {
            $text = array_map(static fn (array $f): string => is_array($f['value'] ?? null) ? implode(', ', Data::strings($f, 'value')) : Data::str($f, 'value'), Data::maps($m, 'fields'));

            return ['id' => $m['id'], 'formulario' => $m['form_name'], 'situacao' => $m['status'], 'quando' => $m['submitted_at'], 'resumo' => Text::excerpt(htmlspecialchars(implode(' · ', $text)), 110)];
        }, $r['rows']);

        return $this->screen('pessoas_mensagens.twig', 'mensagens', [
            'mensagens' => $rows, 'total' => $r['total'], 'formularios' => array_map(static fn (array $f): string => Data::str($f, 'name'), $this->store->all('form')), 'formulario' => $q['form'], 'situacao' => $q['status'], 'situacoes' => [...Submissions::STATUSES, 'all'], 'q' => $q['query'],
            'pagina' => $page, 'paginas' => (int) ceil($r['total'] / self::PER_PAGE), 'filtrado' => implode('', $q) !== '', 'avisar' => $this->settings->str('forms.notify_to'), 'guarda' => $this->settings->int('forms.retention_days'), 'erro' => $error,
            'dominios' => implode(', ', $this->remote->hosts()), 'segredos' => $this->secrets->names(),
            'turnstile' => ['chave' => $this->settings->str('forms.turnstile_site_key'), 'segredo' => $this->settings->str('forms.turnstile_secret') !== ''], 'fontes' => $this->settings->str('fonts.provider'),
            'campanha' => ['hosts' => $this->settings->str('links.campaign_hosts'), 'params' => $this->settings->str('links.campaign_params'), 'cookies' => $this->settings->str('links.campaign_cookies')],
        ], $status);
    }

    #[Route('POST', '/painel/pessoas/mensagens', 'panel', 'admin', true)]
    public function messageSettings(): Response
    {
        $c = $this->ctx;
        $list = array_values(array_filter(preg_split('/[\s,;]+/', $c->post('notify_to')) ?: [], static fn (string $s): bool => $s !== ''));
        $days = (int) $c->post('days');
        foreach ($list as $e) {
            if (Text::email($e) === null) {
                return $this->messagesPage(['chave' => 'tool.invalid_email', 'params' => []], 422);
            }
        }
        $this->settings->set('forms.notify_to', implode(', ', array_slice($list, 0, 10)));
        $this->settings->set('forms.retention_days', max(1, min(1825, $days)));
        $this->audit->write($c->actor(), 'settings.updated', 'ok', ['forms.notify_to' => count($list), 'forms.retention_days' => $days]);

        return $this->redirect('/painel/pessoas/mensagens', 'saved');
    }

    /** Para onde os formulários podem enviar e as chaves que levam. Fica no painel para o valor não passar por um agente. */
    #[Route('POST', '/painel/pessoas/integracoes', 'panel', 'admin', true)]
    public function integrations(): Response
    {
        $c = $this->ctx;
        $name = strtoupper(trim($c->post('name')));
        switch ($c->post('acao')) {
            case 'dominios':
                $given = array_filter(preg_split('/[\s,;]+/', $c->post('hosts')) ?: [], static fn (string $s): bool => $s !== '');
                $hosts = RemoteAction::parseHosts($c->post('hosts'));
                if (count($hosts) !== count(array_unique(array_map(mb_strtolower(...), $given)))) {
                    return $this->messagesPage(['chave' => 'people.host_invalid', 'params' => []], 422);
                }
                $this->settings->set('forms.remote_hosts', implode(', ', array_slice($hosts, 0, 20)));
                $this->audit->write($c->actor(), 'settings.updated', 'ok', ['forms.remote_hosts' => implode(', ', $hosts)]);
                break;
            case 'guardar':
                $value = trim($c->post('secret_value'));
                if (!Secrets::validName($name) || $value === '' || strlen($value) > 4000 || preg_match('/[\x00-\x1F\x7F]/', $value) === 1) {
                    return $this->messagesPage(['chave' => 'people.secret_invalid', 'params' => []], 422);
                }
                $this->secrets->set($name, $value);
                $this->audit->write($c->actor(), 'settings.updated', 'ok', ['integration_saved' => $name]);
                break;
            case 'turnstile':
                $key = trim($c->post('site_key'));
                $value = trim($c->post('turnstile_secret'));
                if (preg_match('/^[A-Za-z0-9_-]{0,100}$/D', $key) !== 1 || preg_match('/^[A-Za-z0-9_-]{0,200}$/D', $value) !== 1) {
                    return $this->messagesPage(['chave' => 'people.turnstile_invalid', 'params' => []], 422);
                }
                $this->settings->set('forms.turnstile_site_key', $key);
                if ($value !== '' || $key === '') {
                    // Sem a chave do site, a secreta não serve para nada e não fica guardada.
                    $this->settings->set('forms.turnstile_secret', $value);
                }
                Redactor::register($value);
                $this->cache->clear();
                $this->audit->write($c->actor(), 'settings.updated', 'ok', ['forms.turnstile' => $key !== '']);
                break;
            case 'campanha':
                $hosts = RemoteAction::parseHosts($c->post('campaign_hosts'));
                $given = SettingsEditor::names(mb_strtolower($c->post('campaign_hosts')));
                $names = SettingsEditor::names($c->post('campaign_params'));
                [$cookies, $wrong] = VisitCookies::pairs($c->post('campaign_cookies'));
                if (count($hosts) !== count($given)) {
                    return $this->messagesPage(['chave' => 'people.host_invalid', 'params' => []], 422);
                }
                if ($wrong !== '' || Query::wrongNames($names) !== '') {
                    return $this->messagesPage(['chave' => 'people.campaign_invalid', 'params' => []], 422);
                }
                $new = ['links.campaign_hosts' => implode(', ', $hosts), 'links.campaign_params' => implode(', ', $names), 'links.campaign_cookies' => implode(', ', array_map(static fn (string $p, string $k): string => $p . '=' . $k, array_map(strval(...), array_keys($cookies)), $cookies))];
                foreach ($new as $k => $v) {
                    $this->settings->set($k, $v);
                }
                $this->cache->clear();
                $this->audit->write($c->actor(), 'settings.updated', 'ok', $new);
                break;
            case 'fontes':
                $provider = isset(Fonts::PROVIDERS[$c->post('provider')]) ? $c->post('provider') : '';
                $this->settings->set('fonts.provider', $provider);
                $this->cache->clear();
                $this->audit->write($c->actor(), 'settings.updated', 'ok', ['fonts.provider' => $provider]);
                break;
            case 'apagar':
                $this->secrets->delete($name);
                $this->audit->write($c->actor(), 'settings.updated', 'ok', ['integration_removed' => $name]);
                break;
            default:
                throw new HttpError(404, 'error.not_found');
        }

        return $this->redirect('/painel/pessoas/mensagens', 'saved');
    }

    #[Route('GET', '/painel/pessoas/mensagens/{id}', 'panel', 'admin')]
    public function message(string $id): Response
    {
        $m = $this->submissions->find($id) ?? throw new HttpError(404, 'error.not_found');
        if ($m['status'] === 'new') {
            $this->submissions->mark($id, 'read');
        }

        return $this->screen('pessoas_mensagem.twig', 'mensagens', ['mensagem' => $m]);
    }

    #[Route('POST', '/painel/pessoas/mensagens/{id}', 'panel', 'admin')]
    public function changeMessage(string $id): Response
    {
        $do = $this->ctx->post('acao');
        $done = $do === 'apagar' ? $this->submissions->delete($id) : $this->submissions->mark($id, $do);
        if (!$done) {
            throw new HttpError(404, 'error.not_found');
        }
        $this->audit->write($this->ctx->actor(), 'message.' . ($do === 'apagar' ? 'deleted' : 'marked'), 'ok', $do === 'apagar' ? [] : ['status' => $do], 'message', $id);

        return $this->redirect('/painel/pessoas/mensagens', 'saved');
    }
}
