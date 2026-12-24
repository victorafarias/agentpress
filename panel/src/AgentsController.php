<?php

declare(strict_types=1);

namespace AgentPress\Panel;

use AgentPress\Agents\Agents;
use AgentPress\Agents\WaitController;
use AgentPress\Database\Db;
use AgentPress\Http\HttpError;
use AgentPress\Http\Route;
use AgentPress\Kernel\Emergency;
use AgentPress\Mcp\ForbiddenScopes;
use AgentPress\Mcp\Scopes;
use AgentPress\Plugins\Versions;
use AgentPress\Security\Crypto;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use Symfony\Component\HttpFoundation\Response;

/** Conexões dos agentes: criar, acompanhar, revogar. */
final class AgentsController extends PanelController
{
    public function __construct(private readonly Agents $agents, private readonly Crypto $crypto, private readonly Emergency $emergency, private readonly Versions $plugins, private readonly Db $db)
    {
    }

    #[Route('GET', '/painel/agentes', 'panel', 'viewer')]
    public function list(): Response
    {
        return $this->view->page('agentes.twig', ['agentes' => $this->agents->list(), 'pausado' => $this->emergency->paused(), 'ok' => $this->ctx->query('ok')]);
    }

    #[Route('GET', '/painel/agentes/novo', 'panel', 'admin', true)]
    public function form(): Response
    {
        return $this->formPage();
    }

    #[Route('POST', '/painel/agentes/novo', 'panel', 'admin', true)]
    public function create(): Response
    {
        return $this->grant(null);
    }

    #[Route('GET', '/painel/agentes/{id}', 'panel', 'viewer')]
    public function show(string $id): Response
    {
        $a = $this->agent($id);
        $tokens = [];
        foreach ($this->agents->tokens(Data::int($a, 'id')) as $t) {
            $expired = $t['expires_at'] !== null && Data::str($t, 'expires_at') <= Clock::sql();
            $tokens[] = ['id' => Data::str($t, 'public_id'), 'tipo' => Data::str($t, 'kind'), 'cliente' => Data::str($t, 'client_name'), 'permissoes' => Json::strings($t['scopes']), 'ips' => Json::strings($t['ip_allowlist'] ?? null),
                'vence' => $t['expires_at'], 'uso' => $t['last_used_at'], 'estado' => $t['revoked_at'] !== null ? 'revoked' : ($expired ? 'expired' : 'valid')];
        }

        return $this->view->page('agente.twig', [
            'agente' => $a, 'tokens' => $tokens, 'ok' => $this->ctx->query('ok'),
            'uso' => $this->db->rows("SELECT occurred_at, action, outcome, duration_ms FROM {audit_log} WHERE actor_type = 'agent' AND actor_id = ? ORDER BY id DESC LIMIT 30", [$a['id']]),
        ]);
    }

    #[Route('GET', '/painel/agentes/{id}/token', 'panel', 'admin', true)]
    public function tokenForm(string $id): Response
    {
        return $this->formPage([], $this->agent($id));
    }

    #[Route('POST', '/painel/agentes/{id}/token', 'panel', 'admin', true)]
    public function token(string $id): Response
    {
        return $this->grant($this->agent($id));
    }

    #[Route('POST', '/painel/agentes/{id}/revogar', 'panel', 'admin')]
    public function revoke(string $id): Response
    {
        $this->agents->revoke($id, $this->ctx->actor());

        return $this->redirect('/painel/agentes', 'revoked');
    }

    #[Route('POST', '/painel/agentes/{id}/token/{token}/revogar', 'panel', 'admin')]
    public function revokeToken(string $id, string $token): Response
    {
        $this->agents->revokeToken($token, $this->ctx->actor());

        return $this->redirect('/painel/agentes/' . Data::str($this->agent($id), 'public_id'), 'revoked');
    }

    /** @param array<string, mixed>|null $agent */
    private function grant(?array $agent): Response
    {
        $c = $this->ctx;
        $u = $c->user();
        $profile = $c->post('profile');
        // As ferramentas de cada plugin são uma permissão à parte, em qualquer perfil.
        $scopes = [...Scopes::PROFILES[$profile] ?? $c->postList('scopes'), ...array_intersect(array_keys($this->plugins->toolScopes()), $c->postList('plugins'))];
        $erro = null;
        $params = [];
        $ips = array_values(array_filter(array_map(trim(...), preg_split('/[\s,;]+/', $c->post('ips')) ?: []), static fn (string $s): bool => $s !== ''));
        foreach ($ips as $ip) {
            if (!self::validIp($ip)) {
                $erro = 'agents.ips_bad';
                $params = ['ip' => mb_substr($ip, 0, 60)];
            }
        }
        try {
            $scopes = Scopes::withPlugins($scopes);
        } catch (ForbiddenScopes) {
            $erro = 'agents.forbidden';
        }
        if ($erro === null && $agent !== null) {
            try {
                $this->agents->compatible(Data::int($agent, 'id'), $scopes);
            } catch (ForbiddenScopes) {
                $erro = 'agents.forbidden_agent';
            }
        }
        if ($scopes === []) {
            $erro = 'agents.no_scopes';
        } elseif (in_array('code:write', $scopes, true)) {
            if (!$u->has2fa) {
                $erro = 'agents.code_needs_2fa';
            } elseif (!$c->session()->sudo2fa()) {
                // Código pede o segundo fator agora, não só no login.
                return $this->redirect('/painel/confirmar?codigo=1&para=' . rawurlencode($c->path));
            }
        }
        if ($erro !== null) {
            return $this->formPage(['erro' => $erro, 'erro_params' => $params], $agent, 422);
        }
        $a = $agent ?? $this->agents->create($c->post('name'), $u, $c->actor());
        $days = (int) $c->post('days');
        $raw = $this->agents->personalToken(Data::int($a, 'id'), $scopes, $u, $c->actor(), $days > 0 ? $days : null, $ips);
        $id = Data::str($a, 'public_id');

        return $this->view->page('agente_pronto.twig', ['token' => $raw, 'endereco' => $this->agents->resource(), 'id' => $id, 'espera' => WaitController::path($id, $this->crypto), 'servidor' => self::serverName($this->config->host())]);
    }

    /**
     * @param array<string, mixed> $vars
     * @param array<string, mixed>|null $agent
     */
    private function formPage(array $vars = [], ?array $agent = null, int $status = 200): Response
    {
        return $this->view->page('agente_novo.twig', $vars + [
            'agente' => $agent, 'oauth' => $agent === null && $this->config->basePath() === '' ? $this->agents->resource() : null, 'erro' => null, 'erro_params' => [], 'perfis' => array_keys(Scopes::PROFILES), 'permissoes' => Scopes::ALL, 'plugins' => $this->plugins->toolScopes(), 'plugins_marcados' => $this->ctx->postList('plugins'), 'perfis_permissoes' => Scopes::PROFILES,
            'nome' => $this->ctx->post('name'), 'perfil' => $this->ctx->post('profile') === '' ? 'builder' : $this->ctx->post('profile'), 'marcadas' => $this->ctx->postList('scopes'),
            'dias' => $this->ctx->post('days'), 'ips' => $this->ctx->post('ips'), 'instalacao' => $this->ctx->query('instalacao') !== '',
        ], $status);
    }

    /** @return array<string, mixed> */
    private function agent(string $id): array
    {
        return $this->agents->find($id) ?? throw new HttpError(404, 'error.not_found');
    }

    private static function validIp(string $ip): bool
    {
        [$addr, $bits] = explode('/', $ip . '/', 2);
        $bits = rtrim($bits, '/');
        if (filter_var($addr, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        return $bits === '' || (ctype_digit($bits) && (int) $bits <= (str_contains($addr, ':') ? 128 : 32));
    }

    private static function serverName(string $host): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower(preg_replace('/^www\./', '', $host) ?? $host)), '-');
    }
}
