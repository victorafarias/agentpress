# Theme

Colors, type, shapes, header and CSS of the whole site, without touching the content.

Read the current identity and the options with `theme_get`. Send only what changes.

```json changeset_open
{"title": "New identity"}
```

```json theme_update
{
  "changeset_id": "CHANGESET_ID",
  "name": "Serra",
  "color": {"background": "#ffffff", "surface": "#eef1ea", "text": "#1c241d", "text_soft": "#4d574e", "line": "#cfd6cc", "primary": "#285a41", "on_primary": "#ffffff", "accent": "#e8b44c", "on_accent": "#241a05"},
  "type": {"heading": "fraunces", "body": "figtree", "size": 17, "ratio": 1.28, "heading_weight": 500},
  "shape": {"radius": "small", "spacing": "airy", "image": "rounded", "header": "side"}
}
```

## Colors

| Name | Where |
| --- | --- |
| `background`, `surface` | page and highlighted bands |
| `text`, `text_soft` | main and secondary text |
| `line` | thin lines |
| `primary`, `on_primary` | buttons, and the text over them |
| `link` | links and highlighted text. Optional: without it, the color of `primary` is used |
| `accent`, `on_accent` | highlights, and the text over them |

Text pairs need a contrast of 4.5: `text`, `text_soft` and `link` over `background` and `surface`, `on_primary` over `primary` and `on_accent` over `accent`. When a color does not pass, nothing is saved and the answer has the nearest one that does.

A button may have a color too bright to be text on a light background. Send `link` with a darker shade of it:

```json theme_update
{"changeset_id": "CHANGESET_ID", "color": {"background": "#ffffff", "surface": "#f4f7f4", "primary": "#23f91f", "on_primary": "#052b04", "link": "#0d7a12"}}
```

`"link": null` goes back to `primary`, which then must be readable as text.

## Fonts

`theme_get` lists the ones that come with the system, `inter` among them. All are served by the site itself. To use another, declare it in `fonts` and call it by name in `type`.

From files of the library, with the `id` that `media_upload` returned (woff2, woff, ttf or otf):

`{"fonts": {"brand": {"source": "media", "family": "Brand Sans", "fallback": "sans", "files": [{"media": "MEDIA_ID", "weight": "100 900"}]}}, "type": {"heading": "brand"}}`

From Google Fonts, only if the owner turned it on in the panel:

```json theme_update
{"changeset_id": "CHANGESET_ID", "fonts": {"playfair": {"source": "google", "family": "Playfair Display", "weights": [400, 700], "fallback": "serif"}}, "type": {"heading": "playfair"}}
```

- `weight` is one number, or a range such as `100 900` in a variable font. Add an entry with `"style": "italic"` for the italic file.
- The system writes the `@font-face` and tells the browser to ask, right at the start of the page, for the file of the headings and the one of the text. In the CSS of a component, of a template or of the site, `@font-face` is refused.
- To use a font only in a component or template, declare it in `fonts` without calling it in `type` and write the family in its CSS: `font-family: "Brand Sans", sans-serif`. It loads only on the pages that use it. For the cookie notice to show in it, see `consent.fonts` in the `tracking` guide.
- `fallback` is `sans`, `serif` or `mono`: what shows until the font arrives, or if it fails.
- With Google Fonts, the browser of every visitor contacts Google, which receives the IP address. Say so to the owner. Prefer the files when the license allows it.
- `null` in place of a font removes it. `site_diagnose` says when a font in use stopped loading.
- Use only fonts whose license allows use on a site.

## Header and top of the pages

`shape` also says how every page starts, including the ones a plugin answers, the member area and the page not found:

```json theme_update
{"changeset_id": "CHANGESET_ID", "shape": {"header_position": "sticky", "top_space": "small"}}
```

- `header_position`: `static` leaves the screen with the page. `sticky` sticks to the top. `fixed` floats over the page, taken out of the flow.
- The page makes room for the real height of the header, on any screen and when the menu wraps. A link to a part of the page and the focus of the keyboard stop below it, so no title needs `scroll-margin-top`.
- On very low screens and on paper, or if it would take almost half of the screen, the header goes back to its place. With `"header": "overlay"`, it is transparent over the opening photo and gets the background when the page scrolls.
- `top_space` is the space between the header and the title or the first block: `none`, `small`, `normal`, `large` or `xlarge`. An opening, a call or a full width block that comes first touches the header anyway.

One kind of page can have both different from the site. Use in `templates` the names of `template_save`, except `layout`. The template itself does not have to change:

```json theme_update
{"changeset_id": "CHANGESET_ID", "templates": {"archive": {"header_position": "fixed", "top_space": "none"}, "entry:post": {"top_space": "small"}}}
```

One page decides for itself with `"page_style": {"header_position": "static", "top_space": "none"}` in `content_update`. Each option is resolved on its own, and the first one that exists in this order applies:

1. `page_style` of the page.
2. `templates`, from the most specific name to the most general: `custom-<name>`, `entry:<type>`, and then `page`, `post` or `entry`. On a list, `archive:<type>` and `archive`.
3. Only for the header, `data-topo="..."` in the layout.
4. `shape`, of the whole site.

Send only what changes. `null` removes one option, one name or all. On a page with `canvas_mode`, `templates` makes no space at the top.

## The button that reopens the cookie notice

People who already chose need a way to change their mind. By default it is a link in the footer. `cookie_button` holds a button to a corner, on every page, also without the footer:

```json theme_update
{"changeset_id": "CHANGESET_ID", "cookie_button": {"position": "bottom_left", "show": "icon", "size": "medium", "background": "primary", "shadow": "small", "offset_bottom": 24, "offset_side": 16}}
```

- `position` is `footer`, `bottom_left` or `bottom_right`. `show` is `icon` or `text`. Send only what changes, and `null` goes back to the link in the footer.
- `label` is its text, with up to 60 characters. With `icon`, it is what the screen reader says. It also applies to the link in the footer, and `""` goes back to the text of the system.
- `background` is a color of the theme, which follows the variant of the page, `#rrggbb` or `transparent`. The site picks the color of the icon. With no background, it uses the color of the text with an outline in the color of the page, and `shadow` does not show.
- `with_bottom_bar` says what it does when something takes its place at the bottom of the screen: `rise` goes up, `other_side` goes to the other corner if that is free, and `stay` does not move. The system notices by itself a bar, a `floating` block, a component of a plugin or the chat of an outside service, and goes back when it is gone. No component needs CSS for this.
- `offset_bottom` goes up to 200 pixels and applies when nothing takes its place.
- `other_buttons` is what happens to the others that reopen the notice, such as the link in the footer and the ones an old layout or component wrote with `data-abrir-consentimento`. `hide` takes them out of sight while the button is in a corner, and `keep` leaves them. To keep only one, such as the one in the text of the cookie policy, write `data-abrir-consentimento="manter"` in it.
- It shows only with the notice on and after the person has chosen. The texts and colors of the notice itself are in the `consent.` settings, in `settings_update`.

## CSS of the whole site

The site has two stylesheets. Both reach the layout, the templates, the blocks of the system, the components of the site and the ones of plugins. A rule that would be repeated in several components goes in one of them, once:

```json theme_update
{"changeset_id": "CHANGESET_ID", "base_css": ":root { --card-gap: 1.25rem; }\nh2 { letter-spacing: -0.01em; }\n.botao { letter-spacing: 0.02em; }", "custom_css": ".site-topo { box-shadow: 0 1px 0 var(--linha); }\n@media (max-width: 48rem) { .k-core-hero h1 { font-size: var(--t3); } }"}
```

- `base_css` comes before the components. It is the place for general rules: headings, links, spacing, variables and classes of yours. A component that has its own rule keeps it.
- `custom_css` comes after the components. It is the place for exceptions, because it wins over them. A general rule here, such as `h2 { ... }`, also changes the `h2` of a component that already had its own: move it to `base_css`.

The loading order is always this one, and with the same selector the later one wins:

1. The base theme, with the blocks of the system, and the variables of the theme and of the variant.
2. `base_css`.
3. The CSS of the components used on the page.
4. The CSS of the templates.
5. `custom_css`.
6. `templates`, `page_style` and the `style` of the blocks.
7. The cookie notice, which neither of them reaches.

The components of the site and the ones of plugins come together, in the order they appear on the page. None reaches another, so the order between them does not matter.

The stylesheets are not layers (`@layer`): the browser compares the selectors by specificity and, in a tie, the order above decides. But the system completes each selector, to isolate the component and to protect the cookie notice, and that counts:

| Where the rule is | How much it weighs |
| --- | --- |
| `base_css` | what you wrote |
| components, templates and `custom_css` | what you wrote, plus one class. In a selector that ends in `:scope`, nothing extra |

- Between components, templates and `custom_css`, and inside one stylesheet, the usual specificity applies.
- A rule of `base_css` only wins over one of the others with at least two more classes than it. `.phone.phone--day { width: 20rem; }` in `base_css` loses to `.phone { width: 18rem; }` in `custom_css`: both weigh two classes, and the one in `custom_css` comes later.
- For a variation to always apply, write the general rule and the variation in the same stylesheet. `!important` is not needed.

- `base_css` and `custom_css` replace the whole text of the stylesheet, and the other one does not change. `null` removes one, and the owner can edit both in the panel.
- To change a passage, use `css_edits`, with the `revision` that `theme_get` returned in `base_revision`. The rest of the stylesheet stays the same, byte by byte:

```json theme_get
{"changeset_id": "CHANGESET_ID"}
```

```json theme_update
{"changeset_id": "CHANGESET_ID", "base_revision": "REVISION", "css_edits": [{"sheet": "base_css", "old_text": "letter-spacing: 0.02em", "new_text": "letter-spacing: 0.04em"}]}
```

- Each `old_text` must appear exactly once in the stylesheet. If it appears more than once or not at all, nothing is saved, and the error says how many times and on which lines. Copy the passage as it is, with spaces and line breaks.
- The edits apply in order, all of them or none. If the theme changed on the site after you read it, the answer is `revision_conflict`.
- The system removes comments and extra spaces. What is in quotes and inside `url()` goes out as you wrote it: `content: ", "` shows the comma and the space.
- A variable created here, such as `--card-gap`, and an animation of `@keyframes` can be used in the CSS of any component or template.
- Colors come from `color` and the variants, where the contrast is checked, so the color variables cannot change on `:root`, `html`, `body` or `*`. On a part of the site they can: `.site-rodape { --superficie: #111111; --texto: #ffffff; }`. The contrast there is up to you.
- Not accepted in either: `position: fixed`, `z-index` above 40, `@import`, `@font-face`, addresses from outside, anything about the cookie notice, and `transform` or `filter` on `html` and `body`. The answer says which stylesheet and the line. The limit is 60 KB for each.

These names stay the same between versions. Anything else in the HTML of the base theme may change:

| Class or attribute | What it is |
| --- | --- |
| `.site-topo`, `.site-marca`, `.site-menu`, `.site-menu-abrir` | header of the base theme, name or logo, menu and the button that opens it on the phone |
| `[data-topo]` | the header that stays on the screen, also in a layout of your own |
| `.miolo`, `.artigo-topo` | content of the page, and the title with its summary |
| `.site-rodape` | footer of the base theme |
| `.botao`, `.botao-leve`, `.prosa` | buttons and running text |
| `.reabrir-cookies` | the button that reopens the cookie notice, in a corner |
| `.k-core-hero`, `.k-site-price-list` | outer element of each block: `k-`, the origin and the name of the component |
| `.tipo-page`, `.tipo-post`, `.tipo-system` | in `body`, the kind of page. `system` is a page of a plugin, a form reply or the member area |

| Variable | What it holds |
| --- | --- |
| `--fundo`, `--texto`, `--destaque` and the others of the `components` guide | colors, fonts, sizes and shapes of the theme |
| `--miolo-topo` | space above the content |
| `--cabecalho-altura` | height of the header, only while it stays on the screen |
| `--preso` | height of all that is held to the top: the header and a `top_bar` block. Use it in the `top` of something `sticky` |
| `--reabrir-fundo`, `--reabrir-texto`, `--reabrir-tamanho`, `--reabrir-raio`, `--reabrir-sombra`, `--reabrir-baixo`, `--reabrir-lado` | the button that reopens the notice: background, icon, size, corners, shadow and distances |

## Other colors on a single page

`variants` keeps other color schemes. The site stays with the main colors, and only a page that asks for the variant changes. Send only the colors that differ. The same contrast rules apply.

```json theme_update
{"changeset_id": "CHANGESET_ID", "variants": {"dark": {"color": {"background": "#111111", "surface": "#1c1c1c", "text": "#f5f5f5", "text_soft": "#b8b8b8", "line": "#333333", "primary": "#d4af37", "on_primary": "#111111"}}}}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Get the app", "path": "/get-the-app", "theme_variant": "dark", "hide_header": true, "hide_footer": true, "blocks": [{"component": "core/text", "props": {"html": "<p>A campaign page, with no menu and no footer.</p>"}}]}
```

- The page has `data-theme` with the name of the variant on the `html` element. Use it in the CSS of a component only if the theme colors are not enough.
- `null` in place of a variant deletes it, if no live page uses it.
- Type and shapes belong to the whole site: a variant changes only colors. For the background, width, spacing and top of one page, see `page_style` in the `layout` guide.
- `hide_header` and `hide_footer` are for campaign pages. Without the footer, the privacy links go away: put the link in the text or in the `consent` of the form.
- `canvas_mode: true` is full screen: no header, footer, visible title nor margins. The first block starts at the top of the screen and the last one ends at the bottom. Each block goes edge to edge, unless it has another `width`. You give the space between them, with `padding` and `margin_top` in `style`. With `hide_header` and `hide_footer`, the margins of the site stay. If the first block brings its own link to skip to the content, see `skip-link` in the `components` guide.
- The browser tab and search engines show the title with the name of the site at the end. `"seo": {"title": "Get the app", "title_exact": true}` shows only that title.

## The person chooses: light or dark

`switch` lets the visitor change between two schemes. `default` is the main colors, and the other names come from `variants`.

```json theme_update
{"changeset_id": "CHANGESET_ID", "switch": {"between": ["default", "dark"], "start": "system"}}
```

- The button is the block `core/theme-toggle`. The choice stays in the browser and holds on every page.
- `start: "page"` begins with the colors of the page. `system` follows the preference of the device on the first visit.
- A page in a third scheme does not change, and the button does not appear on it.
- `core/image`, `core/hero`, `core/cards` and `core/icon` accept `image_dark` or `icon_dark`, for the dark background. The dark logo is the setting `site.logo_dark`, in `settings_update`.
- `null` turns the switch off. A variant used in `switch` can only be removed after that.

## Choosing well

- Start from the subject: colors of the place, the product or the logo. Avoid the first idea that would fit any site.
- One strong color is enough. Keep the background close to white or close to black.
- Heading and body fonts should differ in role, not compete.
- Look at the result with `changeset_preview` before publishing.
