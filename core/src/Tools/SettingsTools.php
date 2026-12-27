<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\Audit\AuditReader;
use AgentPress\Mcp\S;
use AgentPress\Mcp\Tool;
use AgentPress\Mcp\ToolContext;
use AgentPress\Mcp\ToolProvider;
use AgentPress\Settings\Settings;
use AgentPress\Settings\SettingsEditor;
use AgentPress\Support\Data;
use AgentPress\Tracking\Providers;
use AgentPress\Tracking\ServiceList;
use AgentPress\Tracking\Tracking;
use AgentPress\Tracking\TrackingRules;

final readonly class SettingsTools implements ToolProvider
{
    public function __construct(private Settings $settings, private SettingsEditor $editor, private AuditReader $audit, private Tracking $tracking, private ServiceList $services)
    {
    }

    public function tools(): array
    {
        return [
            new Tool('settings_get', 'content:read', 'Read the site settings: name, language, time zone, SEO, privacy, cookie notice, campaign links, tracking, forms. Secrets show only whether they are set. tracking_cookies lists the cookies that the enabled tracking services set, for the privacy page.', S::obj(['prefix' => S::str('For example site. or seo.', 40)]), function (array $a): array {
                $p = Data::str($a, 'prefix');
                $cookies = in_array($p, ['', Tracking::SETTING, 'integrations.', 'consent.', 'privacy.'], true) ? $this->tracking->cookies() : [];

                return ['settings' => array_filter($this->settings->visible(), static fn (string $k): bool => $p === '' || str_starts_with($k, $p), ARRAY_FILTER_USE_KEY), 'owner_only' => array_values(array_filter(SettingsEditor::OWNER_ONLY, static fn (string $k): bool => $p === '' || str_starts_with($k, $p)))]
                    + ($cookies === [] ? [] : ['tracking_cookies' => $cookies]);
            }, output: S::obj(['settings' => S::map(), 'owner_only' => S::arr(S::str()), 'tracking_cookies' => S::arr(S::map())], ['settings'])),
            new Tool('settings_update', 'settings:write', 'Change site settings. Takes effect right away, without a changeset. Send {"site.name": "..."}; see the names in settings_get. To turn on, change or remove one tracking service use tracking_save: integrations.tracking here replaces the whole list.', S::obj(['settings' => ['minProperties' => 1] + S::map('Names and new values.')], ['settings']), function (array $a, ToolContext $x): array {
                $x->target('settings', null);

                $new = $this->editor->save(Data::map($a, 'settings'));

                return ['updated' => $new] + (($w = $this->editor->warnings($new)) === [] ? [] : ['warnings' => $w]);
            }, write: true, output: S::obj(['updated' => S::map(), 'warnings' => S::arr(S::str())], ['updated'])),
            new Tool(
                'tracking_save',
                'settings:write',
                'Turn on, change or remove one measurement or advertising service (' . implode(', ', array_keys(Providers::ALL)) . '), without a plugin and without touching the others. Takes effect right away, without a changeset, and only for visitors who accept its category. Of a service that exists, send only what changes: each field sent replaces the whole field. Read guide_read "tracking" first.',
                S::obj([
                    'id' => S::str('Short name of the service on this site, for example main-ads. The ones that exist are in settings_get, integrations.tracking.', 40),
                    'provider' => S::enum(array_keys(Providers::ALL), 'Required for a new one.'),
                    'config' => S::map('What the service needs, for example {"measurement_id": "G-ABC1234567"}. Replaces the whole config.'),
                    'events' => S::arr(S::map(), 'What to tell the service, for example {"on": "form_submit", "form": "contact", "name": "Lead"}. Replaces the whole list.', 30),
                    'enabled' => S::bool('Default true. False keeps it saved and off.'), 'category' => S::enum(TrackingRules::CATEGORIES, 'What the visitor has to accept. Leave it out to use the one of the service.'),
                    'hosts' => S::arr(S::str(), 'Domains where it runs. Default: the domain of this site.', 20), 'routes' => S::arr(S::str(), 'Pages where it runs, such as /thank-you*. Default: the whole site.', 50),
                    'password_pages' => S::bool('Default false: it does not load on a page with a password field, because the script of the company sees what is typed there. True only if the owner agrees.'),
                    'remove' => S::bool('Take the service off the site.'),
                ], ['id']),
                function (array $a, ToolContext $x): array {
                    $x->target('settings', null);
                    $id = Data::str($a, 'id');
                    $new = Data::bool($a, 'remove') ? $this->services->remove($id) : $this->services->change(array_diff_key($a, ['remove' => 1]));
                    $items = array_column(Data::maps($new, Tracking::SETTING), null, 'id');
                    $w = $this->editor->warnings($new);

                    return ['id' => $id] + (isset($items[$id]) ? ['service' => $items[$id]] : ['removed' => true]) + ['services' => array_keys($items)] + (isset($new['consent.version']) ? ['notice' => 'the cookie notice names a new company or category, so every visitor is asked again'] : []) + ($w === [] ? [] : ['warnings' => $w]);
                },
                write: true,
                output: S::obj(['id' => S::str(), 'service' => S::map(), 'removed' => S::bool(), 'services' => S::arr(S::str(), 'Every service on the site.'), 'notice' => S::str(), 'warnings' => S::arr(S::str())], ['id', 'services']),
            ),
            new Tool(
                'audit_query',
                'analytics:read',
                'Read what was done on the site: who, when, which tool and the result. Newest first.',
                S::obj([
                    'action' => S::str('Exact name or prefix, for example tool.changeset_publish or tool.', 80), 'outcome' => S::enum(['ok', 'denied', 'error']), 'actor' => S::enum(['user', 'agent', 'plugin', 'system', 'anonymous']),
                    'since' => S::str('YYYY-MM-DD or YYYY-MM-DDTHH:MM, site time zone.', 40), 'limit' => S::int('Default 30.', 1, 200), 'before_id' => S::int('From next_before_id, for the next page.', 1),
                ]),
                fn (array $a): array => $this->audit->query($a, Data::int($a, 'limit', 30)),
                sensitive: true,
                output: S::obj(['events' => S::arr(S::map())], ['events'], '', true),
            ),
        ];
    }
}
