# Images and files

How to add images and use them.

If the file is on a public https address, the server fetches it:

`media_upload` with `{"url": "https://…/porch.jpg", "file_name": "porch-in-winter.jpg", "alt": "Porch with a hammock, in winter"}`

If the file is on your computer, call it without `url` to get a temporary address, then send the file once:

```json media_upload
{"file_name": "porch-in-winter.jpg", "alt": "Porch with a hammock, in winter"}
```

`curl -T porch.jpg "<upload_url>"`

The answer has the media `id`. Use it in the `image` props of blocks and in the `image` fields of types.

## Keeping the original

`keep_original: true` keeps a PNG, JPEG, WebP or GIF as it was sent, without recompressing and without smaller sizes. Use it for icons, logos and pictures that cannot change a single dot. Location and other camera data are removed anyway. A phone photo should not use it: the page gets heavier.

The same file sent twice is stored once, and the answer has `reused: true`. Two files that differ in one color or one dot are two files.

## Icons of the site

The names in `icon_list` work in `core/icon`, `core/nav`, `core/cards` and in the `icon()` function. To add one, send the SVG:

```json changeset_open
{"title": "Icon of the coffee shop"}
```

```json icon_save
{
  "changeset_id": "CHANGESET_ID", "icon": "coffee", "label": "Cup of coffee",
  "svg": "<svg viewBox=\"0 0 24 24\" fill=\"none\" stroke=\"currentColor\" stroke-width=\"1.5\"><path d=\"M4 8h12v6a5 5 0 0 1-5 5H9a5 5 0 0 1-5-5zM16 9h2a2.5 2.5 0 0 1 0 5h-2\"/></svg>"
}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Coffee", "path": "/coffee", "blocks": [{"component": "core/icon", "props": {"icon": "coffee", "text": "Served from 8 to 11", "size": "large"}}]}
```

- `color: current` paints the icon with the color of the text around it. `original` keeps the colors of the drawing.
- The SVG is cleaned: scripts, events, outside addresses and embedded pages are removed. The colors written in `style` or in a stylesheet inside it stay.
- `remove: true` deletes the icon, if nothing uses it.

## Rules

- Always describe the image in `alt`, in the site language. Say what is in it, not "image of".
- Look in `media_search` before uploading: the file may already be there.
- Without `keep_original`, images are rewritten and served in several sizes. Send the largest version you have, up to 30 MB.
- `media_update` sets the focal point, which stays visible when the image is cropped. With `changeset_id`, the change waits for the changeset to be published.
- `visibility: members` keeps the file out of the public folder. Only signed-in members open it. `groups` limits it to some of them.
- Accepted: JPEG, PNG, WebP, AVIF, GIF, SVG, ICO, PDF, MP4, WebM, MP3, captions (WebVTT) and fonts (woff2, woff, ttf and otf). The content is checked, not the name.
- A font file goes on the site when you declare it in `fonts`, with `theme_update`. See the `theme` guide.
- Do not use images without permission, and do not invent photos of a real place.
