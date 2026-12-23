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

## Choosing well

- Start from the subject: colors of the place, the product or the logo. Avoid the first idea that would fit any site.
- One strong color is enough. Keep the background close to white or close to black.
- Heading and body fonts should differ in role, not compete.
- Look at the result with `changeset_preview` before publishing.
