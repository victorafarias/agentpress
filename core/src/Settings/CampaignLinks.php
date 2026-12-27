<?php

declare(strict_types=1);

namespace AgentPress\Settings;

use AgentPress\Forms\RemoteAction;
use AgentPress\Support\Query;
use AgentPress\Support\VisitCookies;

/**
 * A campanha da visita nos links e nos cookies: para quais sites ela segue, com que nomes e em que domínio fica guardada.
 * O painel e os agentes passam pela mesma conferência e gravam no mesmo formato.
 */
final class CampaignLinks
{
    /** Quem hospeda vários sites sob o mesmo domínio: um cookie ali seria lido por todos. O navegador também recusa, com uma lista maior. */
    private const SHARED = ['hostingersite.com', 'github.io', 'gitlab.io', 'pages.dev', 'workers.dev', 'netlify.app', 'vercel.app', 'web.app', 'firebaseapp.com', 'myshopify.com', 'wordpress.com', 'herokuapp.com', 'azurewebsites.net', 'cloudfront.net', 'blogspot.com', 'ngrok.io', 'ngrok-free.app', 'wixsite.com', 'webflow.io', 'onrender.com', 'fly.dev'];
    private const SECOND = 'ac|co|com|edu|gob|gov|gouv|mil|ne|net|nom|or|org|sch|web';
    private const SECOND_BR = 'adm|adv|agr|am|app|arq|art|ato|b|bio|blog|bmd|cim|cng|cnt|coop|coz|des|det|dev|ecn|eco|emp|enf|eng|esp|etc|eti|far|flog|fm|fnd|fot|fst|g12|geo|ggf|imb|ind|inf|jor|jus|leg|lel|log|mat|med|mus|not|ntr|odo|ong|ppg|pro|psc|psi|qsl|radio|rec|rep|seg|slg|social|srv|taxi|tc|tec|teo|tmp|trd|tur|tv|vet|vlog|wiki|zlg';

    /** @return array{string, string} no formato em que fica gravado, e o problema, se houver */
    public static function hosts(string $text): array
    {
        $hosts = RemoteAction::parseHosts($text);

        return count($hosts) === count(SettingsEditor::names(mb_strtolower($text))) && count($hosts) <= 20
            ? [implode(', ', $hosts), '']
            : ['', 'use up to 20 domains such as app.example.com, separated by commas'];
    }

    /**
     * Os outros nomes que contam como campanha. Um novo não pode ser de um dado pessoal: o que está nesta lista sai do site nos links, nos cookies
     * e nos serviços de medição. O que já estava gravado continua aceito, para uma mudança em outro campo não parar os links de quem o usa.
     *
     * @return array{string, string}
     */
    public static function params(string $text, string $stored): array
    {
        $names = SettingsEditor::names($text);
        $wrong = Query::wrongNames($names);
        $personal = $wrong === '' ? Query::personal(array_values(array_diff($names, SettingsEditor::names($stored)))) : '';
        if ($personal !== '') {
            $wrong = "\"$personal\" is personal data or a secret, not a campaign. What is in this list leaves the site in links, cookies and tracking services. To hand a value to the next page, use redirect_state in form_save";
        }

        return $wrong === '' ? [implode(', ', $names), ''] : ['', $wrong];
    }

    /** @return array{string, string} */
    public static function cookies(string $text): array
    {
        [$pairs, $wrong] = VisitCookies::pairs($text);

        return [implode(', ', array_map(static fn (string $p, string $k): string => $p . '=' . $k, array_map(strval(...), array_keys($pairs)), $pairs)), $wrong];
    }

    /**
     * O domínio em que os cookies de campanha ficam. Só o deste site ou um acima dele: gravar em outro nem o navegador deixaria.
     *
     * @return array{string, string}
     */
    public static function domain(string $text, string $host): array
    {
        $d = ltrim(mb_strtolower(trim($text)), '.');
        if ($d === '') {
            return ['', ''];
        }
        if (RemoteAction::parseHosts($d) !== [$d]) {
            return ['', 'use a domain such as example.com, without https://'];
        }
        if ($d !== $host && !str_ends_with($host, '.' . $d)) {
            return ['', "use the domain of this site ($host) or the one above it, such as example.com for www.example.com"];
        }
        if (self::shared($d)) {
            return ['', "\"$d\" is shared by sites of other people. Use the domain registered for this site"];
        }

        return [$d, ''];
    }

    /** O domínio é de muitos donos, como com.br e github.io: o que vale para ele inteiro vale para gente que ninguém conhece. */
    public static function shared(string $d): bool
    {
        return in_array($d, self::SHARED, true) || preg_match('/^((' . self::SECOND . ')\.[a-z]{2}|(' . self::SECOND_BR . ')\.br)$/D', $d) === 1;
    }

    /**
     * Qual cookie guarda cada parâmetro, além dos de campanha, que usam o próprio nome. Os que começam com "_" são das plataformas de anúncio,
     * e quem os grava são elas.
     *
     * @param list<string> $params outros parâmetros que contam como campanha
     *
     * @return array<string, string> parâmetro => cookie
     */
    public static function kept(array $params, string $cookies): array
    {
        [$pairs] = VisitCookies::pairs($cookies);

        // O valor vem do endereço, que qualquer um escreve: um nome de sessão não pode ser gravado por aí.
        return array_filter($pairs + array_combine($params, $params), static fn (string $c): bool => !str_starts_with($c, '_') && VisitCookies::wrong($c) === '');
    }
}
