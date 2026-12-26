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
| `primary`, `on_primary` | links and buttons, and the text over them |
| `accent`, `on_accent` | highlights, and the text over them |

Text pairs need a contrast of 4.5. When a color does not pass, nothing is saved and the answer has the nearest one that does.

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
- Type and shapes belong to the whole site: a variant changes only colors.
- `hide_header` and `hide_footer` are for campaign pages. Without the footer, the privacy links go away: put the link in the text or in the `consent` of the form.

## Choosing well

- Start from the subject: colors of the place, the product or the logo. Avoid the first idea that would fit any site.
- One strong color is enough. Keep the background close to white or close to black.
- Heading and body fonts should differ in role, not compete.
- Look at the result with `changeset_preview` before publishing.
