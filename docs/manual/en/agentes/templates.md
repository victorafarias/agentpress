# Page templates

How a kind of page is laid out around its blocks.

Most sites need no template: the base theme covers pages, posts, items of any type, lists, search and page not found. Change one only when the arrangement itself must change on every page of a type. For one page, the `layout` guide has sidebars, grids and styles.

```json changeset_open
{"title": "Project page layout"}
```

```json content_type_save
{"changeset_id": "CHANGESET_ID", "handle": "project", "label": "Project", "label_plural": "Projects", "fields": [{"name": "year", "type": "number", "label": "Year"}, {"name": "photos", "type": "image", "multiple": true}]}
```

Call `template_save` with only the name to read the current template and start from it.

```json template_save
{"changeset_id": "CHANGESET_ID", "name": "entry:project"}
```

```json template_save
{
  "changeset_id": "CHANGESET_ID", "name": "entry:project",
  "template": "<article class=\"miolo sheet\">\n  <header class=\"artigo-topo\"><h1>{{ entry.title }}</h1>{% if entry.fields.year %}<p>{{ entry.fields.year }}</p>{% endif %}</header>\n  {{ content() }}\n  {% if entry.fields.photos %}<ul class=\"photos\">{% for p in entry.fields.photos %}<li>{{ image(p, {sizes: '50vw'}) }}</li>{% endfor %}</ul>{% endif %}\n</article>",
  "css": ".photos { display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem; padding: 0; list-style: none; }"
}
```

To change a passage of the CSS, use `css_edits`, with the `revision` you got back in `base_revision`. Each `old_text` must appear exactly once, and the rest stays the same:

```json template_save
{"changeset_id": "CHANGESET_ID", "name": "entry:project", "base_revision": "REVISION", "css_edits": [{"old_text": "gap: 1rem", "new_text": "gap: 1.5rem"}]}
```

`reset: true` goes back to the base theme.

## Names and variables

| Name | Receives |
| --- | --- |
| `layout` | `site`. Must have `{{ content() }}`, where the page goes. Use `menu(site.header_menu)`. `show_header` and `show_footer` are false on a page with `hide_header` or `hide_footer`: put the top inside `{% if show_header %}` and the footer inside `{% if show_footer %}` |
| `page`, `post`, `entry`, `entry:<type>`, `custom-<name>` | `entry` (`title`, `url`, `summary`, `cover`, `fields`, `details`, `terms`, `published_at`), `archive` (`url`, `title`). Must have `{{ content() }}`, where the blocks go. `canvas` is true on the page with `canvas_mode`: put the class `miolo--canvas` next to `miolo` and leave out what is not a block |
| `archive`, `archive:<type>` | `title`, `description`, `items` (same shape as `entry`), `total`, `pager` (`page`, `pages`, `previous`, `next`) |
| `search` | `query`, `items`, `total` |
| `not_found` | `path` |
| `gate` | Shown in place of a restricted page: `entry` (only `title` and `url`), `member` (signed in without access, or null), `login` (address) |
| `system` | Form replies and member account pages: `title`, `text`. Must have `{{ content() }}` |

- The class `miolo` on the outer element keeps the site margins. Blocks inside it can be wide or full width.
- For another header or another space at the top on every page of one template, use `templates` in `theme_update`, in the `theme` guide: `{"templates": {"archive": {"header_position": "fixed", "top_space": "none"}}}`. A page still decides for itself in `page_style`. The measure that reaches the CSS is `--miolo-topo`.
- The header that stays on the screen is the first `<header>` of `layout`, before `<main>`. Put `data-topo` in another element to choose it, or `data-topo="sticky"`, `"fixed"` or `"static"` to decide in the layout, in place of `shape`. What `templates` or a page chooses wins over it. It must be directly in the page, with no element around it: a `sticky` header leaves with the element it is in. `site.header_position` says how it stays on this page, not counting what is written in `data-topo`.
- The same Twig and CSS rules of the components guide apply. Rules that several templates and components share go in `base_css`, in the `theme` guide.
- The link that reopens the cookie notice is `{% if site.cookie_link %}<button type="button" data-abrir-consentimento hidden>{{ text('cookie_choices') }}</button>{% endif %}`. `site.cookie_link` is false with the notice off and when the button of the theme, in a corner, takes its place. The text is the one of `cookie_button`.
- If a template fails on the live site, visitors see the base theme version. The preview shows the reason at the bottom of the page.
