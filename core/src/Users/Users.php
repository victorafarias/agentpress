<?php

declare(strict_types=1);

namespace AgentPress\Users;

use AgentPress\Audit\Actor;
use AgentPress\Audit\AuditLog;
use AgentPress\Database\Db;
use AgentPress\Kernel\Config;
use AgentPress\Kernel\Paths;
use AgentPress\Mail\Mailer;
use AgentPress\Security\Crypto;
use AgentPress\Security\Passwords;
use AgentPress\Security\Totp;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;

/** Equipe do painel: contas, senha, 2FA, recuperação e convites. */
final readonly class Users
{
    public function __construct(
        private Db $db,
        private Crypto $crypto,
        private AuditLog $audit,
        private Sessions $sessions,
        private OneTimeTokens $tokens,
        private Mailer $mailer,
        private Config $config,
        private Paths $paths,
    ) {
    }

    public function find(int $id): ?User
    {
        $r = $this->db->row('SELECT * FROM {users} WHERE id = ?', [$id]);

        return $r === null ? null : User::from($r);
    }

    public function byEmail(string $email): ?User
    {
        $r = $this->db->row('SELECT * FROM {users} WHERE email = ?', [mb_strtolower(trim($email))]);

        return $r === null ? null : User::from($r);
    }

    public function byPublicId(string $id): ?User
    {
        $r = $this->db->row('SELECT * FROM {users} WHERE public_id = ?', [$id]);

        return $r === null ? null : User::from($r);
    }

    public function owner(): ?User
    {
        $r = $this->db->row("SELECT * FROM {users} WHERE role = 'owner' AND status = 'active' ORDER BY id LIMIT 1");

        return $r === null ? null : User::from($r);
    }

    /** @return list<User> */
    public function all(): array
    {
        return array_map(User::from(...), $this->db->rows("SELECT * FROM {users} ORDER BY FIELD(role, 'owner', 'admin', 'viewer'), id"));
    }

    public function create(string $email, string $name, #[\SensitiveParameter] string $password, string $role, string $locale): User
    {
        $now = Clock::sql();
        $id = $this->db->insert('users', [
            'public_id' => Ids::ulid(), 'email' => mb_strtolower(trim($email)), 'name' => mb_substr(trim($name), 0, 120), 'password_hash' => Passwords::hash($password),
            'role' => $role, 'locale' => $locale, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);

        return $this->find($id) ?? throw new \LogicException('Conta não encontrada depois de criada.');
    }

    public function checkPassword(?User $u, #[\SensitiveParameter] string $password): bool
    {
        if ($u === null || $u->status !== 'active') {
            Passwords::burn($password);

            return false;
        }

        return Passwords::verify($password, Data::toStr($this->db->value('SELECT password_hash FROM {users} WHERE id = ?', [$u->id])));
    }

    /** Troca a senha e encerra as outras sessões. */
    public function changePassword(User $u, #[\SensitiveParameter] string $password, ?Session $keep = null): void
    {
        $this->db->tx(function () use ($u, $password, $keep): void {
            $this->db->update('users', ['password_hash' => Passwords::hash($password), 'updated_at' => Clock::sql()], ['id' => $u->id]);
            $closed = $this->sessions->closeAll('panel', $u->id, $keep);
            $this->tokens->revoke('password_reset', 'panel', $u->id);
            $this->audit->write(Actor::user($u->id), 'auth.password_changed', 'ok', ['closed_sessions' => $closed], 'user', $u->publicId);
        });
        $this->mailer->notify($u->email, 'mail.password_changed', [], $u->locale, $this->config->url() . '/painel/esqueci');
    }

    public function setLocale(User $u, string $locale): void
    {
        $this->db->update('users', ['locale' => $locale, 'updated_at' => Clock::sql()], ['id' => $u->id]);
    }

    // --- 2FA ---

    /**
     * Liga o 2FA depois de conferir o primeiro código.
     *
     * @return list<string>|null códigos de recuperação, mostrados uma única vez; null se o código não confere
     */
    public function enable2fa(User $u, string $secret, string $code): ?array
    {
        $step = Totp::verify($secret, $code, Clock::now()->getTimestamp());
        if ($step === null) {
            return null;
        }

        return $this->db->tx(function () use ($u, $secret, $step): array {
            $this->db->update('users', ['totp_secret' => $this->seal($secret, $step), 'totp_enabled_at' => Clock::sql(), 'updated_at' => Clock::sql()], ['id' => $u->id]);
            $this->audit->write(Actor::user($u->id), 'auth.2fa_enabled', 'ok', [], 'user', $u->publicId);

            return $this->newRecoveryCodes($u);
        });
    }

    public function disable2fa(User $u, Actor $by): void
    {
        $this->db->tx(function () use ($u, $by): void {
            $this->db->update('users', ['totp_secret' => null, 'totp_enabled_at' => null, 'updated_at' => Clock::sql()], ['id' => $u->id]);
            $this->db->exec('DELETE FROM {user_recovery_codes} WHERE user_id = ?', [$u->id]);
            $this->audit->write($by, 'auth.2fa_disabled', 'ok', [], 'user', $u->publicId);
        });
    }

    /** Confere código do aplicativo ou de recuperação. Cada código vale uma vez. */
    public function check2fa(User $u, string $code): bool
    {
        return $this->db->tx(function () use ($u, $code): bool {
            $r = $this->db->row('SELECT totp_secret, totp_enabled_at FROM {users} WHERE id = ? FOR UPDATE', [$u->id]);
            if ($r === null || Data::strOrNull($r, 'totp_enabled_at') === null) {
                return false;
            }
            $s = Json::map($this->crypto->decrypt(Data::str($r, 'totp_secret'), 'totp'));
            $step = Totp::verify(Data::str($s, 's'), $code, Clock::now()->getTimestamp(), Data::int($s, 'l'));
            if ($step !== null) {
                $this->db->update('users', ['totp_secret' => $this->seal(Data::str($s, 's'), $step)], ['id' => $u->id]);

                return true;
            }
            $clean = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
            if (strlen($clean) !== 10) {
                return false;
            }
            $used = $this->db->exec('UPDATE {user_recovery_codes} SET used_at = ? WHERE user_id = ? AND code_hash = ? AND used_at IS NULL', [Clock::sql(), $u->id, $this->recoveryHash($u, $clean)]) === 1;
            if ($used) {
                $this->audit->write(Actor::user($u->id), 'auth.recovery_code_used', 'ok', ['left' => $this->recoveryCodesLeft($u)], 'user', $u->publicId);
            }

            return $used;
        });
    }

    /** @return list<string> */
    public function newRecoveryCodes(User $u): array
    {
        $this->db->exec('DELETE FROM {user_recovery_codes} WHERE user_id = ?', [$u->id]);
        $out = [];
        for ($i = 0; $i < 10; ++$i) {
            $c = substr(Totp::base32(random_bytes(7)), 0, 10);
            $this->db->insert('user_recovery_codes', ['user_id' => $u->id, 'code_hash' => $this->recoveryHash($u, $c)]);
            $out[] = substr($c, 0, 5) . '-' . substr($c, 5);
        }

        return $out;
    }

    public function recoveryCodesLeft(User $u): int
    {
        return $this->db->int('SELECT COUNT(*) FROM {user_recovery_codes} WHERE user_id = ? AND used_at IS NULL', [$u->id]);
    }

    private function recoveryHash(User $u, string $code): string
    {
        return $this->crypto->mac($u->id . '|' . $code, 'recuperacao');
    }

    private function seal(string $secret, int $step): string
    {
        return $this->crypto->encrypt(Json::encode(['s' => $secret, 'l' => $step]), 'totp');
    }

    // --- Recuperação de acesso ---

    public function requestReset(string $email): void
    {
        $u = $this->byEmail($email);
        if ($u === null || $u->status !== 'active') {
            return;
        }
        $this->tokens->revoke('password_reset', 'panel', $u->id);
        $raw = $this->tokens->issue('password_reset', 'panel', $u->id, '+1 hour');
        $this->mailer->notify($u->email, 'mail.password_reset', [], $u->locale, $this->config->url() . '/painel/redefinir/' . $raw);
        $this->audit->write(Actor::anonymous(), 'auth.reset_requested', 'ok', [], 'user', $u->publicId);
    }

    public function userForReset(string $raw): ?User
    {
        $t = $this->tokens->find('password_reset', 'panel', $raw);

        return $t === null || $t['subject_id'] === null ? null : $this->find($t['subject_id']);
    }

    public function reset(string $raw, #[\SensitiveParameter] string $password): ?User
    {
        $t = $this->tokens->consume('password_reset', 'panel', $raw);
        $u = $t === null || $t['subject_id'] === null ? null : $this->find($t['subject_id']);
        if ($u !== null) {
            $this->changePassword($u, $password);
        }

        return $u;
    }

    /**
     * Recuperação sem e-mail: quem tem acesso à hospedagem cria o arquivo RECUPERAR em agentpress-dados/
     * com o e-mail da conta. O sistema troca o conteúdo por um link de uso único, lido também por lá.
     */
    public function recoverByFile(): bool
    {
        foreach (['RECUPERAR', 'RECUPERAR.txt'] as $name) {
            $f = $this->paths->data . '/' . $name;
            if (!is_file($f)) {
                continue;
            }
            $content = trim((string) file_get_contents($f));
            if (str_contains($content, '/painel/redefinir/')) {
                return true;
            }
            $u = $content === '' ? $this->owner() : $this->byEmail($content);
            if ($u === null) {
                file_put_contents($f, "Nenhuma conta com esse e-mail. / No account with that e-mail.\n");

                return true;
            }
            $raw = $this->tokens->issue('password_reset', 'panel', $u->id, '+1 hour', ['file' => true]);
            file_put_contents($f, $this->config->url() . '/painel/redefinir/' . $raw . "\n");
            $this->audit->write(Actor::anonymous(), 'auth.reset_by_file', 'ok', [], 'user', $u->publicId);

            return true;
        }

        return false;
    }

    /** Link vindo do arquivo no servidor também desliga o 2FA: quem o leu já controla a hospedagem. */
    public function resetIsByFile(string $raw): bool
    {
        $t = $this->tokens->find('password_reset', 'panel', $raw);

        return $t !== null && Data::bool($t['payload'], 'file');
    }

    public function clearRecoverFile(): void
    {
        @unlink($this->paths->data . '/RECUPERAR');
        @unlink($this->paths->data . '/RECUPERAR.txt');
    }

    // --- Convites ---

    /** @return array{link: string, email: string} */
    public function invite(string $email, string $name, string $role, Actor $by): array
    {
        $raw = $this->tokens->issue('invite', 'panel', null, '+7 days', ['email' => $email, 'name' => $name, 'role' => $role]);
        $link = $this->config->url() . '/painel/convite/' . $raw;
        $this->mailer->notify($email, 'mail.invite', ['name' => $name], null, $link);
        $this->audit->write($by, 'user.invited', 'ok', ['role' => $role], 'user');

        return ['link' => $link, 'email' => $email];
    }

    /** @return list<array{id: string, email: string, name: string, role: string, expires_at: string}> convites que ainda valem */
    public function invites(): array
    {
        return array_map(static function (array $r): array {
            $p = Json::map($r['payload']);

            return ['id' => bin2hex(Data::str($r, 'token_hash')), 'email' => Data::str($p, 'email'), 'name' => Data::str($p, 'name'), 'role' => Data::str($p, 'role'), 'expires_at' => Data::str($r, 'expires_at')];
        }, $this->db->rows("SELECT token_hash, payload, expires_at FROM {one_time_tokens} WHERE purpose = 'invite' AND realm = 'panel' AND used_at IS NULL AND expires_at > ? ORDER BY expires_at DESC", [Clock::sql()]));
    }

    /** E-mail do convite, se o link ainda vale. */
    public function invited(string $raw): ?string
    {
        $t = $this->tokens->find('invite', 'panel', $raw);

        return $t === null ? null : Data::str($t['payload'], 'email');
    }

    public function cancelInvite(string $id, Actor $by): void
    {
        if (preg_match('/^[0-9a-f]{64}$/D', $id) === 1 && $this->db->exec("DELETE FROM {one_time_tokens} WHERE token_hash = ? AND purpose = 'invite'", [hex2bin($id)]) === 1) {
            $this->audit->write($by, 'user.invite_cancelled', 'ok', [], 'user');
        }
    }

    /** Muda entre visualizador e administrador. O papel de proprietário não passa por aqui. */
    public function setRole(User $u, string $role, Actor $by): void
    {
        if ($u->role === 'owner' || !in_array($role, ['viewer', 'admin'], true)) {
            throw new \InvalidArgumentException('Papel não permitido.');
        }
        $this->db->tx(function () use ($u, $role, $by): void {
            $this->db->update('users', ['role' => $role, 'updated_at' => Clock::sql()], ['id' => $u->id]);
            // As sessões abertas recomeçam já com o papel novo.
            $this->sessions->closeAll('panel', $u->id);
            $this->audit->write($by, 'user.role_changed', 'ok', ['from' => $u->role, 'to' => $role], 'user', $u->publicId);
        });
    }

    public function acceptInvite(string $raw, #[\SensitiveParameter] string $password, string $locale): ?User
    {
        return $this->db->tx(function () use ($raw, $password, $locale): ?User {
            $t = $this->tokens->consume('invite', 'panel', $raw);
            if ($t === null || $this->byEmail(Data::str($t['payload'], 'email')) !== null) {
                return null;
            }
            $u = $this->create(Data::str($t['payload'], 'email'), Data::str($t['payload'], 'name'), $password, Data::str($t['payload'], 'role', 'viewer'), $locale);
            $this->audit->write(Actor::user($u->id), 'user.joined', 'ok', ['role' => $u->role], 'user', $u->publicId);

            return $u;
        });
    }

    public function setStatus(User $u, string $status, Actor $by): void
    {
        $this->db->tx(function () use ($u, $status, $by): void {
            $this->db->update('users', ['status' => $status, 'updated_at' => Clock::sql()], ['id' => $u->id]);
            if ($status !== 'active') {
                $this->sessions->closeAll('panel', $u->id);
            }
            $this->audit->write($by, 'user.' . $status, 'ok', [], 'user', $u->publicId);
        });
    }

    public function touchLogin(User $u): void
    {
        $this->db->update('users', ['last_login_at' => Clock::sql()], ['id' => $u->id]);
    }
}
