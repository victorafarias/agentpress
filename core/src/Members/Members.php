<?php

declare(strict_types=1);

namespace AgentPress\Members;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Forms\Submissions;
use AgentPress\Mail\Mailer;
use AgentPress\Mcp\ToolError;
use AgentPress\Plugin\Events;
use AgentPress\Plugins\Bus;
use AgentPress\Plugins\PersonalData;
use AgentPress\Security\Crypto;
use AgentPress\Security\Passwords;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\System\DailyTask;
use AgentPress\Users\OneTimeTokens;
use AgentPress\Users\Session;
use AgentPress\Users\Sessions;
use Symfony\Component\HttpFoundation\Request;

/** Contas da área de membros: cadastro, senha, situação, exportação e exclusão dos dados. */
final readonly class Members implements DailyTask
{
    public const STATUSES = ['pending', 'active', 'suspended'];
    /** Conta sem senha ainda: não é um hash válido, então nenhuma senha confere. */
    private const NO_PASSWORD = '!';
    /** Cadastro feito no site e nunca confirmado. */
    private const FORGET_PENDING = '-7 days';

    public function __construct(
        private Db $db,
        private AuditLog $audit,
        private Sessions $sessions,
        private OneTimeTokens $tokens,
        private Mailer $mailer,
        private Groups $groups,
        private Submissions $submissions,
        private MemberUrls $urls,
        private Crypto $crypto,
        private Bus $plugins,
        private PersonalData $pluginData,
    ) {
    }

    public function find(string $publicId): ?Member
    {
        return $this->one('public_id = ?', $publicId);
    }

    public function byEmail(string $email): ?Member
    {
        return $this->one('email = ?', mb_strtolower(trim($email)));
    }

    public function byId(int $id): ?Member
    {
        return $this->one('id = ?', $id);
    }

    private function one(string $where, string|int $v): ?Member
    {
        $r = $this->db->row('SELECT * FROM {members} WHERE ' . $where, [$v]);

        return $r === null ? null : Member::from($r);
    }

    /** Membro da sessão atual, se a conta segue ativa. */
    public function current(Request $r): ?Member
    {
        $s = $this->sessions->current('member', $r);
        $m = $s === null ? null : $this->byId($s->subjectId);

        return $m === null || $m->status !== 'active' ? null : $m;
    }

    /**
     * Quem está vendo o site, com os grupos que valem neste instante. É o que os modelos recebem: sem e-mail.
     *
     * @return array{id: string, name: string, groups: list<string>}|null
     */
    public function viewer(Request $r): ?array
    {
        $m = $this->current($r);

        return $m === null ? null : ['id' => $m->publicId, 'name' => $m->name, 'groups' => array_values(array_map(static fn (array $g): string => $g['slug'], array_filter($this->groups->of($m->id), static fn (array $g): bool => $g['active'])))];
    }

    // --- Cadastro e entrada ---

    /** Cadastro pelo site. A resposta é a mesma para e-mail novo ou conhecido; quem tem a conta recebe um aviso. */
    public function register(string $name, string $email, #[\SensitiveParameter] string $password): void
    {
        // O hash é calculado nos dois casos para o tempo não revelar quem já tem conta.
        $hash = Passwords::hash($password);
        $m = $this->byEmail($email);
        if ($m === null) {
            $m = $this->insert($name, $email, $hash, 'pending');
            $this->audit->write(Actor::anonymous(), 'member.registered', 'ok', [], 'member', $m->publicId);
        } elseif ($m->status !== 'pending') {
            $this->mailer->notify($m->email, 'mail.member_exists', [], null, $this->urls->absolute('login'));

            return;
        } else {
            $this->db->update('members', ['name' => Text::clean($name, 120), 'password_hash' => $hash, 'updated_at' => Clock::sql()], ['id' => $m->id]);
        }
        $this->sendVerification($m);
    }

    private function insert(string $name, string $email, string $hash, string $status): Member
    {
        $now = Clock::sql();
        $id = $this->db->insert('members', [
            'public_id' => Ids::ulid(), 'email' => mb_strtolower(trim($email)), 'name' => Text::clean($name, 120), 'password_hash' => $hash, 'status' => $status, 'created_at' => $now, 'updated_at' => $now,
        ]);
        $this->groups->addDefaults($id);

        return $this->byId($id) ?? throw new \LogicException('Membro não encontrado depois de criado.');
    }

    public function sendVerification(Member $m): void
    {
        $this->tokens->revoke('email_verify', 'member', $m->id);
        $raw = $this->tokens->issue('email_verify', 'member', $m->id, '+2 days');
        $this->mailer->notify($m->email, 'mail.member_verify', ['name' => $m->name], null, $this->urls->absolute('verify', $raw));
    }

    public function forToken(string $purpose, string $raw): ?Member
    {
        $t = $this->tokens->find($purpose, 'member', $raw);

        return $t === null || $t['subject_id'] === null ? null : $this->byId($t['subject_id']);
    }

    /**
     * Confirma o e-mail. Pede também a senha do cadastro: sem isso, alguém cadastraria o e-mail de outra pessoa
     * com uma senha própria e esperaria ela clicar no link.
     */
    public function verify(string $raw, #[\SensitiveParameter] string $password): ?Member
    {
        $m = $this->forToken('email_verify', $raw);
        if (!$this->checkPassword($m, $password)) {
            return null;
        }

        return $this->db->tx(function () use ($raw): ?Member {
            $t = $this->tokens->consume('email_verify', 'member', $raw);
            $m = $t === null || $t['subject_id'] === null ? null : $this->byId($t['subject_id']);
            if ($m === null) {
                return null;
            }
            $this->confirmed($m);
            $this->audit->write(Actor::anonymous(), 'member.verified', 'ok', [], 'member', $m->publicId);

            return $this->byId($m->id);
        });
    }

    /** Quem abriu o link provou que o e-mail é seu. Conta suspensa continua suspensa. */
    private function confirmed(Member $m): void
    {
        $this->db->update('members', ['email_verified_at' => $m->verifiedAt ?? Clock::sql(), 'status' => $m->status === 'pending' ? 'active' : $m->status, 'updated_at' => Clock::sql()], ['id' => $m->id]);
        if ($m->verifiedAt === null) {
            $this->plugins->emit(Events::MEMBER_CONFIRMED, ['member_id' => $m->publicId, 'name' => $m->name, 'email' => $m->email]);
        }
    }

    public function checkPassword(?Member $m, #[\SensitiveParameter] string $password): bool
    {
        $hash = $m === null ? '' : Data::toStr($this->db->value('SELECT password_hash FROM {members} WHERE id = ?', [$m->id]));
        if (strlen($hash) < 20) {
            Passwords::burn($password);

            return false;
        }

        return Passwords::verify($password, $hash);
    }

    public function touchLogin(Member $m): void
    {
        $this->db->update('members', ['last_login_at' => Clock::sql()], ['id' => $m->id]);
    }

    public function requestReset(string $email): void
    {
        $m = $this->byEmail($email);
        if ($m === null || $m->status === 'suspended') {
            return;
        }
        $this->tokens->revoke('password_reset', 'member', $m->id);
        $this->mailer->notify($m->email, 'mail.member_reset', ['name' => $m->name], null, $this->urls->absolute('reset', $this->tokens->issue('password_reset', 'member', $m->id, '+1 hour')));
        $this->audit->write(Actor::anonymous(), 'member.reset_requested', 'ok', [], 'member', $m->publicId);
    }

    public function reset(string $raw, #[\SensitiveParameter] string $password): ?Member
    {
        return $this->db->tx(function () use ($raw, $password): ?Member {
            $t = $this->tokens->consume('password_reset', 'member', $raw);
            $m = $t === null || $t['subject_id'] === null ? null : $this->byId($t['subject_id']);
            if ($m === null || $m->status === 'suspended') {
                return null;
            }
            $this->confirmed($m);
            $this->changePassword($m, $password, null, Data::bool($t['payload'], 'welcome'));

            return $this->byId($m->id);
        });
    }

    public function changePassword(Member $m, #[\SensitiveParameter] string $password, ?Session $keep = null, bool $quiet = false): void
    {
        $this->db->tx(function () use ($m, $password, $keep): void {
            $this->db->update('members', ['password_hash' => Passwords::hash($password), 'updated_at' => Clock::sql()], ['id' => $m->id]);
            $this->sessions->closeAll('member', $m->id, $keep);
            $this->tokens->revoke('password_reset', 'member', $m->id);
            $this->audit->write(Actor::anonymous(), 'member.password_changed', 'ok', [], 'member', $m->publicId);
        });
        if (!$quiet) {
            $this->mailer->notify($m->email, 'mail.member_password_changed', ['name' => $m->name], null, $this->urls->absolute('forgot'));
        }
    }

    // --- Gestão pela equipe e por agentes ---

    /**
     * Cria ou altera um membro.
     *
     * @param array<string, mixed> $in member_id ou email; name, email, status, profile, groups [{group, until}], remove_groups
     *
     * @return array{Member, bool} o membro e se foi criado agora
     */
    public function save(array $in): array
    {
        $email = Data::str($in, 'email') === '' ? null : (Text::email(Data::str($in, 'email')) ?? throw new ToolError('invalid_email'));
        $id = Data::str($in, 'member_id');
        $m = $id !== '' ? ($this->find($id) ?? throw new ToolError('member_not_found')) : ($email === null ? throw new ToolError('member_or_email') : $this->byEmail($email));
        $created = $m === null;
        $set = [];
        if ($m === null) {
            if (Text::clean(Data::str($in, 'name'), 120) === '') {
                throw new ToolError('member_needs_name');
            }
            $m = $this->insert(Data::str($in, 'name'), (string) $email, self::NO_PASSWORD, 'pending');
            $this->invite($m);
        } else {
            if (Text::clean(Data::str($in, 'name'), 120) !== '') {
                $set['name'] = Text::clean(Data::str($in, 'name'), 120);
            }
            if ($email !== null && $email !== $m->email) {
                if ($this->byEmail($email) !== null) {
                    throw new ToolError('member_email_taken');
                }
                // Endereço novo ainda não provado: a conta espera a confirmação, e as sessões abertas caem.
                $set += ['email' => $email, 'email_verified_at' => null] + ($m->status === 'active' ? ['status' => 'pending'] : []);
            }
        }
        $status = Data::str($in, 'status');
        if ($status === 'suspended') {
            $set['status'] = 'suspended';
        } elseif ($status === 'active' && $m->status === 'suspended') {
            $set['status'] = $m->verifiedAt === null ? 'pending' : 'active';
        }
        if (is_array($in['profile'] ?? null)) {
            $set['profile'] = Json::encode((object) $this->profile($m, Data::map($in, 'profile')));
        }
        if ($set !== []) {
            $this->db->update('members', $set + ['updated_at' => Clock::sql()], ['id' => $m->id]);
        }
        foreach (Data::maps($in, 'groups') as $g) {
            $this->groups->add($m->id, Data::str($g, 'group'), $this->groups->until(Data::str($g, 'until')));
        }
        foreach (Data::strings($in, 'remove_groups') as $g) {
            $this->groups->drop($m->id, $g);
        }
        $after = $this->byId($m->id) ?? $m;
        if ($after->status !== 'active') {
            $this->sessions->closeAll('member', $m->id);
        }
        if (isset($set['email'])) {
            $this->tokens->revoke('password_reset', 'member', $m->id);
            $this->hasPassword($m) ? $this->sendVerification($after) : $this->invite($after);
        }

        return [$after, $created];
    }

    /**
     * @param array<string, mixed> $in
     *
     * @return array<string, mixed>
     */
    private function profile(Member $m, array $in): array
    {
        $out = $m->profile;
        foreach ($in as $k => $v) {
            if (preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $k) !== 1 || (is_array($v) && $v !== [])) {
                throw new ToolError('invalid_profile', ['field' => $k]);
            }
            if ($v === null || $v === '' || $v === []) {
                unset($out[$k]);
            } else {
                $out[$k] = is_string($v) ? Text::clean($v, 500) : $v;
            }
        }

        return array_slice($out, 0, 30, true);
    }

    public function hasPassword(Member $m): bool
    {
        return $this->db->value('SELECT password_hash FROM {members} WHERE id = ?', [$m->id]) !== self::NO_PASSWORD;
    }

    /** Convite: a pessoa escolhe a própria senha pelo link. Ninguém mais a conhece. */
    public function invite(Member $m): void
    {
        $this->tokens->revoke('password_reset', 'member', $m->id);
        $raw = $this->tokens->issue('password_reset', 'member', $m->id, '+7 days', ['welcome' => true]);
        $this->mailer->notify($m->email, 'mail.member_welcome', ['name' => $m->name], null, $this->urls->absolute('reset', $raw));
    }

    /**
     * @param array<string, mixed> $q query, status, group
     *
     * @return array{rows: list<Member>, total: int}
     */
    public function search(array $q, int $limit, int $offset): array
    {
        $where = ['1 = 1'];
        $args = [];
        $text = trim(Data::str($q, 'query'));
        if ($text !== '') {
            $like = '%' . addcslashes($text, '%_\\') . '%';
            $where[] = '(m.email LIKE ? OR m.name LIKE ?)';
            array_push($args, $like, $like);
        }
        if (Data::str($q, 'status') !== '') {
            $where[] = 'm.status = ?';
            $args[] = Data::str($q, 'status');
        }
        if (Data::str($q, 'group') !== '') {
            $where[] = 'EXISTS (SELECT 1 FROM {member_group_members} gm JOIN {member_groups} g ON g.id = gm.group_id WHERE gm.member_id = m.id AND g.slug = ? AND (gm.expires_at IS NULL OR gm.expires_at > ?))';
            array_push($args, Data::str($q, 'group'), Clock::sql());
        }
        $w = implode(' AND ', $where);

        return [
            'rows' => array_map(Member::from(...), $this->db->rows("SELECT m.* FROM {members} m WHERE $w ORDER BY m.id DESC LIMIT $limit OFFSET $offset", $args)),
            'total' => $this->db->int("SELECT COUNT(*) FROM {members} m WHERE $w", $args),
        ];
    }

    // --- Direitos sobre os dados ---

    /**
     * Tudo que o site guarda sobre a pessoa, identificada pelo e-mail.
     *
     * @return array<string, mixed>
     */
    public function export(string $email): array
    {
        $m = $this->byEmail($email);
        $plugins = $this->pluginData->find($email);

        return [
            'email' => $email, 'exported_at' => Clock::iso(Clock::sql()),
            'member' => $m === null ? null : [
                'name' => $m->name, 'status' => $m->status, 'profile' => (object) $m->profile, 'created_at' => Clock::iso($m->createdAt), 'email_verified_at' => Clock::iso($m->verifiedAt), 'last_login_at' => Clock::iso($m->lastLoginAt),
                'groups' => array_map(static fn (array $g): array => ['name' => $g['name'], 'until' => Clock::iso($g['until'])], $this->groups->of($m->id)),
            ],
            'messages' => array_map(static fn (array $s): array => [
                'form' => $s['form_name'], 'sent_at' => Clock::iso($s['submitted_at']), 'fields' => array_map(static fn (array $f): array => ['label' => $f['label'] ?? '', 'value' => $f['value'] ?? ''], Data::maps($s, 'fields')), 'accepted_text' => $s['consent'],
            ], $this->submissions->withEmail($email)),
        ] + ($plugins === [] ? [] : ['plugins' => $plugins]);
    }

    /**
     * Apaga a pessoa e tudo que traz o e-mail dela. Resta na auditoria um registro sem o e-mail:
     * só um código que permite conferir, com o endereço em mãos, que aquela exclusão aconteceu.
     *
     * @return array{member: bool, messages: int, still_in_content: list<array{entry_id: string, title: string}>, plugins_told: list<string>, staff_account: bool}
     */
    public function erase(string $email, Actor $by): array
    {
        return $this->db->tx(function () use ($email, $by): array {
            $m = $this->byEmail($email);
            if ($m !== null) {
                $this->sessions->closeAll('member', $m->id);
                $this->db->exec("DELETE FROM {one_time_tokens} WHERE realm = 'member' AND subject_id = ?", [$m->id]);
                $this->db->exec('DELETE FROM {members} WHERE id = ?', [$m->id]);
            }
            $n = $this->submissions->eraseEmail($email);
            $like = Submissions::like($email);
            foreach ($this->db->rows("SELECT id, status, payload, result, error FROM {jobs} WHERE CONCAT_WS(' ', CAST(payload AS CHAR), CAST(result AS CHAR), error) COLLATE utf8mb4_general_ci LIKE ?", [$like]) as $j) {
                if (Submissions::mentions(Data::str($j, 'payload') . "\n" . Data::str($j, 'result') . "\n" . Data::str($j, 'error'), $email)) {
                    // A tarefa em andamento já leu o que precisava; as outras não precisam mais acontecer.
                    $j['status'] === 'running' ? $this->db->update('jobs', ['payload' => '{}'], ['id' => $j['id']]) : $this->db->exec('DELETE FROM {jobs} WHERE id = ?', [$j['id']]);
                }
            }
            $this->db->exec('DELETE FROM {idempotency_keys} WHERE LOWER(CAST(response AS CHAR)) LIKE ?', [$like]);
            // Depois de limpar a fila: este aviso leva o e-mail, e some dela assim que for entregue.
            $told = $this->pluginData->erase($email);
            $staff = $this->db->value('SELECT 1 FROM {users} WHERE email = ?', [$email]) !== null;
            $this->audit->write($by, 'member.erased', 'ok', ['proof' => $this->proof($email), 'member' => $m !== null, 'messages' => $n], 'member', $m?->publicId);

            return ['member' => $m !== null, 'messages' => $n, 'still_in_content' => $this->mentionedIn($email), 'plugins_told' => $told, 'staff_account' => $staff];
        });
    }

    /** Código do e-mail apagado, igual para o mesmo endereço neste site. Não permite descobrir o e-mail. */
    public function proof(string $email): string
    {
        return $this->crypto->sign('exclusao|' . $email, 'exclusao');
    }

    /**
     * Páginas escritas pela equipe que citam o e-mail. O sistema não edita texto publicado sozinho: avisa.
     *
     * @return list<array{entry_id: string, title: string}>
     */
    private function mentionedIn(string $email): array
    {
        $out = [];
        foreach ($this->db->rows('SELECT o.public_id, e.title, r.payload FROM {objects} o JOIN {entries} e ON e.object_id = o.id JOIN {revisions} r ON r.object_id = o.id WHERE LOWER(CAST(r.payload AS CHAR)) LIKE ?', [Submissions::like($email)]) as $r) {
            if (Submissions::mentions(Data::str($r, 'payload'), $email)) {
                $out[Data::str($r, 'public_id')] = ['entry_id' => Data::str($r, 'public_id'), 'title' => Data::str($r, 'title')];
            }
        }

        return array_values($out);
    }

    public function daily(): void
    {
        $this->db->exec("DELETE FROM {members} WHERE status = 'pending' AND email_verified_at IS NULL AND password_hash <> ? AND created_at < ?", [self::NO_PASSWORD, Clock::sql(self::FORGET_PENDING)]);
    }
}
