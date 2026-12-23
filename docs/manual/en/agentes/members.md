# Members and restricted pages

How to keep pages and files for signed-in people.

Members are visitors with an account on the site. They have nothing to do with the panel team. A group limits a page to some of them, with an end date if needed.

```json member_group_save
{"group": "guests", "name": "Guests"}
```

```json member_save
{"email": "paul@example.com", "name": "Paul", "groups": [{"group": "guests", "until": "2030-01-05"}]}
```

The person receives an e-mail to choose a password. Access ends by itself at the end of that day.

```json changeset_open
{"title": "Guest area"}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Guest guide", "path": "/guests", "visibility": "members", "groups": ["guests"], "blocks": [{"component": "core/text", "props": {"html": "<p>The gate code is on your booking.</p>"}}]}
```

```json content_create
{"changeset_id": "CHANGESET_ID", "type": "page", "title": "Sign in", "path": "/sign-in", "blocks": [{"component": "core/login", "props": {}}]}
```

## Rules

- `visibility: members` without `groups` opens to any member. With `groups`, being in one of them is enough.
- The title and the address of a restricted page are public: they appear on the sign-in request. Keep secrets in the blocks.
- Restricted pages stay out of listings, search, the feed and the sitemap, also for those who may open them. Link to them from a menu or a page.
- Restrict the files too: `media_update` with `visibility: members` and the same `groups`. A public image stays public even inside a restricted page. `content_create` and `content_update` warn about it in `warnings`.
- People sign up by themselves only if `members.registration` is on. Groups with `default` receive them.
- The preview never shows restricted content.
- `member_save`, `member_group_save` and `member_erase` take effect right away, without a changeset.

## Personal data

- `member_search` and `member_export` need `inbox:read`. Repeat to the owner only what was asked.
- `member_erase` cannot be undone. Use it only when the owner asks for that person. To block access, use `status: suspended`.
- Agents invite only viewers to the panel, with `user_invite`. Administrators are handled by people.
