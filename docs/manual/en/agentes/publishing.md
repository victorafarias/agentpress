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

## What does not need a changeset

`settings_update`, `tracking_save`, `term_save`, `redirect_save` and `media_update` take effect right away.
