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
use AgentPress\Tracking\Tracking;

final readonly class SettingsTools implements ToolProvider
{
    public function __construct(private Settings $settings, private SettingsEditor $editor, private AuditReader $audit, private Tracking $tracking)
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
            new Tool('settings_update', 'settings:write', 'Change site settings. Takes effect right away, without a changeset. Send {"site.name": "..."}; see the names in settings_get. integrations.tracking turns on ' . implode(', ', array_keys(Providers::ALL)) . ' without a plugin: see guide_read "tracking".', S::obj(['settings' => ['minProperties' => 1] + S::map('Names and new values.')], ['settings']), function (array $a, ToolContext $x): array {
                $x->target('settings', null);

                $new = $this->editor->save(Data::map($a, 'settings'));

                return ['updated' => $new] + (($w = $this->editor->warnings($new)) === [] ? [] : ['warnings' => $w]);
            }, write: true, output: S::obj(['updated' => S::map(), 'warnings' => S::arr(S::str())], ['updated'])),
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
