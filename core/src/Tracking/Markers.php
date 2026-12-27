<?php

declare(strict_types=1);

namespace AgentPress\Tracking;

use AgentPress\Support\Query;

/**
 * Os marcadores que um parâmetro de evento pode trazer, como {depth} ou {query:utm_source}. Quem os troca é a página, na hora do evento
 * (themes/base/assets/rastreio/marcadores.ts). A lista é fechada: nada nela alcança um campo de formulário nem uma mensagem de erro, e um
 * nome como {query:email} é recusado, porque um formulário pode ter posto ali o que a pessoa digitou.
 */
final class Markers
{
    private const KNOWN = '/^\{(?:(path|depth|form)|(attr):data-[a-z0-9][a-z0-9-]{0,59}|(query):([A-Za-z_][A-Za-z0-9_.-]{0,59}))\}$/D';

    /** O que alguém escreveu querendo um marcador. Um texto em JSON, com aspas, não é um. */
    private const MEANT = '/\{\s*[A-Za-z][^{}"]*\}/';

    /** Os de campanha que valem sem precisar de links.campaign_params. */
    private const CAMPAIGN = '/^(utm_[a-z_]+|gclid|fbclid|ttclid)$/D';

    /** Em que gatilhos cada um tem valor. Os outros valem em todos. */
    private const ONLY = ['depth' => ['scroll'], 'form' => ['form_start', 'form_submit', 'form_error'], 'attr' => ['click']];

    /**
     * @param list<string> $names os de links.campaign_params
     *
     * @return string o primeiro problema, ou vazio
     */
    public static function problem(mixed $value, string $on, array $names): string
    {
        foreach (is_array($value) ? $value : [] as $v) {
            $why = self::problem($v, $on, $names);
            if ($why !== '') {
                return $why;
            }
        }
        preg_match_all(self::MEANT, is_string($value) ? $value : '', $found);
        foreach ($found[0] as $marker) {
            if (preg_match(self::KNOWN, $marker, $m) !== 1) {
                return "$marker is not a marker. Use {path}, {depth}, {form}, {attr:data-name} (only data-* attributes of the clicked element) or {query:name}";
            }
            if (Query::personal(array_slice($m, 4)) !== '') {
                return "$marker reads personal data or a secret, which never goes to a service, not even when the name is in links.campaign_params";
            }
            if (($m[4] ?? '') !== '' && !self::allowed($m[4], $names)) {
                return "$marker: only campaign parameters can leave the page: utm_*, gclid, fbclid, ttclid and the names in links.campaign_params";
            }
            $kind = implode('', array_slice($m, 1, 3));
            $only = self::ONLY[$kind] ?? [];
            if ($only !== [] && !in_array($on, $only, true)) {
                return "$marker only has a value when on is " . implode(' or ', $only);
            }
        }

        return '';
    }

    /**
     * Os parâmetros sem os que leem do endereço um nome que saiu de links.campaign_params depois de o evento ser gravado.
     *
     * @param array<array-key, mixed> $params
     * @param list<string> $names
     *
     * @return array<array-key, mixed>
     */
    public static function current(array $params, array $names): array
    {
        $out = [];
        foreach ($params as $k => $v) {
            if (is_array($v)) {
                $out[$k] = self::current($v, $names);
                continue;
            }
            preg_match_all('/\{query:([^{}]+)\}/', is_string($v) ? $v : '', $m);
            if (array_filter($m[1], static fn (string $n): bool => !self::allowed($n, $names)) === []) {
                $out[$k] = $v;
            }
        }

        return array_is_list($params) ? array_values($out) : $out;
    }

    /** @param list<string> $names */
    private static function allowed(string $name, array $names): bool
    {
        return preg_match(self::CAMPAIGN, $name) === 1 || (in_array($name, $names, true) && Query::personal([$name]) === '');
    }
}
