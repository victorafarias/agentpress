<?php

declare(strict_types=1);

namespace AgentPress\Agents;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Log\Redactor;
use AgentPress\Mail\Mailer;
use AgentPress\Mcp\ForbiddenScopes;
use AgentPress\Mcp\Principal;
use AgentPress\Mcp\Scopes;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\Users\User;
use AgentPress\Users\Users;
use Symfony\Component\HttpFoundation\IpUtils;

/** Agentes conectados e os tokens deles. Do token só o hash fica no banco. */
final readonly class Agents
{
    public const DAYS = 90;

    public const DAYS_CODE = 30;

    public function __construct(private Db $db, private Config $config, private AuditLog $audit, private Mailer $mailer, private Users $users)
    {
    }

    /** Endereço canônico para o qual os tokens valem. */
    public function resource(): string
    {
        return $this->config->url() . '/mcp';
    }

    /** @return array{id: int, public_id: string} */
    public function create(string $name, User $owner, Actor $by): array
    {
        $name = Text::clean($name, 120);
        $pid = Ids::ulid();
        $id = $this->db->insert('agents', ['public_id' => $pid, 'name' => $name === '' ? 'Agente' : $name, 'owner_id' => $owner->id, 'status' => 'active', 'created_at' => Clock::sql()]);
        $this->audit->write($by, 'agent.created', 'ok', ['name' => $name], 'agent', $pid);

        return ['id' => $id, 'public_id' => $pid];
    }

    /**
     * Token pessoal, mostrado uma única vez.
     *
     * @param list<string> $scopes
     * @param list<string> $ips
     */
    public function personalToken(int $agentId, array $scopes, User $owner, Actor $by, ?int $days = null, array $ips = []): string
    {
        $scopes = $this->allowed($scopes, $owner);
        $max = in_array('code:write', $scopes, true) ? self::DAYS_CODE : 365;
        $days = max(1, min($max, $days ?? (in_array('code:write', $scopes, true) ? self::DAYS_CODE : self::DAYS)));
        [$raw, $id] = $this->issue('personal', $agentId, $scopes, '+' . $days . ' days', null, null, $ips);
        $this->audit->write($by, 'token.created', 'ok', ['scopes' => $scopes, 'days' => $days, 'ips' => count($ips)], 'token', $id);
        $this->announce($agentId, $scopes, $owner);

        return $raw;
    }

    /**
     * @param list<string> $scopes
     * @param list<string> $ips
     *
     * @return array{string, string} token em claro e identificador público
     */
    public function issue(string $kind, int $agentId, array $scopes, string $ttl, ?int $clientId = null, ?string $family = null, array $ips = []): array
    {
        $scopes = Scopes::withPlugins($scopes);
        $this->compatible($agentId, $scopes);
        $pid = Ids::ulid();
        $secret = Ids::secret();
        $this->db->insert('access_tokens', [
            'public_id' => $pid, 'secret_hash' => hash('sha256', $secret, true), 'kind' => $kind, 'agent_id' => $agentId, 'client_id' => $clientId, 'family_id' => $family,
            'scopes' => Json::encode($scopes), 'resource' => $this->resource(), 'ip_allowlist' => $ips === [] ? null : Json::encode($ips), 'expires_at' => Clock::sql($ttl), 'created_at' => Clock::sql(),
        ]);
        $raw = ($kind === 'oauth_refresh' ? 'agr_' : 'agp_') . $pid . '_' . $secret;
        Redactor::register($raw);

        return [$raw, $pid];
    }

    /**
     * Dois acessos do mesmo agente não podem somar a combinação proibida: quem usa os dois é o mesmo programa.
     *
     * @param list<string> $scopes
     *
     * @throws ForbiddenScopes
     */
    public function compatible(int $agentId, array $scopes): void
    {
        $all = $scopes;
        foreach ($this->db->column('SELECT scopes FROM {access_tokens} WHERE agent_id = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?)', [$agentId, Clock::sql()]) as $other) {
            $all = [...$all, ...Json::strings($other)];
        }
        Scopes::check(array_values(array_unique($all)));
    }

    /**
     * Linha do token, se o segredo confere. Não verifica validade nem revogação.
     *
     * @return array<string, mixed>|null
     */
    public function lookup(#[\SensitiveParameter] string $raw): ?array
    {
        if (preg_match('/^ag[pr]_([0-9A-HJKMNP-TV-Z]{26})_([A-Za-z0-9_-]{43})$/D', $raw, $m) !== 1) {
            return null;
        }
        $r = $this->db->row('SELECT * FROM {access_tokens} WHERE public_id = ?', [$m[1]]);

        return $r !== null && hash_equals(Data::str($r, 'secret_hash'), hash('sha256', $m[2], true)) ? $r : null;
    }

    /** Confere tudo a cada chamada: revogar vale na seguinte. */
    public function authenticate(#[\SensitiveParameter] string $raw, string $ip): ?Principal
    {
        Redactor::register($raw);
        $t = $this->lookup($raw);
        if ($t === null || !in_array($t['kind'], ['personal', 'oauth_access'], true) || $t['revoked_at'] !== null || Data::str($t, 'resource') !== $this->resource()) {
            return null;
        }
        if ($t['expires_at'] !== null && Data::str($t, 'expires_at') <= Clock::sql()) {
            return null;
        }
        $ips = Json::strings($t['ip_allowlist'] ?? null);
        if ($ips !== [] && !IpUtils::checkIp($ip, $ips)) {
            return null;
        }

        return $this->principal($t, true);
    }

    /** Quem está por trás de um token agora, para o que ele pediu há pouco e só chega depois. */
    public function still(int $tokenId): ?Principal
    {
        $t = $this->db->row('SELECT * FROM {access_tokens} WHERE id = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > ?)', [$tokenId, Clock::sql()]);

        return $t === null ? null : $this->principal($t, false);
    }

    /** @param array<string, mixed> $t */
    private function principal(array $t, bool $seen): ?Principal
    {
        $a = $this->db->row('SELECT * FROM {agents} WHERE id = ?', [$t['agent_id']]);
        if ($a === null || $a['status'] !== 'active') {
            return null;
        }
        $owner = $this->users->find(Data::int($a, 'owner_id'));
        if ($owner === null || $owner->status !== 'active' || !$owner->atLeast('admin')) {
            // O agente vale enquanto o responsável puder conceder acesso.
            return null;
        }
        $scopes = Json::strings($t['scopes']);
        if (!$owner->has2fa) {
            // Sem segundo fator, a permissão de código deixa de valer, mesmo em token já emitido.
            $scopes = array_values(array_diff($scopes, ['code:write']));
        }
        $now = Clock::sql();
        if ($seen && Data::str($t, 'last_used_at') < Clock::sql('-1 minute')) {
            $this->db->update('access_tokens', ['last_used_at' => $now], ['id' => $t['id']]);
            $this->db->update('agents', ['last_seen_at' => $now], ['id' => $a['id']]);
        }

        return new Principal(Data::int($t, 'id'), Data::int($a, 'id'), Data::str($a, 'public_id'), Data::str($a, 'name'), $owner->id, $scopes, Data::str($t, 'kind'));
    }

    /**
     * Permissões que esta pessoa pode conceder.
     *
     * @param list<string> $scopes
     *
     * @return list<string>
     *
     * @throws ForbiddenScopes
     */
    public function allowed(array $scopes, User $owner): array
    {
        $scopes = Scopes::withPlugins($scopes);
        if (!$owner->atLeast('admin')) {
            return [];
        }

        return $owner->has2fa ? $scopes : array_values(array_diff($scopes, ['code:write']));
    }

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        return $this->db->rows('SELECT a.*, u.name AS owner_name,
            (SELECT COUNT(*) FROM {access_tokens} t WHERE t.agent_id = a.id AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at > :now)) AS live_tokens,
            (SELECT COUNT(*) FROM {changesets} c WHERE c.actor_type = \'agent\' AND c.actor_id = a.id AND c.status IN (\'published\', \'reverted\') AND c.published_at > :week) AS recent_changes
            FROM {agents} a JOIN {users} u ON u.id = a.owner_id WHERE a.status <> \'revoked\' ORDER BY a.last_seen_at DESC, a.id DESC', ['now' => Clock::sql(), 'week' => Clock::sql('-7 days')]);
    }

    /** @return array<string, mixed>|null */
    public function find(string $publicId): ?array
    {
        return $this->db->row('SELECT * FROM {agents} WHERE public_id = ?', [$publicId]);
    }

    /** @return list<array<string, mixed>> tokens que ainda valem ou foram usados há pouco */
    public function tokens(int $agentId): array
    {
        return $this->db->rows('SELECT t.public_id, t.kind, t.scopes, t.ip_allowlist, t.expires_at, t.last_used_at, t.revoked_at, t.created_at, c.name AS client_name FROM {access_tokens} t LEFT JOIN {oauth_clients} c ON c.id = t.client_id
            WHERE t.agent_id = ? AND t.kind <> \'oauth_access\' AND NOT (t.kind = \'oauth_refresh\' AND t.revoked_at IS NOT NULL) ORDER BY t.revoked_at IS NOT NULL, t.id DESC LIMIT 30', [$agentId]);
    }

    public function activeCount(): int
    {
        return $this->db->int("SELECT COUNT(DISTINCT a.id) FROM {agents} a JOIN {access_tokens} t ON t.agent_id = a.id WHERE a.status = 'active' AND t.revoked_at IS NULL AND (t.expires_at IS NULL OR t.expires_at > ?)", [Clock::sql()]);
    }

    public function connected(string $publicId): bool
    {
        return $this->db->value('SELECT last_seen_at FROM {agents} WHERE public_id = ?', [$publicId]) !== null;
    }

    /** Desliga o agente e todos os tokens dele. */
    public function revoke(string $publicId, Actor $by): bool
    {
        return $this->db->tx(function () use ($publicId, $by): bool {
            $a = $this->find($publicId);
            if ($a === null || $a['status'] === 'revoked') {
                return false;
            }
            $this->db->update('agents', ['status' => 'revoked'], ['id' => $a['id']]);
            $this->db->exec('UPDATE {access_tokens} SET revoked_at = ? WHERE agent_id = ? AND revoked_at IS NULL', [Clock::sql(), $a['id']]);
            $this->audit->write($by, 'agent.revoked', 'ok', [], 'agent', $publicId);

            return true;
        });
    }

    public function revokeToken(string $publicId, Actor $by): bool
    {
        $t = $this->db->row('SELECT * FROM {access_tokens} WHERE public_id = ?', [$publicId]);
        if ($t === null || $t['revoked_at'] !== null) {
            return false;
        }
        if ($t['family_id'] !== null) {
            $this->revokeFamily(Data::str($t, 'family_id'));
        }
        $this->db->update('access_tokens', ['revoked_at' => Clock::sql()], ['id' => $t['id']]);
        $this->audit->write($by, 'token.revoked', 'ok', [], 'token', $publicId);

        return true;
    }

    public function revokeFamily(string $family): void
    {
        $this->db->exec('UPDATE {access_tokens} SET revoked_at = ? WHERE family_id = ? AND revoked_at IS NULL', [Clock::sql(), $family]);
    }

    /**
     * Avisa o responsável de um agente novo e, à parte, da permissão de código.
     *
     * @param list<string> $scopes
     */
    public function announce(int $agentId, array $scopes, User $owner): void
    {
        $a = $this->db->row('SELECT name, public_id FROM {agents} WHERE id = ?', [$agentId]) ?? [];
        $link = $this->config->url() . '/painel/agentes/' . Data::str($a, 'public_id');
        $code = in_array('code:write', $scopes, true);
        $to = [$owner];
        $site = $this->users->owner();
        if ($site !== null && $site->id !== $owner->id) {
            $to[] = $site;
        }
        foreach ($to as $u) {
            $this->mailer->notify($u->email, $code ? 'mail.agent_code' : 'mail.agent_new', ['agent' => Data::str($a, 'name'), 'who' => $owner->name], $u->locale, $link);
        }
    }
}
