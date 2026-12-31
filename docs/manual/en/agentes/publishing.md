# Publishing

Changesets, preview, schedule and undo.

A changeset groups edits. Everything in it goes live at once, or nothing does.

```json changeset_open
{"title": "Winter hours", "reason": "Breakfast starts later from June to August."}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "post", "title": "Winter hours", "fields": {"summary": "Breakfast from 9."}, "blocks": [{"component": "core/text", "props": {"html": "<p>From June to August, breakfast starts at 9.</p>"}}]}
```

See what is in it:

```json changeset_get
{"changeset_id": "CHANGESET_ID"}
```

The answer is a summary: each change brings a piece of the text around the first difference. In CSS and templates, `line` says the line. `more_changes` counts the changes that did not fit. To review one item in full:

```json changeset_get
{"changeset_id": "CHANGESET_ID", "item": "ENTRY_ID", "full": true}
```

- `item` is the `entry_id`, the `revision` or the `handle` that shows in the summary. A template and a component can have the same name: use `template:page`.
- With `full`, the values come whole, the ones of a new item included. CSS, templates and long texts come in `diff`, in the format of `patch`: applied to the text before, it gives the text after.

`changeset_preview` gives an address to see the changeset before publishing. Only who opens it sees the change: the page of the preview goes into no cache, not the one of the site, nor of the browser, nor of a CDN. Visitors keep getting what is live.

Publish later, in the site time zone:

```json changeset_publish
{"changeset_id": "CHANGESET_ID", "publish_at": "2099-06-01T08:00"}
```

An empty `publish_at` cancels the schedule:

```json changeset_publish
{"changeset_id": "CHANGESET_ID", "publish_at": ""}
```

```json changeset_publish
{"changeset_id": "CHANGESET_ID"}
```

Undo:

```json changeset_revert
{"changeset_id": "CHANGESET_ID", "reason": "Wrong date."}
```

## When someone else changed the same item

`changeset_publish` answers `revision_conflict` and publishes nothing. Read the current version with `content_get`, open a new changeset and redo your edit there. Never publish over a newer version without reading it.

## Settings, tracking, redirects, terms and media

`settings_update`, `tracking_save`, `redirect_save`, `term_save` and `media_update` accept `changeset_id`. With it, the change waits for publishing and is undone together with the changeset. Without it, the change is live right away. The answer says which of the two happened, in `live` and `note`.

```json changeset_open
{"title": "New phone", "reason": "The phone of the house changed."}
```

```json settings_update
{"changeset_id": "CHANGESET_ID", "settings": {"seo.organization": {"phone": "+55 54 3333-0000"}}}
```

```json redirect_save
{"changeset_id": "CHANGESET_ID", "from": "/old-contact", "to": "/"}
```

```json changeset_get
{"changeset_id": "CHANGESET_ID"}
```

- `changeset_get` shows each value before and after.
- The preview uses the values of the changeset and lists, in the bar at the bottom, what the page does not show. Tracking sends nothing there: the services and events are in the HTML, under `data-ap-tracking-previa`. If the changeset changes the cookie notice, it shows, and the choice made there is not kept.
- Who can open a file (`visibility` and `groups`) only changes on publishing.
- A term created in the changeset already works for the items of the same changeset.
- If someone changes the same value straight on the site before publishing, `changeset_publish` answers `live_value_changed` and nothing goes in. Read the new value, open another changeset and redo the change.
- Publishing or reverting a changeset with settings, tracking or redirects also asks for the `settings:write` permission.
- Without a changeset, `changeset_revert` does not undo it: to go back, send the old value.
- `member_save`, `member_group_save` and `member_erase` are always live right away.
