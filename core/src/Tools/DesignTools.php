<?php

declare(strict_types=1);

namespace AgentPress\Tools;

use AgentPress\Content\Changesets;
use AgentPress\Mcp\S;
use AgentPress\Mcp\Tool;
use AgentPress\Mcp\ToolContext;
use AgentPress\Mcp\ToolError;
use AgentPress\Mcp\ToolProvider;
use AgentPress\Plugins\Scripts;
use AgentPress\Support\Data;
use AgentPress\Theme\ComponentCheck;
use AgentPress\Theme\Components;
use AgentPress\Theme\DesignEditor;
use AgentPress\Theme\Fonts;
use AgentPress\Theme\Frame;
use AgentPress\Theme\Icons;
use AgentPress\Theme\SkipLink;
use AgentPress\Theme\Templates;
use AgentPress\Theme\Themes;

final readonly class DesignTools implements ToolProvider
{
    public function __construct(private Changesets $changesets, private Themes $themes, private Components $components, private DesignEditor $editor, private Icons $icons, private Scripts $scripts)
    {
    }

    public function tools(): array
    {
        $theme = S::obj(['theme' => S::map(), 'contrast' => S::arr(S::map()), 'variants_contrast' => S::map()], ['theme'], '', true);

        return [
            new Tool('theme_get', 'content:read', 'Read the site identity: colors, type and shapes, with the contrast of each pair and the accepted options.', S::obj(['changeset_id' => S::id('Optional. The theme as edited in this changeset.')]), function (array $a): array {
                $c = Data::str($a, 'changeset_id') === '' ? null : $this->changesets->find(Data::str($a, 'changeset_id'));
                $t = $c === null ? $this->themes->current() : $this->themes->in($c);
                $r = $this->themes->revision($c);

                return ($r === null ? [] : ['revision' => $r->publicId]) + ['theme' => $t] + self::measured($t) + ['options' => ['type.heading and type.body' => [...array_keys(Themes::FONTS), ...array_keys(Data::map($t, 'fonts'))], 'shape' => Themes::shapes(), 'cookie_button' => Frame::CHOICES + ['label' => 'up to ' . Frame::MAX_LABEL . ' characters', 'background' => [...Frame::backgrounds(), Frame::CLEAR, '#rrggbb']] + array_map(static fn (int $max): string => "0 to $max pixels", Frame::LIMITS), 'templates' => ['names' => 'the ones of template_save, except layout'] + array_intersect_key(Themes::shapes(), array_flip(Frame::PER_TEMPLATE)), 'fonts' => Fonts::HOW, 'base_css and custom_css' => 'CSS of the whole site. base_css loads before the CSS of the components, and custom_css after it. The classes and variables that stay the same between versions are in guide_read "theme"']];
            }, output: $theme),
            new Tool(
                'theme_update',
                'design:write',
                'Change the site identity inside a changeset. Send only what changes. Unreadable color pairs are refused with the nearest color that works.',
                S::obj([
                    'changeset_id' => S::changeset(), 'name' => S::str('', 60),
                    'color' => S::map('#rrggbb for: ' . implode(', ', Themes::COLORS) . '. on_primary is the text over primary, the color of buttons. link is the color of links and highlighted text: without it they use primary, which then must be readable as text. "link": null removes it.'),
                    'type' => S::map('heading and body (font names from theme_get, or declared in "fonts"), size (px, 14 to 22), ratio (1.1 to 1.6), heading_weight (200 to 900), heading_case (normal or upper).'),
                    'shape' => S::map('radius, spacing, width, image, line, header, header_position, top_space. Options in theme_get. header_position: static scrolls with the page; sticky and fixed keep the header on the screen, and the system makes room for its height, also for links to a part of the page. top_space: the space above the content (none to xlarge). One kind of page changes these two in "templates", and one page, in page_style.'),
                    'templates' => ['type' => ['object', 'null'], 'description' => 'header_position and top_space of one kind of page, instead of the ones in shape: {"archive": {"header_position": "fixed", "top_space": "none"}, "entry:post": {"top_space": "small"}, "custom-landing": {"header_position": "static"}}. The keys are the names of template_save, and the template does not have to be changed there. Order: page_style of the page, the most specific template, data-topo in the layout, shape. Send only what changes; null removes one option, one template or all.'],
                    'cookie_button' => ['type' => ['object', 'null'], 'description' => 'The button that reopens the cookie notice, on every page, including the ones of plugins. position "footer" (default) is the link the layout writes in the footer; "bottom_left" and "bottom_right" are a button on the corner of the screen, with the other options. label: your own text, for the button and the link in the footer; "" goes back to the one of the system. background: a color of the theme, #rrggbb or transparent; what goes over it is always readable. with_bottom_bar: what it does when something else holds its place at the bottom of the screen, such as a bar or a chat: rise (default) goes above it, other_side goes to the other corner when that is free, stay does not move. other_buttons: hide (default) takes the other buttons that reopen the notice out of sight, also the ones an old layout or component wrote; keep leaves them. Send only what changes; null goes back to the default.', 'properties' => array_map(static fn (array $v): array => S::enum($v), Frame::CHOICES) + ['label' => S::nullable(S::str('', Frame::MAX_LABEL)), 'background' => S::str('', 20)] + array_map(static fn (int $max): array => S::int('Pixels.', 0, $max), Frame::LIMITS), 'additionalProperties' => false],
                    'base_css' => S::nullable(S::str('The base layer of the CSS of the whole site: it loads before the CSS of the components and templates, so with the same selector theirs wins. For general rules: headings, links, spacing, your own classes and variables. Same limits as custom_css. Replaces the whole text. Null removes it.', 60000)),
                    'custom_css' => S::nullable(S::str('The adjustments layer of the CSS of the whole site: it reaches the layout, the blocks of the system, the components of the site and the ones of plugins, and loads after their CSS, so with the same selector it wins. A general rule belongs in base_css. All the variables of the theme work here. Replaces the whole text: read it first with theme_get. Not accepted: position fixed, z-index above 40, @import, @font-face, addresses from outside, the cookie notice and theme colors on :root. Stable classes and variables in guide_read "theme". Null removes it.', 60000)),
                    'css_edits' => S::arr(S::obj(['sheet' => S::enum(Themes::SHEETS), 'old_text' => ['minLength' => 1] + S::str('', 60000), 'new_text' => S::str('', 60000)], ['sheet', 'old_text', 'new_text']), 'Change passages of base_css and custom_css without sending the rest: each old_text must appear exactly once in its sheet, and gives its place to new_text. They apply in order; all of them or none. Needs base_revision.', 50),
                    'base_revision' => S::id('The revision theme_get or theme_update returned. Refused if the theme changed on the site since. Needed for css_edits.'),
                    'fonts' => S::map('Fonts besides the ones that come with the system, to use by name in type.heading and type.body, or by family in the font-family of a component or template: {"brand": {"source": "media", "family": "Brand Sans", "fallback": "sans", "files": [{"media": id, "weight": "100 900", "style": "normal"}]}} with files from media_upload, or {"playfair": {"source": "google", "family": "Playfair Display", "weights": [400, 700], "italic": false, "fallback": "serif"}} when the owner turned Google Fonts on in the panel. Null removes one.'),
                    'variants' => S::map('Other color schemes, for single pages: {"dark": {"color": {"background": "#111111", ...}}}. Give only the colors that differ from the main ones. Same contrast rules. A page uses one with theme_variant in content_create or content_update. Null removes a variant that no page uses.'),
                    'switch' => ['type' => ['object', 'null'], 'description' => 'Lets the visitor choose between two color schemes, with the button of a core/theme-toggle block: {"between": ["default", "dark"], "start": "page" or "system"}. "default" is the main colors, the others are names in variants. start "system" follows the preference of the device on the first visit. Null turns it off.', 'properties' => ['between' => S::arr(S::str('', 30)), 'start' => S::enum(['page', 'system'])], 'additionalProperties' => false],
                ], ['changeset_id']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    $x->target('theme', null, $c->id);
                    [$r, $t] = $this->themes->update($c, $a);

                    // O CSS acabou de chegar de quem pergunta: devolver até 60 KB de novo só gastaria a leitura dele.
                    $sizes = [];
                    foreach (Themes::SHEETS as $k) {
                        $sizes += isset($t[$k]) ? [$k . '_bytes' => strlen(Data::str($t, $k))] : [];
                    }

                    return ['changeset_id' => $c->publicId, 'revision' => $r->publicId, 'theme' => array_diff_key($t, array_flip(Themes::SHEETS))] + $sizes + self::measured($t);
                },
                write: true,
                output: $theme,
            ),
            new Tool('icon_list', 'content:read', 'List the icon names that component fields and the icon() function accept: the ones of the system and the ones added to this site.', S::obj([]), function (): array {
                $site = [];
                foreach ($this->icons->all() as $name => $i) {
                    $site[] = ['icon' => $name, 'label' => Data::str($i, 'name'), 'color' => Data::str($i, 'color', 'current')];
                }

                return ['core' => array_keys(Icons::CORE), 'site' => $site];
            }, output: S::obj(['core' => S::arr(S::str()), 'site' => S::arr(S::map())], ['core', 'site'])),
            new Tool(
                'icon_save',
                'design:write',
                'Add, change or remove an icon of this site inside a changeset. The SVG is cleaned: scripts, event handlers, outside addresses and stylesheets never go in. Use the name wherever an icon is accepted: core/icon, core/cards, core/nav and icon() in templates.',
                S::obj([
                    'changeset_id' => S::changeset(), 'icon' => S::str('Lowercase name, for example cup-of-coffee.', 40), 'svg' => S::str('The whole <svg> element, with viewBox.', 200000), 'label' => S::str('', 80),
                    'color' => S::enum(Icons::COLORS, 'current: one color, the same as the text around it (default). original: the colors of the drawing.'), 'remove' => S::bool('Remove the icon. Refused while a page or component uses it.'),
                ], ['changeset_id', 'icon']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    $name = Data::str($a, 'icon');
                    $gone = Data::bool($a, 'remove');
                    $o = $gone ? $this->icons->remove($c, $name) : $this->icons->save($c, $name, Data::str($a, 'svg'), Data::str($a, 'label'), Data::str($a, 'color'))[0];
                    $x->target('icon', $o->publicId, $c->id);

                    return ['icon' => $name, 'changeset_id' => $c->publicId] + ($gone ? ['removed' => true] : []);
                },
                write: true,
                output: S::obj(['icon' => S::str(), 'changeset_id' => S::str(), 'removed' => S::bool()], ['icon', 'changeset_id']),
            ),
            new Tool('component_list', 'content:read', 'List the components available for page blocks: core ones, the ones created for this site and the ones from plugins.', S::obj(['query' => S::str('Filter by name or description.', 80)]), function (array $a): array {
                $q = mb_strtolower(Data::str($a, 'query'));
                $out = [];
                foreach ($this->components->all() as $h => $c) {
                    if ($q !== '' && !str_contains(mb_strtolower($h . ' ' . Data::str($c, 'label') . ' ' . Data::str($c, 'description')), $q)) {
                        continue;
                    }
                    $out[] = ['component' => $h, 'label' => $c['label'], 'description' => $c['description'], 'fields' => array_keys(Data::map($c, 'schema.properties'))] + (($c['container'] ?? false) === true ? ['holds_blocks' => true] : []);
                }

                return ['components' => $out];
            }, output: S::obj(['components' => S::arr(S::map())], ['components'])),
            new Tool('component_get', 'content:read', 'Read a component: fields (JSON Schema), a working example and where it is used. For site components, also the template and CSS. For plugin components, the scripts that run with them and the tracking events those send; plugin_read has their content.', S::obj(['component' => S::str('For example core/hero.', 80), 'source' => S::bool('Include template and CSS. Default: only for site components.')], ['component']), function (array $a): array {
                $h = Data::str($a, 'component');
                $c = $this->components->find($h) ?? throw new ToolError('component_not_found', ['component' => $h], ['available' => array_keys($this->components->all())]);
                $src = Data::bool($a, 'source', $c['source'] === 'site');
                $warnings = self::unused($this->editor->unusedFields($h, $c));

                return ['component' => $h, 'label' => $c['label'], 'description' => $c['description'], 'schema' => $c['schema'] ?? (object) [], 'example' => ['component' => $h, 'props' => (object) Data::toMap(Components::fillImages(Data::map($c, 'example'), Data::map($c, 'schema'), 'image id from media_search or media_upload'))], 'used_in' => array_map(static fn (array $u): array => ['entry_id' => $u['public_id'], 'title' => $u['title'], 'path' => $u['path']], $this->editor->usedIn($h, 10))]
                    + ($src ? ['template' => $c['template'] ?? '', 'css' => $c['css'] ?? ''] : []) + ($c['source'] === 'core' ? [] : $this->scripts->of($h)) + (Data::strings($c, 'capabilities') === [] ? [] : ['capabilities' => $c['capabilities']]) + ($warnings === [] ? [] : ['warnings' => $warnings]);
            }, output: S::obj(['component' => S::str(), 'schema' => S::map(), 'example' => S::map()], ['component'], '', true)),
            new Tool(
                'component_save',
                'design:write',
                'Create or change a component of this site inside a changeset. Template is restricted Twig (see guide_read "components"); CSS applies only to the component and can use the theme variables; rules that several components share go once in base_css of theme_update, which loads before them. The example is rendered to check the code.',
                S::obj([
                    'changeset_id' => S::changeset(), 'handle' => S::str('site/<name>, for example site/opening-hours.', 60), 'label' => S::str('', 80), 'description' => S::str('When to use it. Agents read this.', 400),
                    'schema' => S::map('JSON Schema of the props, type object. String fields can have "kind": richtext, link, media, icon or html. Give each field a "title": it is the label people see when they edit the block in the panel.'),
                    'template' => S::str('Twig. Props come in "props".', 40000), 'css' => S::str('', 60000), 'example' => S::map('Props of a realistic example. Must follow the schema.'),
                    'container' => S::bool('Holds other blocks: the template prints them with {{ children() }}.'),
                    'capabilities' => S::arr(S::enum([SkipLink::CAPABILITY]), 'skip-link: the component brings its own link to skip to the content, and takes the place of the one of the system on pages without the header, such as canvas_mode. See guide_read "components".', 1),
                ], ['changeset_id', 'handle']),
                function (array $a, ToolContext $x): array {
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    $x->target('component', null, $c->id);
                    [$r, $html] = $this->editor->saveComponent($c, $a);
                    $untitled = ComponentCheck::untitled(Data::map($r->payload, 'schema'));
                    $warnings = [
                        ...self::unused($this->editor->unusedFields(Data::str($a, 'handle'), $r->payload)),
                        ...($untitled === [] ? [] : ['people edit these fields in the panel, which shows the name in the code because they have no "title" in the schema: ' . implode(', ', array_slice($untitled, 0, 10)) . '. Write the title in the language of the site']),
                    ];

                    return ['component' => Data::str($a, 'handle'), 'changeset_id' => $c->publicId, 'revision' => $r->publicId, 'example_html' => mb_substr(trim((string) preg_replace('/\s+/', ' ', $html)), 0, 1500)]
                        + ($warnings === [] ? [] : ['warnings' => $warnings]);
                },
                write: true,
                output: S::obj(['component' => S::str(), 'changeset_id' => S::str(), 'revision' => S::str(), 'example_html' => S::str(), 'warnings' => S::arr(S::str())], ['component']),
            ),
            new Tool(
                'template_save',
                'design:write',
                'Change how a kind of page is laid out, inside a changeset. Names: layout (header and footer), page, post, entry, archive, search, not_found, gate (restricted page before sign-in), system (form replies, member account); entry:<type> and archive:<type> for one type; custom-<name> to choose per entry. The header position and the space above the content of a kind of page are in templates of theme_update, without touching the template. With only the name, returns the current template and saves nothing; add changeset_id to read it as edited there.',
                S::obj(['name' => S::str('', 60), 'changeset_id' => S::id('Needed to save.'), 'template' => S::str('Restricted Twig. See guide_read "templates".', 40000), 'css' => S::str('Replaces the whole CSS of the template.', 60000),
                    'css_edits' => S::arr(S::obj(['old_text' => ['minLength' => 1] + S::str('', 60000), 'new_text' => S::str('', 60000)], ['old_text', 'new_text']), 'Change passages of the CSS without sending the rest: each old_text must appear exactly once, and gives its place to new_text. They apply in order; all of them or none. Needs base_revision.', 50),
                    'base_revision' => S::id('The revision this tool returned. Refused if the template changed on the site since. Needed for css_edits.'), 'reset' => S::bool('Go back to the base theme template.')], ['name']),
                function (array $a, ToolContext $x): array {
                    $name = Data::str($a, 'name');
                    if (!isset($a['template']) && !isset($a['css']) && !isset($a['css_edits']) && !Data::bool($a, 'reset')) {
                        $c = Data::str($a, 'changeset_id') === '' ? null : $this->changesets->find(Data::str($a, 'changeset_id'));

                        return ['name' => $name] + ((Templates::validName($name) ? $this->editor->template($name, $c) : null) ?? throw new ToolError('invalid_template_name', ['name' => $name])) + ['saved' => false];
                    }
                    $c = $this->changesets->editable(Data::str($a, 'changeset_id'));
                    $x->target('template', null, $c->id);

                    $r = $this->editor->saveTemplate($c, $a);

                    return ['name' => $name, 'changeset_id' => $c->publicId, 'saved' => true, 'result' => $r === null ? 'reset' : 'saved'] + ($r === null ? [] : ['revision' => $r->publicId]) + ['next' => 'open the page with changeset_preview: template errors appear at the bottom'];
                },
                write: true,
                output: S::obj(['name' => S::str(), 'saved' => S::bool()], ['name'], '', true),
            ),
        ];
    }

    /**
     * @param list<string> $fields
     *
     * @return list<string>
     */
    private static function unused(array $fields): array
    {
        return $fields === [] ? [] : ['these fields change nothing on the page, because the template never reads them: ' . implode(', ', array_slice($fields, 0, 10)) . '. Show each one, as in {{ props.' . $fields[0] . ' }}, or take it out of the schema: a person would fill it in the panel and see no difference'];
    }

    /**
     * @param array<string, mixed> $t
     *
     * @return array<string, mixed>
     */
    private static function measured(array $t): array
    {
        $variants = Themes::measureVariants($t);

        return ['contrast' => Themes::measure($t)] + ($variants === [] ? [] : ['variants_contrast' => $variants]);
    }
}
