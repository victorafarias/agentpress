# Content types

When a set of items has the same fields, such as rooms, projects or events.

Create a type instead of repeating pages by hand. Each item gets a page, and the type gets a list page, without extra setup.

```json changeset_open
{"title": "Add rooms"}
```

```json content_type_save
{
  "changeset_id": "CHANGESET_ID",
  "handle": "room", "label": "Room", "label_plural": "Rooms", "path_prefix": "/rooms",
  "description": "Four rooms with a porch, all with breakfast.",
  "schema_org": "HotelRoom",
  "sort": {"by": "daily_rate", "direction": "asc"},
  "fields": [
    {"name": "summary", "type": "text", "label": "Summary"},
    {"name": "daily_rate", "type": "number", "label": "Daily rate", "unit": "R$", "required": true, "filterable": true},
    {"name": "guests", "type": "number", "label": "Guests", "min": 1, "max": 8, "filterable": true},
    {"name": "view", "type": "select", "label": "View", "options": ["valley", "garden"], "filterable": true},
    {"name": "photos", "type": "image", "label": "Photos", "multiple": true}
  ]
}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "room", "title": "Araucaria room",
  "fields": {"summary": "Porch facing the valley.", "daily_rate": 420, "guests": 2, "view": "valley"},
  "blocks": [{"component": "core/text", "props": {"html": "<p>Wide bed and cotton sheets.</p>"}}]
}
```

```json changeset_publish
{"changeset_id": "CHANGESET_ID"}
```

Now `/rooms` lists the rooms by price, and each room has its own page.

```json content_search
{"type": "room", "filters": {"guests": {"min": 2}, "view": "valley"}, "sort": {"by": "daily_rate"}}
```

## Field types

`text`, `long_text`, `rich_text`, `number`, `boolean`, `date`, `datetime`, `image`, `url`, `select` (with `options`) and `relation` (with `to`: another type).

## Items without a page

Some items only exist inside another page: the plans of a price table, testimonials, questions. Create the type with `public_page: false`.

```json changeset_open
{"title": "Plans"}
```

```json content_type_save
{
  "changeset_id": "CHANGESET_ID",
  "handle": "plan", "label": "Plan", "label_plural": "Plans",
  "public_page": false, "redirect_to": "/pricing",
  "fields": [
    {"name": "price", "type": "number", "label": "Price", "unit": "R$", "filterable": true},
    {"name": "code", "type": "text", "label": "Store code", "show_on_page": false}
  ]
}
```

- The address of the item leads to `redirect_to`. Without `redirect_to` it answers 404. A `redirect_save` on the address of an item wins over the destination of the type.
- The item is not in the sitemap nor in the search, and the type has no list page. The address of the list is free for a page of yours.
- `entries({ type: 'plan' })` and `entry(id)` still return the item. `url` is the destination in `redirect_to`, or empty.
- The address of the item stays reserved. With `public_page: true`, the pages and the list come back.

## Internal fields

`show_on_page: false` is for a value that is yours, not the visitor's. The site does not show it on its own: not on the page of the item, nor in lists, search or social cards. Whoever manages the site edits it in the panel, in **Adjust the page**. A template or component reads it by name, in `entry.fields.code`.

It is not a safe. What a template writes on the page, anyone can read. Do not keep passwords there.

## Rules

- A field named `summary` shows under the title in lists. The first image field is the cover.
- `filterable` is needed to filter or sort by the field.
- `content_type_save` replaces the list of fields: send all of them. If entries exist and the change loses data, the answer explains the impact and asks for `accept_impact`.
- The type and its first items can be in the same changeset.
