# Theme

Colors, type and shapes of the whole site, without touching the content.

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
- The system writes the `@font-face` and tells the browser to ask, right at the start of the page, for the file of the headings and the one of the text. In the CSS of a component or template, `@font-face` is refused.
- To use a font only in a component or template, declare it in `fonts` without calling it in `type` and write the family in its CSS: `font-family: "Brand Sans", sans-serif`. It loads only on the pages that use it.
- `fallback` is `sans`, `serif` or `mono`: what shows until the font arrives, or if it fails.
- With Google Fonts, the browser of every visitor contacts Google, which receives the IP address. Say so to the owner. Prefer the files when the license allows it.
- `null` in place of a font removes it. `site_diagnose` says when a font in use stopped loading.
- Use only fonts whose license allows use on a site.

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
- Type and shapes belong to the whole site: a variant changes only colors. For the background, width and spacing of one page, see `page_style` in the `layout` guide.
- `hide_header` and `hide_footer` are for campaign pages. Without the footer, the privacy links go away: put the link in the text or in the `consent` of the form.
- `canvas_mode: true` is full screen: no header, footer, visible title nor margins. The first block starts at the top of the screen and the last one ends at the bottom. Each block goes edge to edge, unless it has another `width`. You give the space between them, with `padding` and `margin_top` in `style`. With `hide_header` and `hide_footer`, the margins of the site stay.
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
