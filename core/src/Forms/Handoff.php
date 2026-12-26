<?php

declare(strict_types=1);

namespace AgentPress\Forms;

use AgentPress\Log\Redactor;
use AgentPress\Support\Data;
use AgentPress\Support\Query;
use AgentPress\Support\Text;

/**
 * O que um envio aceito deixa para a página seguinte, como o próximo passo que a API indicou ou o e-mail recém-escrito.
 * Só o que o formulário nomeia segue. Senha, chave e o resto da resposta nunca.
 */
final class Handoff
{
    /** session: fica no navegador da pessoa, só para as páginas deste site. query: vai no endereço da página seguinte. */
    public const VIA = ['session', 'query'];
    private const MAX = 10;
    private const HOLE = '/^\{(response:)?([A-Za-z_][A-Za-z0-9_-]*(?:\.[A-Za-z0-9_-]+){0,5})\}$/D';
    private const SECRET = '/auth|token|secret|api[-_]?key|access[-_]?key|cookie|credential|signature|passw|senha|jwt|session|otp/i';

    /**
     * @param array<string, mixed> $in {via, values}
     * @param list<array<string, mixed>> $fields campos já conferidos
     * @param string $to destino do envio
     * @param bool $remote há uma API para responder
     * @param list<string> $hosts domínios que o proprietário deixou receber dados dos formulários
     * @param list<array<string, mixed>> $problems
     *
     * @return array<string, mixed>
     */
    public static function read(array $in, array $fields, string $to, bool $remote, array $hosts, array &$problems): array
    {
        if ($in === []) {
            return [];
        }
        $bad = static function (string $field, string $problem) use (&$problems): void {
            $problems[] = ['field' => 'redirect_state' . ($field === '' ? '' : '.' . $field), 'problem' => $problem];
        };
        $via = Data::str($in, 'via', 'session');
        $values = Data::map($in, 'values');
        if (!in_array($via, self::VIA, true)) {
            $bad('via', 'use one of: ' . implode(', ', self::VIA));
        }
        if ($values === [] || count($values) > self::MAX) {
            $bad('values', 'give 1 to ' . self::MAX . ', for example {"next": "{response:nextStep}", "email": "{email}"}');
        }
        if ($to === '') {
            $bad('', 'needs redirect: there is no next page to receive the values');
        } elseif ($via === 'session' && $to[0] !== '/') {
            $bad('via', 'session only reaches pages of this site. For another site use query');
        } elseif ($to[0] !== '/' && !in_array(strtolower((string) parse_url($to, PHP_URL_HOST)), $hosts, true)) {
            // O mesmo cuidado de remote_action: um agente enganado não pode mandar o e-mail de quem se cadastra para qualquer lugar.
            $bad('', 'the owner has not allowed data of the forms to go to ' . strtolower((string) parse_url($to, PHP_URL_HOST)) . '. Ask them to add it in the panel: People, Messages, Form integrations');
        }
        $types = array_column($fields, 'type', 'name');
        $out = [];
        foreach ($values as $name => $v) {
            $wrong = Query::wrongNames([(string) $name]);
            if ($wrong !== '') {
                $bad("values.$name", $wrong);
            }
            if (!is_string($v) || preg_match(self::HOLE, $v, $m) !== 1) {
                $bad("values.$name", 'use one {field} of the form or one {response:path} of the answer, for example {response:user.nextStep}');
                continue;
            }
            if ($m[1] === '' && !isset($types[$m[2]])) {
                $bad("values.$name", "there is no field \"{$m[2]}\" in this form");
            } elseif ($m[1] === '' && $types[$m[2]] === 'password') {
                $bad("values.$name", 'a password never leaves the form');
            } elseif ($m[1] !== '' && !$remote) {
                $bad("values.$name", '{response:...} needs remote_action');
            } elseif (preg_match(self::SECRET, $m[2]) === 1 || preg_match(self::SECRET, (string) $name) === 1) {
                $bad("values.$name", 'looks like a key or a session. Only plain data can be handed to the next page');
            }
            $out[$name] = $v;
        }

        return ['via' => $via, 'values' => $out];
    }

    /**
     * @param array<string, mixed> $form
     * @param array<array-key, string|list<string>> $given respostas por campo, sem as senhas
     * @param array<string, mixed> $answer o que a API respondeu
     *
     * @return array<string, string>
     */
    public static function values(array $form, array $given, #[\SensitiveParameter] array $answer): array
    {
        $out = [];
        foreach (Data::map($form, 'redirect_state.values') as $name => $v) {
            if (preg_match(self::HOLE, Data::toStr($v), $m) !== 1) {
                continue;
            }
            $x = $m[1] === '' ? ($given[$m[2]] ?? '') : Data::get($answer, $m[2]);
            $x = is_bool($x) ? ($x ? 'true' : 'false') : (is_array($x) ? (array_is_list($x) ? implode(', ', array_map(Data::toStr(...), $x)) : '') : Data::toStr($x));
            $x = Text::clean(Redactor::secrets($x), 300);
            if ($x !== '') {
                $out[$name] = $x;
            }
        }

        return $out;
    }

    /** @param array<string, string> $values */
    public static function query(array $values): string
    {
        return implode('&', array_map(static fn (string $k, string $v): string => rawurlencode($k) . '=' . rawurlencode($v), array_map(strval(...), array_keys($values)), $values));
    }
}
