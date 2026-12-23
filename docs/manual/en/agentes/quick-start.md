# Quick start

From one request to a published page, in five calls.

1. Read the site. `site_overview` shows types, menus, open changesets and what your token can do.
2. Open a changeset. Every edit goes into it, and nothing is public until you publish.

```json changeset_open
{"title": "Add the breakfast page", "reason": "The owner asked for a page about breakfast."}
```

3. Create the page. Write in the site's content language. Always send `seo.description`.

```json content_create
{
  "changeset_id": "CHANGESET_ID",
  "type": "page",
  "title": "Breakfast",
  "path": "/breakfast",
  "seo": {"description": "What is served, when, and how to ask for something different."},
  "blocks": [
    {"component": "core/text", "props": {"html": "<p>Served on the porch from 8 to 11.</p><h2>Dietary needs</h2><p>Tell us the day before.</p>"}},
    {"component": "core/cta", "props": {"title": "Coming this weekend?", "action": {"label": "Talk to us", "href": "/contact"}}}
  ]
}
```

4. Check it. The link works for 24 hours and does not change the live site.

```json changeset_preview
{"changeset_id": "CHANGESET_ID"}
```

5. Publish.

```json changeset_publish
{"changeset_id": "CHANGESET_ID"}
```

## Good to know

- One changeset per request. Put all related edits in it: they go live together and are undone together.
- The home page is the entry with `path` `/`.
- A page prints its title automatically, unless a block such as `core/hero` already has the main heading.
- To put a page in the header, use `menu_save` with the handle in `site.header_menu` (usually `principal`). The call replaces the whole menu, so send every item.
- To change part of a page, read it with `content_get` and use `content_patch_blocks`.
- Something went wrong after publishing? `changeset_revert` brings the previous version back.
- Do not invent facts such as prices, addresses or phone numbers. Leave them out and tell the owner what is missing.
