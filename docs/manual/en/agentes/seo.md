# Search engines and tab icon

What a page tells search engines, and the picture that shows in the browser tab.

Title, description, image and official address come out by themselves. Use `seo` when the page needs something else. In `content_update`, send only the parts that change.

```json changeset_open
{"title": "App page"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "App", "path": "/app",
  "seo": {
    "title": "Study app", "description": "Ten minutes a day, at your pace.",
    "structured_data": [{"@type": "SoftwareApplication", "name": "Study", "applicationCategory": "EducationalApplication", "operatingSystem": "Android, iOS", "offers": {"@type": "Offer", "price": 0, "priceCurrency": "USD"}}]
  },
  "blocks": [{"component": "core/text", "props": {"html": "<p>Ten minutes a day.</p>"}}]
}
```

- The public address of a page ends with a slash: `path` `/app` is at `https://example.com/app/`. Write `path` and links with or without it: the system stores it without, publishes it with, and takes whoever opens another form to the right one. In ads and outside the site, use the form with the slash. A path that looks like a file, such as `/table.html`, stays without.
- `noindex` takes the page out of search engines and of the sitemap. `nofollow` asks them not to follow its links. Together, they suit ad pages.
- `canonical` gives the main address when the same content is in two places: a path of this site or an `https://` address. The page leaves the sitemap.
- `structured_data` is a list of schema.org items. Accepted types: `SoftwareApplication`, `WebApplication`, `FAQPage`, `Product`, `Event`, `Course`, `HowTo` and `LocalBusiness`. The system adds the `@context` and keeps describing the page and the path to it. Write only what the page shows: a rating or a price that is not there can take the site out of the results.
- `social_title` and `social_description` are the title and the text of the card that shows when someone shares the page, in social networks and chats. Use them when the invitation to whoever sees the card differs from the search result. Empty, `title` and `description` apply.
- Your own `FAQPage` replaces the one the questions block generates.
- On a page with `noindex`, the structured data does not come out. `emit_schema_on_noindex: true` keeps it, for a tool that reads the page and is not a search engine.

To change one value of the structured data without sending the list again, use `structured_data_edits`, with the `revision` that `content_get` returned in `base_revision`:

```json content_get
{"entry_id": "ENTRY_ID", "changeset_id": "CHANGESET_ID"}
```

```json content_update
{"changeset_id": "CHANGESET_ID", "entry_id": "ENTRY_ID", "base_revision": "REVISION", "structured_data_edits": [{"path": "offers.price", "value": "19.90"}]}
```

- The path separates the names with a dot, and a number picks the item of a list: `offers.0.price`. If the page has more than one item in `structured_data`, start with its number: `1.offers.0.price`.
- `null` removes the property or the item. The number after the last one adds an item to the list.
- If the page changed on the site after you read it, the answer is `revision_conflict`, and nothing is saved.

## Tab icon

Send a square picture with `media_upload` and use its `id` in `site.favicon`. A PNG of 512 by 512 works on any device, and is the only one the iPhone uses on the home screen. SVG, WebP and ICO work too. Without an icon, the logo is used, and without a logo, the first letter of the site.

```json settings_get
{"prefix": "site."}
```
