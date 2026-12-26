<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\Content\Changeset;
use AgentPress\Content\Changesets;
use AgentPress\Content\ObjectStore;
use AgentPress\Content\Revision;
use AgentPress\Content\StoredObject;
use AgentPress\Database\Db;
use AgentPress\Mcp\ToolError;
use AgentPress\Settings\Settings;
use AgentPress\Site\HtmlCleaner;
use AgentPress\Support\Clock;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Query;
use AgentPress\Support\Text;

/** Definição dos formulários. Como todo objeto com versão, muda dentro de um pacote. */
final readonly class Forms
{
    public const TYPES = ['text', 'long_text', 'email', 'phone', 'number', 'date', 'select', 'choice', 'choices', 'checkbox', 'password'];
    private const WITH_OPTIONS = ['select', 'choice', 'choices'];
    private const KEYS = ['name', 'fields', 'submit', 'success', 'redirect', 'redirect_preserve_query', 'redirect_params', 'redirect_state', 'captcha', 'captcha_mode', 'remote_action', 'store_submissions', 'notify', 'consent', 'keep_days'];
    private const MAX_FIELDS = 30;
    /** Quanto tempo uma página aberta antes de uma mudança ainda pode enviar a versão antiga. */
    private const GRACE = '-1 day';

    public function __construct(private ObjectStore $store, private Changesets $changesets, private Settings $settings, private Db $db, private RemoteAction $remote, private Captcha $captcha)
    {
    }

    /**
     * @param array<string, mixed> $in as chaves de KEYS
     *
     * @return array{StoredObject, Revision}
     */
    public function save(Changeset $c, string $handle, array $in): array
    {
        if (preg_match('/^[a-z][a-z0-9_-]{1,39}$/D', $handle) !== 1) {
            throw new ToolError('invalid_handle', ['handle' => $handle]);
        }

        return $this->store->with($c->id, function () use ($c, $handle, $in): array {
            $old = $this->store->get('form', $handle);
            $problems = [];
            $p = array_intersect_key($in, array_flip(self::KEYS)) + ($old ?? []);
            $fields = $this->fields(Data::maps($p, 'fields'), $problems);
            if ($fields === [] && $problems === []) {
                $problems[] = ['field' => 'fields', 'problem' => 'a form needs at least one field'];
            }
            $to = trim(Data::str($p, 'redirect'));
            if ($to !== '' && !self::destination($to)) {
                $problems[] = ['field' => 'redirect', 'problem' => 'use a path of this site, for example /thank-you, or a full https:// address'];
            }
            $params = array_values(array_unique(Data::strings($p, 'redirect_params')));
            $wrong = Query::wrongNames($params);
            if ($wrong !== '') {
                $problems[] = ['field' => 'redirect_params', 'problem' => $wrong];
            }
            $captcha = Data::str($p, 'captcha');
            if (!in_array($captcha, ['', 'none', Captcha::TURNSTILE], true)) {
                $problems[] = ['field' => 'captcha', 'problem' => 'use none or ' . Captcha::TURNSTILE];
            }
            $mode = Data::str($p, 'captcha_mode', 'check');
            $forward = $captcha === Captcha::TURNSTILE && $mode === 'forward';
            if (!in_array($mode, Captcha::MODES, true)) {
                $problems[] = ['field' => 'captcha_mode', 'problem' => 'use one of: ' . implode(', ', Captcha::MODES)];
            } elseif ($forward && Data::map($p, 'remote_action') === []) {
                $problems[] = ['field' => 'captcha_mode', 'problem' => 'forward needs remote_action: without an API nobody would check the answer'];
            } elseif ($captcha === Captcha::TURNSTILE && !$this->captcha->ready($forward) && (Data::str($old ?? [], 'captcha') !== $captcha || Data::str($old ?? [], 'captcha_mode', 'check') !== $mode)) {
                $problems[] = ['field' => 'captcha', 'problem' => $forward ? Captcha::MISSING_SITE_KEY : Captcha::MISSING];
            }
            $notify = array_values(array_unique(array_map(mb_strtolower(...), Data::strings($p, 'notify'))));
            foreach (array_diff($notify, $this->allowedRecipients(), Data::strings($old ?? [], 'notify')) as $bad) {
                // Sem esta regra, um agente sem acesso às mensagens poderia desviá-las para fora.
                // Quem já estava no formulário e perdeu a permissão não trava outras mudanças: o envio confere de novo.
                $problems[] = ['field' => 'notify', 'problem' => "\"$bad\" is not a team member nor an address the owner allowed in the panel (People, Messages)"];
            }
            $action = $this->action($p, $fields, Data::map($old ?? [], 'remote_action'), $problems, $forward);
            $state = Handoff::read(Data::map($p, 'redirect_state'), $fields, $to !== '' && self::destination($to) ? $to : '', $action !== [], $this->remote->hosts(), $problems);
            $stores = Data::bool($p, 'store_submissions', true);
            if (!$stores && $action === []) {
                $problems[] = ['field' => 'store_submissions', 'problem' => 'false needs remote_action: otherwise what people send would be lost'];
            }
            $keep = Data::int($p, 'keep_days');
            if ($keep < 0 || $keep > 1825) {
                $problems[] = ['field' => 'keep_days', 'problem' => 'use 1 to 1825, or 0 for the site default'];
            }
            if ($problems !== []) {
                throw new ToolError('invalid_form', ['form' => $handle, 'n' => count($problems)], ['problems' => array_slice($problems, 0, 12)]);
            }
            $o = $this->store->ensure('form', $handle);

            return [$o, $this->changesets->stage($c, $o, array_filter([
                'name' => Text::clean(Data::str($p, 'name', $handle), 120), 'fields' => $fields, 'submit' => Text::clean(Data::str($p, 'submit'), 60), 'success' => Text::clean(Data::str($p, 'success'), 600),
                'redirect' => $to, 'notify' => $notify, 'consent' => Text::clean(Data::str($p, 'consent'), 1500), 'keep_days' => $keep,
                // Só o que foge do padrão é gravado: um formulário comum continua com o mesmo conteúdo de sempre.
                'redirect_preserve_query' => $to !== '' && Data::bool($p, 'redirect_preserve_query') ? true : null, 'redirect_params' => $to === '' ? [] : $params, 'redirect_state' => $state,
                'captcha' => $captcha === 'none' ? '' : $captcha, 'captcha_mode' => $forward ? $mode : '', 'remote_action' => $action, 'store_submissions' => $stores ? null : false,
            ], static fn (mixed $v): bool => $v !== '' && $v !== [] && $v !== 0 && $v !== null))];
        });
    }

    /**
     * @param array<string, mixed> $p
     * @param list<array<string, mixed>> $fields
     * @param array<string, mixed> $old
     * @param list<array<string, mixed>> $problems
     *
     * @return array<string, mixed>
     */
    private function action(array $p, array $fields, array $old, array &$problems, bool $forward): array
    {
        $in = Data::map($p, 'remote_action');
        if ($in === []) {
            foreach (array_keys(array_column($fields, 'type', 'name'), 'password', true) as $name) {
                $problems[] = ['field' => "fields.$name", 'problem' => 'a password field needs remote_action: this site never keeps what is typed in it'];
            }

            return [];
        }
        $action = $this->remote->read($in, $fields, $problems, $forward);
        if (Json::canonical($action) !== Json::canonical($old)) {
            // Um destino que o proprietário tirou da lista depois não trava outras mudanças do formulário: o envio confere de novo.
            array_push($problems, ...$this->remote->blocked($action));
        }

        return $action;
    }

    /** Uma página daqui ou um endereço https inteiro. Quem escolhe é sempre quem edita o site, nunca o endereço da visita. */
    public static function destination(string $to): bool
    {
        if (str_starts_with($to, '/')) {
            return HtmlCleaner::safeLink($to);
        }
        $p = parse_url($to);

        return is_array($p) && strlen($to) <= 1000 && strtolower($p['scheme'] ?? '') === 'https' && isset($p['host']) && !isset($p['user']) && filter_var($to, FILTER_VALIDATE_URL) !== false;
    }

    /** Tira o formulário do site. As mensagens já recebidas continuam até o fim do prazo. */
    public function remove(Changeset $c, string $handle): StoredObject
    {
        return $this->store->with($c->id, function () use ($c, $handle): StoredObject {
            $o = $this->store->byHandle('form', $handle);
            $r = $o === null ? null : $this->store->visible($o);
            if ($o === null || $r === null || $r->operation !== 'upsert') {
                throw $this->notFound($handle);
            }
            if ($this->store->current($o) === null) {
                $this->changesets->unstage($c, $o);
            } else {
                $this->changesets->stage($c, $o, $r->payload, 'trash');
            }

            return $o;
        });
    }

    public function notFound(string $handle): ToolError
    {
        return new ToolError('form_not_found', ['form' => $handle], ['available' => array_keys($this->store->all('form'))]);
    }

    /**
     * @param list<array<string, mixed>> $in
     * @param list<array<string, mixed>> $problems
     *
     * @return list<array<string, mixed>>
     */
    private function fields(array $in, array &$problems): array
    {
        $out = [];
        $seen = [];
        if (count($in) > self::MAX_FIELDS) {
            $problems[] = ['field' => 'fields', 'problem' => 'up to ' . self::MAX_FIELDS . ' fields'];
        }
        foreach ($in as $i => $f) {
            $name = Data::str($f, 'name');
            $type = Data::str($f, 'type', 'text');
            $at = 'fields.' . ($name !== '' ? $name : $i);
            if (preg_match('/^[a-z][a-z0-9_]{0,39}$/D', $name) !== 1) {
                $problems[] = ['field' => $at, 'problem' => 'name: use lowercase letters, numbers and _, starting with a letter'];
            }
            if (isset($seen[$name])) {
                $problems[] = ['field' => $at, 'problem' => 'this name appears twice'];
            }
            $seen[$name] = true;
            if (!in_array($type, self::TYPES, true)) {
                $problems[] = ['field' => $at, 'problem' => 'type: use one of ' . implode(', ', self::TYPES)];
            }
            $options = array_values(array_unique(array_filter(array_map(static fn (string $o): string => Text::clean($o, 120), Data::strings($f, 'options')), static fn (string $o): bool => $o !== '')));
            if (in_array($type, self::WITH_OPTIONS, true) && (count($options) < 2 || count($options) > 60)) {
                $problems[] = ['field' => $at, 'problem' => 'options: give 2 to 60'];
            }
            $label = Text::clean(Data::str($f, 'label'), 160);
            if ($label === '') {
                $problems[] = ['field' => $at, 'problem' => 'label: required, in the site language'];
            }
            $out[] = array_filter(FieldRules::read($f, $type, $at, $problems) + [
                'name' => $name, 'type' => $type, 'label' => $label, 'required' => Data::bool($f, 'required'), 'options' => in_array($type, self::WITH_OPTIONS, true) ? $options : [], 'help' => Text::clean(Data::str($f, 'help'), 300),
                'min' => $type === 'number' && is_numeric($f['min'] ?? null) ? $f['min'] + 0 : null, 'max' => $type === 'number' && is_numeric($f['max'] ?? null) ? $f['max'] + 0 : null,
            ], static fn (mixed $v): bool => $v !== '' && $v !== [] && $v !== null && $v !== false);
        }

        return $out;
    }

    /**
     * O formulário no ar e a versão dele.
     *
     * @return array{object: StoredObject, revision: Revision}|null
     */
    public function live(string $handle): ?array
    {
        $o = $this->store->byHandle('form', $handle);
        $r = $o === null ? null : $this->store->visible($o);

        return $o === null || $r === null || $r->operation !== 'upsert' ? null : ['object' => $o, 'revision' => $r];
    }

    /**
     * A versão que a pessoa tinha na tela. Vale a atual e, por um dia, a que ela substituiu:
     * o texto de aceite registrado precisa ser o que foi lido.
     */
    public function shown(StoredObject $o, Revision $current, string $seen): ?Revision
    {
        if ($seen === $current->publicId) {
            return $current;
        }
        $r = $this->db->row("SELECT r.* FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id WHERE r.public_id = ? AND r.object_id = ? AND r.operation = 'upsert' AND c.published_at IS NOT NULL", [$seen, $o->id]);
        if ($r === null) {
            return null;
        }
        $next = $this->db->value('SELECT MIN(c.published_at) FROM {revisions} r JOIN {changesets} c ON c.id = r.changeset_id WHERE r.object_id = ? AND r.id > ? AND c.published_at IS NOT NULL', [$o->id, Data::int($r, 'id')]);

        return is_string($next) && $next > Clock::sql(self::GRACE) ? Revision::from($r) : null;
    }

    /** @return list<string> endereços que podem receber mensagens: a equipe e os que o proprietário liberou */
    public function allowedRecipients(): array
    {
        return array_values(array_unique([...array_map(static fn (mixed $v): string => mb_strtolower(Data::toStr($v)), $this->db->column("SELECT email FROM {users} WHERE status = 'active'")), ...$this->extraRecipients()]));
    }

    /** @return list<string> */
    public function extraRecipients(): array
    {
        return array_values(array_filter(array_map(static fn (string $e): string => Text::email($e) ?? '', preg_split('/[\s,;]+/', $this->settings->str('forms.notify_to')) ?: []), static fn (string $e): bool => $e !== ''));
    }

    /**
     * Quem recebe o aviso deste formulário. A lista é conferida de novo no envio: quem saiu da equipe deixa de receber.
     *
     * @param array<string, mixed> $form
     *
     * @return list<string>
     */
    public function recipients(array $form): array
    {
        $chosen = array_values(array_intersect(Data::strings($form, 'notify'), $this->allowedRecipients()));
        if ($chosen === []) {
            $chosen = $this->extraRecipients();
        }
        if ($chosen === []) {
            $chosen = array_map(Data::toStr(...), $this->db->column("SELECT email FROM {users} WHERE role = 'owner' AND status = 'active' ORDER BY id LIMIT 1"));
        }

        return array_values($chosen);
    }
}
