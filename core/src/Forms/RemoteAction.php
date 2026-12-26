<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\Database\Db;
use AgentPress\Database\LockBusy;
use AgentPress\Log\Redactor;
use AgentPress\Net\FetchError;
use AgentPress\Net\SafeHttp;
use AgentPress\Security\RateLimiter;
use AgentPress\Security\Secrets;
use AgentPress\Settings\Settings;
use AgentPress\Support\Data;
use AgentPress\Support\Json;
use AgentPress\Support\Query;
use AgentPress\Support\Text;
use AgentPress\Support\VisitCookies;
use Psr\Log\LoggerInterface;

/**
 * Envio de um formulário a uma API de fora, feito pelo servidor enquanto o visitante espera a resposta.
 * O destino precisa estar na lista do proprietário: sem isso, um agente enganado mandaria senhas de visitantes para qualquer lugar.
 */
final readonly class RemoteAction
{
    public const TIMEOUT = 10;
    public const MAX_TIMEOUT = 15;
    /** json, ou form: nome=valor, como um formulário comum da web envia. Nele, uma caixa marcada vale 1 e uma desmarcada vale 0. */
    public const FORMATS = ['json', 'form'];
    private const MAX_BYTES = 1_000_000;
    /** Por quanto tempo um envio igual ao que já deu certo não é repetido. */
    private const REMEMBER = 60;
    private const HOLE = '/\{(?:(query|secret|cookie|response):)?([A-Za-z_][A-Za-z0-9_.-]{0,59})(\|digits)?\}/';
    private const MAX_STATUS = 10;
    /** Nomes cujo valor é uma chave: só aceitam {secret:NOME}. */
    private const SENSITIVE = '/auth|token|secret|api[-_]?key|access[-_]?key|cookie|credential|signature|passw|senha/i';
    /** O servidor define estes. */
    private const RESERVED = ['host', 'content-length', 'content-type', 'transfer-encoding', 'connection', 'expect', 'upgrade', 'te', 'trailer'];

    public function __construct(private SafeHttp $http, private Secrets $secrets, private Settings $settings, private RateLimiter $limits, private Db $db, private LoggerInterface $log)
    {
    }

    /** @return list<string> domínios que podem receber formulários, dados pelo proprietário */
    public function hosts(): array
    {
        return self::parseHosts($this->settings->str('forms.remote_hosts'));
    }

    /** @return list<string> */
    public static function parseHosts(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', mb_strtolower($text)) ?: [] as $h) {
            $h = (string) preg_replace('~^https://([^/]+)/?$~D', '$1', $h);
            if (preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/D', $h) === 1) {
                $out[] = $h;
            }
        }

        return array_values(array_unique($out));
    }

    /**
     * Confere a definição escrita pelo agente.
     *
     * @param array<string, mixed> $in
     * @param list<array<string, mixed>> $fields campos do formulário, já conferidos
     * @param list<array<string, mixed>> $problems
     * @param bool $forward o token do Turnstile segue para a API, que o confere no lugar deste site
     *
     * @return array<string, mixed>
     */
    public function read(array $in, array $fields, array &$problems, bool $forward = false): array
    {
        $bad = static function (string $field, string $problem) use (&$problems): void {
            $problems[] = ['field' => 'remote_action' . ($field === '' ? '' : '.' . $field), 'problem' => $problem];
        };
        $url = trim(Data::str($in, 'url'));
        $p = parse_url($url);
        if (!is_array($p) || strlen($url) > 1000 || filter_var($url, FILTER_VALIDATE_URL) === false || strtolower($p['scheme'] ?? '') !== 'https' || !isset($p['host']) || isset($p['user']) || isset($p['fragment']) || ($p['port'] ?? 443) !== 443) {
            $bad('url', 'use a full https:// address, on the standard port, without user or #');
        } else {
            foreach (Query::pairs($p['query'] ?? '') as [$name]) {
                if (preg_match(self::SENSITIVE, $name) === 1) {
                    $bad('url', "\"$name\" looks like a key, and the address is visible to anyone who reads the form. Send it in headers or body as {secret:NAME}");
                }
            }
        }
        if (!in_array(Data::str($in, 'method', 'POST'), ['POST', ''], true)) {
            $bad('method', 'only POST');
        }
        $format = Data::str($in, 'format', 'json');
        if (!in_array($format, self::FORMATS, true)) {
            $bad('format', 'use one of: ' . implode(', ', self::FORMATS));
        }
        $names = array_column($fields, 'type', 'name');
        $used = [];
        $headers = [];
        foreach (Data::map($in, 'headers') as $name => $value) {
            if (preg_match('/^[A-Za-z][A-Za-z0-9-]{0,60}$/D', $name) !== 1 || in_array(strtolower($name), self::RESERVED, true) || !is_string($value) || $value === '' || strlen($value) > 500 || preg_match('/[^\x20-\x7E]/', $value) === 1) {
                $bad("headers.$name", 'not accepted. Use a common header name and one line of text up to 500 characters. The type of the body comes from format');
                continue;
            }
            foreach ($this->holes($value) as [$kind, $hole]) {
                if ($kind === '' && in_array($hole, Visit::VALUES, true)) {
                    $used[$hole] = true;
                } elseif (!in_array($kind, ['secret', 'cookie', 'query'], true)) {
                    $bad("headers.$name", "only {secret:NAME}, {cookie:NAME}, {query:name}, {page_url} and {turnstile_token} can be used here, not \"$hole\". Answers go in the body");
                }
                $this->cookie($kind, $hole, "headers.$name", $bad);
            }
            $this->sensitive($name, $value, "headers.$name", ['secret', ''], $bad);
            $headers[$name] = $value;
        }
        if (count($headers) > 10) {
            $bad('headers', 'up to 10');
        }
        $body = Data::map($in, 'body');
        $leaves = $this->leaves($body);
        if (count($leaves) > 100 || strlen(Json::encode($body)) > 20_000) {
            $bad('body', 'too large: up to 100 values and 20,000 characters');
        }
        foreach ($leaves as $at => $value) {
            if (is_array($value) && $value !== []) {
                $bad("body.$at", 'too many levels: up to 8');
            }
            if (!is_string($value)) {
                continue;
            }
            foreach ($this->holes($value) as [$kind, $hole]) {
                if ($kind === '') {
                    $used[$hole] = true;
                    if (!isset($names[$hole]) && !in_array($hole, Visit::VALUES, true)) {
                        $bad("body.$at", "there is no field \"$hole\" in this form. Fields: " . implode(', ', array_keys($names)));
                    }
                } elseif ($kind === '?' || $kind === 'response') {
                    $bad("body.$at", "\"$hole\" is not understood. Use {field}, {field|digits}, {query:utm_source}, {cookie:_fbc}, {page_url}, {turnstile_token} or {secret:NAME}");
                }
                $this->cookie($kind, $hole, "body.$at", $bad);
            }
            $this->sensitive((string) $at, $value, "body.$at", ['secret', 'cookie', ''], $bad);
        }
        foreach ($body === [] ? [] : array_keys($names, 'password', true) as $password) {
            if (!isset($used[$password])) {
                $bad('body', "the field \"$password\" is a password and is not sent anywhere: use {{$password}} in the body or remove the field");
            }
        }
        $token = isset($used['turnstile_token']) && !isset($names['turnstile_token']);
        if ($forward && !$token) {
            $bad('body', 'captcha_mode "forward" leaves the check to the API: send it {turnstile_token}, for example {"turnstileToken": "{turnstile_token}"}');
        } elseif (!$forward && $token) {
            $bad('body', '{turnstile_token} needs captcha "turnstile" with captcha_mode "forward". In the other mode this site spends the token, and the API would refuse it');
        }
        $path = Data::str($in, 'error_path');
        if ($path !== '' && preg_match('/^[A-Za-z0-9_-]+(\.[A-Za-z0-9_-]+){0,5}$/D', $path) !== 1) {
            $bad('error_path', 'use a path such as error.message');
        }
        $timeout = Data::int($in, 'timeout');
        if ($timeout !== 0 && ($timeout < 3 || $timeout > self::MAX_TIMEOUT)) {
            $bad('timeout', 'use 3 to ' . self::MAX_TIMEOUT . ' seconds');
        }

        // O padrão não é gravado: um formulário de antes continua com o mesmo conteúdo.
        return array_filter(['url' => $url, 'format' => $format === 'json' ? '' : $format, 'headers' => $headers, 'body' => $body, 'error_path' => $path, 'on_status' => self::answers(Data::map($in, 'on_status'), $bad), 'timeout' => $timeout], static fn (mixed $v): bool => $v !== [] && $v !== '' && $v !== 0);
    }

    /**
     * O que dizer à pessoa quando a API responde com uma situação conhecida, como 409 para um e-mail que já tem conta.
     *
     * @param array<string, mixed> $in situação => {message, link_label, link_url}
     * @param \Closure(string, string): void $bad
     *
     * @return array<string, array<string, string>>
     */
    private static function answers(array $in, \Closure $bad): array
    {
        $out = [];
        if (count($in) > self::MAX_STATUS) {
            $bad('on_status', 'up to ' . self::MAX_STATUS);
        }
        foreach ($in as $status => $v) {
            $v = Data::toMap($v);
            $at = "on_status.$status";
            if (preg_match('/^[45]\d\d$/D', (string) $status) !== 1) {
                $bad($at, 'use an HTTP status from 400 to 599, for example "409"');
            }
            foreach (array_diff(array_keys($v), ['message', 'link_label', 'link_url']) as $k) {
                $bad("$at.$k", 'unknown. Use message, link_label and link_url');
            }
            $answer = ['message' => Text::clean(Data::str($v, 'message'), 300), 'link_label' => Text::clean(Data::str($v, 'link_label'), 80), 'link_url' => trim(Data::str($v, 'link_url'))];
            if ($answer['message'] === '') {
                $bad("$at.message", 'required, in the site language: what happened and what to do');
            }
            if (($answer['link_label'] === '') !== ($answer['link_url'] === '')) {
                $bad($at, 'a link needs link_label and link_url');
            } elseif ($answer['link_url'] !== '' && !Forms::destination($answer['link_url'])) {
                $bad("$at.link_url", 'use a path of this site, for example /login, or a full https:// address');
            }
            $out[(string) $status] = array_filter($answer, static fn (string $s): bool => $s !== '');
        }
        ksort($out);

        return $out;
    }

    /** @param \Closure(string, string): void $bad */
    private function cookie(string $kind, string $name, string $at, \Closure $bad): void
    {
        $wrong = $kind === 'cookie' ? VisitCookies::wrong($name) : '';
        if ($wrong !== '') {
            $bad($at, $wrong);
        }
    }

    /**
     * O que impede o envio agora e só o proprietário resolve.
     *
     * @param array<string, mixed> $action
     *
     * @return list<array{field: string, problem: string}>
     */
    public function blocked(array $action): array
    {
        $out = [];
        $host = self::host($action);
        if ($host !== '' && !in_array($host, $this->hosts(), true)) {
            $out[] = ['field' => 'remote_action.url', 'problem' => "the owner has not allowed forms to be sent to $host. Ask them to add it in the panel: People, Messages, Form integrations"];
        }
        $wanted = [];
        foreach ([...array_values(Data::map($action, 'headers')), ...array_values($this->leaves(Data::map($action, 'body')))] as $v) {
            foreach (is_string($v) ? $this->holes($v) : [] as [$kind, $name]) {
                if ($kind === 'secret') {
                    $wanted[$name] = true;
                }
            }
        }
        foreach (array_keys($wanted) as $name) {
            if (!$this->secrets->has((string) $name)) {
                $out[] = ['field' => 'remote_action', 'problem' => "there is no secret named $name. Ask the owner to create it in the panel: People, Messages, Form integrations. Never ask them to send you the value"];
            }
        }

        return $out;
    }

    /**
     * Envia uma vez só. Quem clica duas vezes, ou insiste enquanto a primeira resposta não chega, recebe o resultado da primeira.
     *
     * @param array<string, mixed> $form definição do formulário
     * @param list<array{name: string, label: string, value: string|list<string>}> $values sem as senhas
     * @param array<string, string> $passwords
     */
    public function once(string $handle, array $form, array $values, #[\SensitiveParameter] array $passwords, Visit $visit): RemoteResult
    {
        if ($values === []) {
            return $this->send($handle, $form, $values, $passwords, $visit);
        }
        // A senha fica fora da chave de propósito: nem um resumo dela é guardado.
        $key = hash('sha256', $handle . '|' . Json::canonical(array_column($values, 'value', 'name')));
        try {
            return $this->db->lock('formulario:' . $key, self::MAX_TIMEOUT + 5, function () use ($handle, $form, $values, $passwords, $visit, $key): RemoteResult {
                if ($this->limits->seen('formulario-enviado', $key, self::REMEMBER)) {
                    return new RemoteResult(true, repeated: true);
                }
                $r = $this->send($handle, $form, $values, $passwords, $visit);
                if ($r->ok) {
                    $this->limits->hit('formulario-enviado', $key, 1, self::REMEMBER);
                }

                return $r;
            });
        } catch (LockBusy) {
            return new RemoteResult(false);
        }
    }

    /**
     * @param array<string, mixed> $form
     * @param list<array{name: string, label: string, value: string|list<string>}> $values
     * @param array<string, string> $passwords
     */
    private function send(string $handle, array $form, array $values, #[\SensitiveParameter] array $passwords, Visit $visit): RemoteResult
    {
        $action = Data::map($form, 'remote_action');
        $body = Data::map($action, 'body');
        if ($body === []) {
            foreach (Data::maps($form, 'fields') as $f) {
                $body[Data::str($f, 'name')] = '{' . Data::str($f, 'name') . '}';
            }
        }
        $data = self::typed($form, $values, $passwords);
        $fail = function (string $why, int $status = 0) use ($handle): void {
            // Nem o que foi enviado nem o que voltou entra no log: os dois têm dados de quem preencheu.
            $this->log->warning('O formulário não chegou à API', ['formulario' => $handle, 'motivo' => $why, 'situacao' => $status]);
        };
        if ($this->blocked($action) !== []) {
            $fail('destino ou segredo não liberado pelo proprietário');

            return new RemoteResult(false);
        }
        $form = Data::str($action, 'format') === 'form';
        $headers = ['Content-Type' => $form ? 'application/x-www-form-urlencoded' : 'application/json', 'Accept' => 'application/json'];
        foreach (Data::map($action, 'headers') as $k => $v) {
            $filled = $this->fill(Data::toStr($v), [], $visit);
            if ($filled !== null) {
                // Um cookie ou um parâmetro vem de quem visita: só o que cabe em uma linha de cabeçalho segue.
                $headers[$k] = mb_strcut((string) preg_replace('/[^\x20-\x7E]/', '', Data::toStr($filled)), 0, 2000);
            }
        }
        $sent = $this->fill($body, $data, $visit);
        try {
            [$status, $text] = $this->http->request('POST', Data::str($action, 'url'), $headers, $form ? http_build_query(is_array($sent) ? $sent : []) : Json::encode($sent === null || $sent === [] ? new \stdClass() : $sent), self::MAX_BYTES, max(3, min(self::MAX_TIMEOUT, Data::int($action, 'timeout', self::TIMEOUT))));
        } catch (FetchError $e) {
            $fail($e->why, $e->status);

            return new RemoteResult(false);
        }
        $answer = Json::map(json_validate($text) ? $text : '');
        if ($status >= 200 && $status < 300) {
            return new RemoteResult(true, answer: $answer);
        }
        if ($status < 400 || $status >= 500) {
            $fail('resposta inesperada', $status);
        }

        return $this->refusal($answer, $action, $body, $data, $status, array_values($passwords));
    }

    /**
     * O que a API disse, no lugar certo: ao lado do campo quando ela aponta um, no alto quando não.
     *
     * @param array<string, mixed> $r
     * @param array<string, mixed> $action
     * @param array<string, mixed> $body
     * @param array<string, mixed> $data
     * @param list<string> $passwords
     */
    private function refusal(array $r, array $action, array $body, array $data, int $status, #[\SensitiveParameter] array $passwords): RemoteResult
    {
        $clean = static function (mixed $v) use ($passwords): string {
            $s = is_array($v) ? (array_is_list($v) ? Data::toStr($v[0] ?? '') : '') : Data::toStr($v);
            // Uma API descuidada pode repetir a senha ou a chave no texto do erro.
            $s = str_replace(array_filter($passwords, static fn (string $p): bool => strlen($p) >= 4), '•••', Redactor::secrets($s));

            return Text::clean(Text::excerpt($s, 300), 300);
        };
        $places = [];
        foreach ($this->leaves($body) as $at => $v) {
            $holes = is_string($v) ? array_values(array_filter($this->holes($v), static fn (array $h): bool => $h[0] === '')) : [];
            if (count($holes) === 1) {
                $last = strrchr('.' . $at, '.');
                $places += [mb_strtolower((string) $at) => $holes[0][1]] + [mb_strtolower(substr((string) $last, 1)) => $holes[0][1]];
            }
        }
        $places += array_combine(array_map(mb_strtolower(...), array_keys($data)), array_keys($data));
        $fields = [];
        $loose = '';
        foreach (self::issues($r) as [$at, $text]) {
            $text = $clean($text);
            $at = mb_strtolower($at);
            $field = $places[$at] ?? $places[substr((string) strrchr('.' . $at, '.'), 1)] ?? null;
            if ($text !== '' && $field !== null) {
                $fields += [$field => $text];
            } elseif ($loose === '') {
                $loose = $text;
            }
        }
        $message = '';
        foreach ([Data::str($action, 'error_path'), 'message', 'error.message', 'error', 'msg', 'detail', 'error_description', 'title'] as $path) {
            $message = $message !== '' || $path === '' ? $message : $clean(Data::get($r, $path));
        }

        // O texto escrito para esta situação vale mais do que o da API. O que ela apontou em um campo continua ao lado dele.
        $own = Data::map($action, "on_status.$status");

        return new RemoteResult(false, Data::str($own, 'message', $message !== '' ? $message : $loose), $fields, $status >= 400 && $status < 500, link: $own === [] ? [] : array_filter(['label' => Data::str($own, 'link_label'), 'url' => Data::str($own, 'link_url')]), known: $own !== []);
    }

    /**
     * Problemas por campo, nos formatos comuns: {"errors": {"email": ["…"]}} e {"errors": [{"field": "email", "message": "…"}]}.
     *
     * @param array<string, mixed> $r
     *
     * @return list<array{string, mixed}>
     */
    private static function issues(array $r): array
    {
        $out = [];
        foreach (['errors', 'error.errors', 'error.fields', 'error.details', 'fields', 'violations', 'details', 'detail'] as $path) {
            $list = Data::get($r, $path);
            foreach (is_array($list) ? array_slice($list, 0, 30, true) : [] as $k => $v) {
                if (is_string($k)) {
                    $out[] = [$k, is_array($v) && isset($v['message']) ? $v['message'] : $v];
                } elseif (is_array($v)) {
                    $m = Data::toMap($v);
                    $at = $m['field'] ?? $m['path'] ?? $m['param'] ?? $m['property'] ?? $m['propertyPath'] ?? $m['loc'] ?? $m['name'] ?? '';
                    $out[] = [is_array($at) ? implode('.', array_map(Data::toStr(...), $at)) : Data::toStr($at), $m['message'] ?? $m['msg'] ?? $m['defaultMessage'] ?? $m['error'] ?? ''];
                } else {
                    $out[] = ['', $v];
                }
            }
        }

        return $out;
    }

    /**
     * Os valores com o tipo que um JSON pede. Campo opcional em branco não vai.
     *
     * @param array<string, mixed> $form
     * @param list<array{name: string, label: string, value: string|list<string>}> $values
     * @param array<string, string> $passwords
     *
     * @return array<string, mixed>
     */
    private static function typed(array $form, array $values, #[\SensitiveParameter] array $passwords): array
    {
        $given = array_column($values, 'value', 'name');
        $out = [];
        foreach (Data::maps($form, 'fields') as $f) {
            $name = Data::str($f, 'name');
            $v = $passwords[$name] ?? $given[$name] ?? null;
            $out[$name] = match (Data::str($f, 'type')) {
                'checkbox' => $v !== null,
                'number' => is_numeric($v) ? $v + 0 : null,
                default => $v,
            };
        }

        return $out;
    }

    /**
     * Troca os espaços pelos valores. Null é "não tem": a chave some do que é enviado.
     *
     * @param array<string, mixed> $data
     */
    private function fill(mixed $v, #[\SensitiveParameter] array $data, Visit $visit): mixed
    {
        if (is_array($v)) {
            $out = array_filter(array_map(fn (mixed $x): mixed => $this->fill($x, $data, $visit), $v), static fn (mixed $x): bool => $x !== null);

            return $out === [] ? null : (array_is_list($v) ? array_values($out) : $out);
        }
        if (!is_string($v)) {
            return $v;
        }
        if (preg_match(self::HOLE, $v, $m) === 1 && $m[0] === $v) {
            return $this->hole($m, $data, $visit);
        }
        $empty = false;
        $out = preg_replace_callback(self::HOLE, function (array $m) use ($data, $visit, &$empty): string {
            $x = $this->hole($m, $data, $visit);
            $empty = $empty || $x === null;

            return is_array($x) ? implode(', ', array_map(Data::toStr(...), $x)) : (is_bool($x) ? ($x ? 'true' : 'false') : Data::toStr($x));
        }, $v);

        // "+55{celular}" sem o celular seria um número errado.
        return $empty ? null : $out;
    }

    /**
     * O valor de um espaço, ou null se não há.
     *
     * @param array<array-key, string> $m partes achadas por HOLE
     * @param array<string, mixed> $data
     */
    private function hole(array $m, #[\SensitiveParameter] array $data, Visit $visit): mixed
    {
        [, $kind, $name] = $m + ['', '', ''];
        $value = match ($kind) {
            'query' => $visit->parameter($name),
            'cookie' => $visit->cookie($name),
            'secret' => $this->secrets->get($name),
            // Um campo do formulário com o mesmo nome vale no lugar do valor do sistema, em branco ou não.
            default => array_key_exists($name, $data) ? $data[$name] : $visit->value($name),
        };

        return ($m[3] ?? '') === '' || $value === null ? $value : preg_replace('/\D+/', '', Data::toStr($value));
    }

    /**
     * Os espaços de um texto: tipo ('' = campo ou valor do sistema, query, cookie, secret, response, ou ? para o que não se entende) e nome.
     *
     * @return list<array{string, string}>
     */
    private function holes(string $s): array
    {
        preg_match_all(self::HOLE, $s, $all, PREG_SET_ORDER);
        $out = [];
        foreach ($all as $m) {
            $out[] = ($m[3] ?? '') !== '' && $m[1] !== '' ? ['?', $m[0]] : [$m[1], $m[2]];
        }
        $rest = (string) preg_replace(self::HOLE, '', $s);

        return preg_match('/[{}]/', $rest) === 1 ? [...$out, ['?', $s]] : $out;
    }

    /**
     * @param list<string> $enough tipos de espaço que mostram que o valor não está escrito ali
     * @param \Closure(string, string): void $bad
     */
    private function sensitive(string $name, string $value, string $at, array $enough, \Closure $bad): void
    {
        if (preg_match(self::SENSITIVE, $name) === 1 && array_intersect(array_column($this->holes($value), 0), $enough) === []) {
            $bad($at, 'looks like a key. Never write the value here: ask the owner to save it in the panel (People, Messages, Form integrations) and use {secret:NAME}');
        }
    }

    /**
     * @param array<string, mixed> $tree
     *
     * @return array<string, mixed> caminho com pontos => valor
     */
    private function leaves(array $tree, string $at = '', int $depth = 0): array
    {
        $out = [];
        foreach ($tree as $k => $v) {
            $path = $at === '' ? (string) $k : "$at.$k";
            $out += is_array($v) && $depth < 8 ? $this->leaves(Data::toMap($v), $path, $depth + 1) : [$path => $v];
        }

        return $out;
    }

    /** @param array<string, mixed> $action */
    public static function host(array $action): string
    {
        return strtolower((string) parse_url(Data::str($action, 'url'), PHP_URL_HOST));
    }
}
