# Components

Create a block of your own when no existing one fits.

Look at `component_list` first. A component has fields (`schema`), a `template` in restricted Twig, `css` and an `example`.

```json changeset_open
{"title": "Opening hours component"}
```

```json component_save
{
  "changeset_id": "CHANGESET_ID",
  "handle": "site/opening-hours",
  "label": "Opening hours",
  "description": "Table of days and hours. Use it on contact pages.",
  "schema": {
    "type": "object",
    "properties": {
      "title": {"type": "string", "title": "Title", "maxLength": 80},
      "days": {"type": "array", "title": "Days and hours", "minItems": 1, "maxItems": 7, "items": {"type": "object", "properties": {"day": {"type": "string", "title": "Day"}, "hours": {"type": "string", "title": "Hours"}}, "required": ["day", "hours"]}}
    },
    "required": ["days"]
  },
  "template": "{% if props.title %}<h2>{{ props.title }}</h2>{% endif %}\n<dl class=\"hours\">{% for d in props.days %}<div><dt>{{ d.day }}</dt><dd>{{ d.hours }}</dd></div>{% endfor %}</dl>",
  "css": ".hours { display: grid; gap: 0.5rem; margin: 0; }\n.hours div { display: flex; justify-content: space-between; border-bottom: var(--fio) solid var(--linha); }\ndd { margin: 0; color: var(--texto-suave); }",
  "example": {"title": "Reception", "days": [{"day": "Monday to Friday", "hours": "8:00 to 20:00"}, {"day": "Saturday", "hours": "8:00 to 22:00"}]}
}
```

Then use it like any other block:

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Hours", "blocks": [{"component": "site/opening-hours", "props": {"days": [{"day": "Every day", "hours": "8:00 to 20:00"}]}}]}
```

## Fields that a person edits

Whoever runs the site changes in the panel, without you, the texts of any block that has fields. The form is built from the `schema`:

- Put each text, price, button, link and image in a field. What is written in the `template` changes only through you.
- Split the page into blocks by section, not a single block. For lists, such as questions or plans, use `array` with `items` of type `object`.
- Give each field a `title`, in the language of the site: it is the name the person reads. A `description` holds a hint. Without a `title`, the name in the code shows, and `component_save` warns you.
- Every field in the `schema` must change something on the page. A field the `template` does not read becomes a warning with its name, in `warnings` of `component_save` and `component_get`, and in `site_diagnose`. In a plugin, what the data function reads counts too, and the warning shows when you write and activate it. The warning blocks nothing.
- Use `default` for the text that applies while nobody changes it, and `maxLength` where a long text would break the design.
- The screen leaves out `"kind": "html"`, `"kind": "handle"` and an `object` without `properties`. None of it is lost when the person saves.
- The change of the person goes live at once. If you had an open changeset with the same page, it is refused with `revision_conflict`: read the page again with `content_get` and redo your part.

## Restricted Twig

- Tags: `if`, `for`, `set`. No `include`, `extends` or macros.
- Filters: `abs`, `capitalize`, `date`, `default`, `escape`, `excerpt`, `first`, `join`, `keys`, `last`, `length`, `lower`, `merge`, `nl2br`, `number`, `replace`, `reverse`, `round`, `slice`, `slug`, `sort`, `split`, `striptags`, `title`, `trim`, `upper`, `url_encode`.
- Functions: `image(id, {sizes, alt, dark})`, `image_url(id)`, `rich(html)`, `link(address)`, `children()`, `entries({type, limit, sort, direction, filters, terms})`, `entry(id)`, `menu(handle)`, `icon(name, text, dark_name)`, `embed(video_url)`, `map(address)`, `cycle`, `max`, `min`, `range`.
- Variables: `props`, `site` (`name`, `home`, `locale`), `entry` (the page: `title`, `url`, `fields`) and `block` (`id`, `children`).
- Everything printed with `{{ }}` is escaped. For a text field with HTML, set `"kind": "richtext"` in the schema and print it with `rich()`.
- For images use `"kind": "media"` and `image()`. For addresses use `"kind": "link"` and `link()`. For icons use `"kind": "icon"` and `icon()`: the names are in `icon_list`.

## CSS

- Each rule applies only inside the component. `:scope` is its outer element. A rule that several components need goes once in `base_css` of the theme, which loads before them: with the same selector, the one of the component applies. To change a component from outside there is `custom_css`, which loads after. See the `theme` guide.
- Use the theme variables, so the component follows the identity: `--fundo`, `--superficie`, `--texto`, `--texto-suave`, `--linha`, `--link`, `--destaque`, `--sobre-destaque`, `--realce`, `--sobre-realce`, `--fonte-titulo`, `--fonte-texto`, `--raio-p`, `--raio-g`, `--fio`, `--ritmo` and the sizes `--t-1`, `--t1`, `--t2`, `--t3`.
- `--destaque` is the background of buttons and may not be readable as text. For links and highlighted text, use `--link`.
- Every text needs a 4.5:1 contrast with its background, including items that are past or sold out. `--texto-suave` already has it; `opacity` on text takes it away.
- An area that scrolls on its own needs `tabindex="0" role="region"` and `aria-label`, for people who use the keyboard.
- Classes ready to use: `botao`, `botao-leve`, `prosa` and `so-leitor` (only screen readers get it).
- `@media`, `@container` and `@keyframes` work. `@import`, `@font-face`, `position: fixed` and external addresses do not. For another font, declare its file in `fonts` of the theme, in the `theme` guide, and use the family in `font-family`. To hold a block to the screen, use the `style` of the block, in the `layout` guide.
- The `template` can have up to 40 KB, and the CSS, up to 60 KB. Only what you write counts.
- No scripts, event attributes, `style` attributes or iframes. For behavior, a plugin is needed. To count clicks, scrolling or submissions in Google, Meta and others, it is not: see the `tracking` guide.

## The link that skips to the content

Every page starts with the link "Skip to content", which only shows to those who use the Tab key. On a page without the header, such as one with `canvas_mode`, a component with its own navigation can bring its own. Declare it with `"capabilities": ["skip-link"]` in `component_save`, or in `component.json` of a plugin, and the one of the system leaves:

`<a class="pular" href="#{{ block.id }}-start">Skip to content</a> … <div id="{{ block.id }}-start" tabindex="-1">`

- The link must be the first place in the component where the Tab key stops, and its target comes after it. The class `pular` gives it the look of the link of the system.
- The component must be the first block of the page. If it is not, or if the page shows the header, the link of the system stays, and the preview warns.
- `site_diagnose` lists the pages with two such links. It recognizes the undeclared ones by the text or the class.
- `"capabilities": []` takes the declaration back.
