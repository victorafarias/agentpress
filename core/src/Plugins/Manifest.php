<?php

declare(strict_types=1);

namespace AgentPress\Plugins;

use AgentPress\Kernel\Version;
use AgentPress\Mcp\S;

/** O que plugin.json pode ter. */
final class Manifest
{
    /** @return array<string, mixed> */
    public static function schema(): array
    {
        $host = '^(?!-)[a-z0-9-]+(\.[a-z0-9-]+)+$';
        $origin = '^https://(\*\.)?[a-z0-9-]+(\.[a-z0-9-]+)+$';
        $on = '^(all|component:[a-z][a-z0-9-]{1,40})$';

        return S::obj([
            'name' => S::str('Name shown in the panel.', 120),
            'version' => S::str('Three numbers, such as 1.0.0.', 20, '^\d{1,4}\.\d{1,4}\.\d{1,4}$'),
            'api' => S::str('Version of the plugin API it was written for.', 10, '^\d+\.\d+$'),
            'description' => S::str('One sentence about what it does.', 400),
            'tables' => S::arr(S::str('', 24, '^[a-z][a-z0-9_]*$'), 'Tables it owns, without prefix.', 20),
            'external_hosts' => S::arr(S::str('', 200, $host), 'Domains the PHP code calls through $site->http.', 30),
            'settings' => S::arr(S::obj([
                'name' => S::str('', 40, '^[a-z][a-z0-9_]*$'), 'label' => S::str('', 120), 'type' => S::enum(PluginSettings::TYPES), 'default' => S::any('Value used until someone changes it. Not for secrets.'),
                'options' => S::arr(S::str('', 80), 'For type choice.', 40), 'help' => S::str('', 400),
            ], ['name', 'label', 'type']), 'Values the owner fills in the panel.', 30),
            'scripts' => S::arr(S::obj([
                'file' => S::str('A .js file in assets/.', 160, '^assets/.+\.js$'), 'src' => S::str('Instead of file: address of an external script.', 500, '^https://\S+$'),
                'category' => S::enum(array_keys(Scripts::CATEGORIES), 'necessary: the page does not work without it and it collects nothing. The others load only after the visitor accepts.'), 'on' => S::str('all, or component:<name> to load only where that block is used.', 60, $on),
                'events' => S::arr(S::str('', 60, '^[A-Za-z_][A-Za-z0-9_.-]*$'), 'Names it passes to window.agentpress.track().', 40),
            ], ['category']), '', 20),
            'origins' => S::obj(array_fill_keys(['script', 'connect', 'frame', 'image', 'style', 'font'], S::arr(S::str('', 200, $origin), '', 20)), [], 'External addresses its scripts need in the browser.'),
            'cookies' => S::arr(S::obj([
                'name' => S::str('', 120), 'category' => S::enum(array_keys(Scripts::CATEGORIES)), 'purpose' => S::str('What it is for, in the language of the site.', 200), 'days' => S::int('How long it stays. 0: until the browser closes.', 0, 400),
            ], ['name', 'category', 'purpose', 'days']), 'Cookies and browser storage its scripts use. The system erases the cookies of a category the visitor refuses or withdraws.', 30),
            'tools' => S::arr(S::str('', 31, '^[a-z][a-z0-9_]*$'), 'Names of the MCP tools registered in plugin.php.', 30),
            'rehearse' => S::arr(S::obj([
                'route' => S::str('For example "POST /reservas/pedido".', 300, '^(GET|POST|PUT|PATCH|DELETE) /\S*$'), 'event' => S::str('', 60), 'job' => S::str('', 40), 'schedule' => S::str('', 40), 'tool' => S::str('', 31),
                'data' => S::map('Form fields, event data, job data or tool arguments.'), 'json' => S::bool('Send data as JSON.'),
                'expect' => S::obj(['status' => S::int('', 100, 599), 'contains' => S::str('Text in the answer or in what it would do.', 300)]),
            ]), 'What to try before activation, on copies of the tables and with nothing leaving the server.', 20),
        ], ['name', 'version', 'api']);
    }

    /** Uma versão da API aceita os plugins escritos para as anteriores com o mesmo primeiro número. */
    public static function compatible(string $api, string $host = Version::PLUGIN_API): bool
    {
        [$major, $minor] = array_map(intval(...), explode('.', $api . '.0'));
        [$hostMajor, $hostMinor] = array_map(intval(...), explode('.', $host . '.0'));

        return $major === $hostMajor && $minor <= $hostMinor;
    }
}
