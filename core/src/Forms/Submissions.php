<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Content\StoredObject;
use AgentPress\Database\Db;
use AgentPress\I18n\Translator;
use AgentPress\Kernel\Config;
use AgentPress\Mail\Mailer;
use AgentPress\Plugin\Events;
use AgentPress\Plugins\Bus;
use AgentPress\Security\RateLimiter;
use AgentPress\Settings\Settings;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Ids;
use AgentPress\Support\Json;
use AgentPress\Support\Text;
use AgentPress\System\DailyTask;

/** Mensagens recebidas: conferência, filtro de spam, guarda e aviso. */
final readonly class Submissions implements DailyTask
{
    public const LIMITS = ['text' => FieldRules::LIMITS['text'], 'long_text' => FieldRules::LIMITS['long_text']];
    public const STATUSES = ['new', 'read', 'archived', 'spam'];
    public const NOTICES_PER_HOUR = 60;
    private const SPAM_DAYS = 30;
    /** Envios por origem em 10 minutos e em um dia; por formulário em uma hora e em um dia. */
    private const COMMON_LIMITS = [10, 40, 400, 3000];
    /** Formulário que envia a uma API: em uma campanha, muita gente chega pela mesma rede de celular, com o mesmo IP. */
    private const REMOTE_LIMITS = [60, 600, 3000, 30_000];

    public function __construct(
        private Db $db,
        private Settings $settings,
        private Translator $t,
        private RateLimiter $limits,
        private Mailer $mailer,
        private Config $config,
        private Forms $forms,
        private ObjectStore $store,
        private Bus $plugins,
    ) {
    }

    /** @param array<string, int> $params */
    private function t(string $key, array $params = []): string
    {
        return $this->t->t($key, $params, $this->settings->str('site.locale'));
    }

    /**
     * Confere o que foi enviado contra a definição do formulário.
     *
     * @param array<string, mixed> $form
     * @param array<array-key, mixed> $in
     *
     * @return array{list<array{name: string, label: string, value: string|list<string>}>, array<string, string>, array<string, string>} valores limpos, erros por campo e, à parte, as senhas: elas não podem entrar em nada que seja guardado
     */
    public function check(array $form, array $in): array
    {
        $out = [];
        $errors = [];
        $passwords = [];
        foreach (Data::maps($form, 'fields') as $f) {
            $name = Data::str($f, 'name');
            $type = Data::str($f, 'type');
            $raw = $in[$name] ?? null;
            if ($type === 'password') {
                // Sem limpeza nenhuma: um espaço no fim também faz parte da senha.
                $v = is_string($raw) && mb_check_encoding($raw, 'UTF-8') ? $raw : '';
                $problem = $v === '' ? (Data::bool($f, 'required') ? $this->t('site.form_required') : '') : $this->rules($f + ['max_length' => FieldRules::LIMITS['password']], $v);
                if ($problem !== '') {
                    $errors[$name] = $problem;
                } elseif ($v !== '') {
                    $passwords[$name] = $v;
                }
                continue;
            }
            $max = self::LIMITS[$type] ?? self::LIMITS['text'];
            if ($type === 'choices') {
                $v = array_values(array_intersect(Data::strings($f, 'options'), is_array($raw) ? array_filter($raw, is_string(...)) : []));
            } else {
                $v = is_string($raw) ? Text::clean($raw, $max + 1) : '';
            }
            if ($v === '' || $v === []) {
                if (Data::bool($f, 'required')) {
                    $errors[$name] = $this->t($type === 'checkbox' ? 'site.form_check' : (in_array($type, ['select', 'choice', 'choices'], true) ? 'site.form_pick' : 'site.form_required'));
                }
                continue;
            }
            if (is_string($v)) {
                $masked = Data::str($f, 'mask') === '' ? $v : FieldRules::format(Data::str($f, 'mask'), $v);
                $problem = $masked === null ? $this->t($type === 'phone' ? 'site.form_phone' : 'site.form_pattern') : $this->problem($f, $type, $masked, $max);
                $problem = $problem === '' || Data::str($f, 'error_message') === '' ? $problem : Data::str($f, 'error_message');
                $v = $masked ?? $v;
                if ($problem !== '') {
                    $errors[$name] = $problem;
                    continue;
                }
                $v = $type === 'checkbox' ? $this->t('site.yes') : $v;
            }
            $out[] = ['name' => $name, 'label' => Data::str($f, 'label'), 'value' => $v];
        }
        if (Data::str($form, 'consent') !== '' && ($in['_aceite'] ?? null) !== '1') {
            $errors['_aceite'] = $this->t('site.form_check');
        }

        return [$out, $errors, $passwords];
    }

    /** @param array<string, mixed> $f */
    private function problem(array $f, string $type, string $v, int $max): string
    {
        $day = $type === 'date' ? \DateTimeImmutable::createFromFormat('!Y-m-d', $v) : false;
        $bad = match ($type) {
            'email' => Text::email($v) === null ? 'site.form_email' : '',
            'phone' => preg_match('/^[+()\d][\d\s().+-]{5,39}$/D', $v) !== 1 ? 'site.form_phone' : '',
            'number' => !is_numeric($v) || (isset($f['min']) && (float) $v < Data::float($f, 'min')) || (isset($f['max']) && (float) $v > Data::float($f, 'max')) ? 'site.form_number' : '',
            'date' => $day === false || $day->format('Y-m-d') !== $v ? 'site.form_date' : '',
            'select', 'choice' => !in_array($v, Data::strings($f, 'options'), true) ? 'site.form_pick' : '',
            default => mb_strlen($v) > $max ? 'site.form_long' : '',
        };

        return $bad === '' ? $this->rules($f, $v) : $this->t($bad);
    }

    /** @param array<string, mixed> $f */
    private function rules(array $f, #[\SensitiveParameter] string $v): string
    {
        $bad = FieldRules::problem($f, $v);

        return $bad === null ? '' : (Data::str($f, 'error_message') !== '' ? Data::str($f, 'error_message') : $this->t(...$bad));
    }

    /** Segundos a esperar antes de aceitar outra mensagem desta origem. */
    public function wait(string $form, string $ip, bool $remote = false): int
    {
        // Contas separadas: quem se cadastrou não gasta o limite do formulário de contato, nem o contrário.
        $kind = $remote ? 'cadastro' : 'formulario';
        [$few, $day, $hour, $total] = $remote ? self::REMOTE_LIMITS : self::COMMON_LIMITS;

        return max($this->limits->hit($kind, $form . '|' . $ip, $few, 600), $this->limits->hit($kind . '-dia', $ip, $day, 86400), $this->limits->hit($kind . '-total', $form, $hour, 3600), $this->limits->hit($kind . '-total-dia', $form, $total, 86400));
    }

    /**
     * Pontos de suspeita. Quem envia não fica sabendo: a mensagem vai para a caixa de spam e a resposta é a de sempre.
     *
     * @param list<array{name: string, label: string, value: string|list<string>}> $values
     * @param array<array-key, mixed> $in
     * @param bool $repeats mensagem igual conta como suspeita; em um cadastro, é só alguém tentando de novo depois de um erro
     */
    public function spam(array $values, array $in, bool $repeats = true): bool
    {
        if (($in['_site'] ?? '') !== '') {
            return true;
        }
        $time = $in['_tempo'] ?? null;
        // Sem script não há tempo medido: isso sozinho não condena ninguém.
        $score = !is_string($time) || !ctype_digit($time) ? 1 : ((int) $time < 2 ? 3 : 0);
        $text = implode("\n", array_map(static fn (array $v): string => is_array($v['value']) ? implode(' ', $v['value']) : $v['value'], $values));
        $links = preg_match_all('~(https?://|www\.)~i', $text);
        $score += $links >= 3 ? 2 : ($links > 0 ? 1 : 0);
        $score += preg_match('~\[url|\[link|<a\s|</a>|<script~i', $text) === 1 ? 2 : 0;
        // A mesma mensagem repetida no dia, de qualquer origem. Só o resumo dela é guardado, e com sal diário.
        $score += $repeats && $text !== '' && $this->limits->hit('formulario-igual', hash('sha256', mb_strtolower($text)), 2, 86400) > 0 ? 3 : 0;

        return $score >= 3;
    }

    /**
     * Guarda a mensagem e avisa a equipe.
     *
     * @param list<array{name: string, label: string, value: string|list<string>}> $values
     */
    public function store(StoredObject $form, Revision $shown, array $values, string $page, bool $spam): string
    {
        $p = $shown->payload;
        $id = Ids::ulid();
        // Guardado como o caminho de qualquer página, sem a barra do endereço público: é por ele que mensagens e plugins a reconhecem.
        $page = mb_substr($page === '' ? '' : (rtrim($page, '/') ?: '/'), 0, 300);
        $days = $spam ? self::SPAM_DAYS : (Data::int($p, 'keep_days') ?: $this->settings->int('forms.retention_days'));
        $this->db->tx(function () use ($form, $p, $values, $page, $spam, $id, $days): void {
            $this->db->insert('form_submissions', [
                'public_id' => $id, 'form_id' => $form->id, 'data' => Json::encode(['fields' => $values, 'page' => $page]), 'status' => $spam ? 'spam' : 'new',
                'consent_text' => Data::strOrNull($p, 'consent'), 'submitted_at' => Clock::sql(), 'purge_at' => Clock::sql("+$days days"),
            ]);
            if (!$spam) {
                $this->plugins->emit(Events::FORM_SUBMITTED, [
                    'form' => $form->handle, 'submission_id' => $id, 'page' => $page, 'fields' => (object) array_column($values, 'value', 'name'), 'labels' => (object) array_column($values, 'label', 'name'),
                ]);
            }
            // Uma enxurrada não pode consumir a cota de e-mail do site: passou do limite, a mensagem espera no painel.
            if ($spam || $this->limits->hit('formulario-aviso', (string) $form->id, self::NOTICES_PER_HOUR, 3600) > 0) {
                return;
            }
            $lines = [];
            $reply = null;
            $emails = array_column(array_filter(Data::maps($p, 'fields'), static fn (array $f): bool => $f['type'] === 'email'), 'name');
            foreach ($values as $v) {
                $lines[] = $v['label'] . ': ' . (is_array($v['value']) ? implode(', ', $v['value']) : $v['value']);
                $reply ??= in_array($v['name'], $emails, true) && is_string($v['value']) ? $v['value'] : null;
            }
            foreach ($this->forms->recipients($p) as $to) {
                $this->mailer->notify($to, 'mail.form_message', ['form' => Data::str($p, 'name'), 'message' => implode("\n", $lines)], null, $this->config->url() . '/painel/pessoas/mensagens/' . $id, $reply);
            }
        });

        return $id;
    }

    /**
     * @param array<string, mixed> $q form, status, since, query
     *
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function search(array $q, int $limit, int $offset): array
    {
        $where = ['1 = 1'];
        $args = [];
        if (Data::str($q, 'form') !== '') {
            $where[] = "o.kind = 'form' AND o.handle = ?";
            $args[] = Data::str($q, 'form');
        }
        $status = Data::str($q, 'status');
        if ($status !== 'all') {
            $where[] = $status === '' ? "s.status IN ('new','read')" : 's.status = ?';
            array_push($args, ...($status === '' ? [] : [$status]));
        }
        if (Data::str($q, 'since') !== '') {
            $where[] = 's.submitted_at >= ?';
            $args[] = Data::str($q, 'since');
        }
        if (Data::str($q, 'query') !== '') {
            $where[] = 'LOWER(CAST(s.data AS CHAR)) LIKE ?';
            $args[] = self::like(Data::str($q, 'query'));
        }
        $w = implode(' AND ', $where);

        return [
            'rows' => array_map($this->row(...), $this->db->rows("SELECT s.*, o.handle FROM {form_submissions} s JOIN {objects} o ON o.id = s.form_id WHERE $w ORDER BY s.id DESC LIMIT $limit OFFSET $offset", $args)),
            'total' => $this->db->int("SELECT COUNT(*) FROM {form_submissions} s JOIN {objects} o ON o.id = s.form_id WHERE $w", $args),
        ];
    }

    /** Texto dentro de JSON, sem diferenciar maiúsculas. */
    public static function like(string $s): string
    {
        return '%' . addcslashes(mb_strtolower(trim(Json::encode($s), '"')), '%_\\') . '%';
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        $r = $this->db->row('SELECT s.*, o.handle FROM {form_submissions} s JOIN {objects} o ON o.id = s.form_id WHERE s.public_id = ?', [$id]);

        return $r === null ? null : $this->row($r);
    }

    /**
     * @param array<string, mixed> $r
     *
     * @return array<string, mixed>
     */
    private function row(array $r): array
    {
        $d = Json::map($r['data']);
        $handle = Data::str($r, 'handle');

        return [
            'id' => Data::str($r, 'public_id'), 'form' => $handle, 'form_name' => Data::str($this->store->get('form', $handle) ?? [], 'name', $handle), 'status' => Data::str($r, 'status'), 'fields' => Data::maps($d, 'fields'), 'page' => Data::str($d, 'page'),
            'consent' => Data::strOrNull($r, 'consent_text'), 'submitted_at' => Data::str($r, 'submitted_at'), 'purge_at' => Data::strOrNull($r, 'purge_at'),
        ];
    }

    public function mark(string $id, string $status): bool
    {
        if (!in_array($status, self::STATUSES, true)) {
            return false;
        }
        $before = $this->db->row('SELECT s.status, s.submitted_at, s.purge_at FROM {form_submissions} s WHERE s.public_id = ?', [$id]);
        if ($before === null) {
            return false;
        }
        $set = ['status' => $status];
        if ($before['status'] === 'spam' && $status !== 'spam') {
            // Saiu do spam: volta ao prazo normal, contado do envio.
            $set['purge_at'] = Clock::parse(Data::str($before, 'submitted_at'))->modify('+' . $this->settings->int('forms.retention_days') . ' days')->format('Y-m-d H:i:s');
        }
        $this->db->update('form_submissions', $set, ['public_id' => $id]);

        return true;
    }

    public function delete(string $id): bool
    {
        return $this->db->exec('DELETE FROM {form_submissions} WHERE public_id = ?', [$id]) === 1;
    }

    /**
     * Mensagens que trazem este e-mail, para exportar ou apagar os dados de alguém.
     *
     * @return list<array<string, mixed>>
     */
    public function withEmail(string $email): array
    {
        $rows = $this->db->rows('SELECT s.*, o.handle FROM {form_submissions} s JOIN {objects} o ON o.id = s.form_id WHERE LOWER(CAST(s.data AS CHAR)) LIKE ? ORDER BY s.id DESC', [self::like($email)]);

        // O banco acha o trecho; aqui se confere o endereço inteiro: ana@… não pode levar junto mariana@….
        return array_map($this->row(...), array_values(array_filter($rows, static fn (array $r): bool => self::mentions(Data::str($r, 'data'), $email))));
    }

    public static function mentions(string $text, string $email): bool
    {
        return preg_match('/(?<![a-z0-9._%+-])' . preg_quote($email, '/') . '(?![a-z0-9-]|\\.[a-z0-9])/iu', $text) === 1;
    }

    public function eraseEmail(string $email): int
    {
        $n = 0;
        foreach ($this->withEmail($email) as $m) {
            $n += (int) $this->delete(Data::str($m, 'id'));
        }

        return $n;
    }

    public function unread(): int
    {
        return $this->db->int("SELECT COUNT(*) FROM {form_submissions} WHERE status = 'new'");
    }

    public function daily(): void
    {
        $this->db->exec('DELETE FROM {form_submissions} WHERE purge_at < ?', [Clock::sql()]);
    }
}
