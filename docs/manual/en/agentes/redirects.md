# Redirects

Taking whoever opens one address to another, the same for everyone or by device.

It is live right away or, with `changeset_id`, when the changeset is published. When `content_update` changes the address of a page, the redirect of the old one is already created.

```json redirect_save
{"from": "/old-offer", "to": "/offers"}
```

## By device

Rules are read in order, and the first that fits wins. Whoever fits none goes to `to`.

```json redirect_save
{
  "from": "/download", "to": "/app",
  "rules": [
    {"match": {"device": "android"}, "to": "https://play.google.com/store/apps/details?id=com.example.app"},
    {"match": {"device": "ios"}, "to": "https://apps.apple.com/app/id000000000"}
  ]
}
```

Without `to`, whoever fits no rule sees the page published at `from` itself:

```json redirect_save
{"from": "/install", "rules": [{"match": {"device": "mobile"}, "to": "/app"}]}
```

| `device` | Who |
| --- | --- |
| `android` | Phone or tablet with Android |
| `ios` | iPhone, iPod and an iPad that says it is an iPad |
| `mobile` | Any phone or tablet recognized, both above included |
| `desktop` | Everyone else. A recent iPad says it is a Mac and lands here |

## The parameters of the address

`utm_source`, `gclid`, `fbclid` and the others go along to the target, with or without rules. If the target already has a parameter of the same name, the one of the target stays. `preserve_query: false` turns it off. Redirects created before this option existed still do not take the parameters, until they are saved again.

## One parameter inside another

Some targets only read a parameter with a name of their own. Google Play hands the app what comes in `referrer`, with its content encoded. `param_map` builds that text with what the visit brought:

```json redirect_save
{"from": "/install-android", "to": "https://play.google.com/store/apps/details?id=com.example.app", "param_map": {"referrer": "oppref={oppref}"}}
```

Whoever opens `/install-android?oppref=XYZ` goes to the address of the store with `&referrer=oppref%3DXYZ` at the end. The encoding is automatic. If the visit did not bring one of the values, the parameter does not go. The block `core/redirect` accepts the same `param_map`.

## With a page in between

When the person needs to read something before leaving, use the block `core/redirect` on a page. It counts the seconds, goes by itself and shows a button to go now and another to stay.

```json changeset_open
{"title": "Page after the sign-up"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "Account created", "path": "/account-created",
  "hide_header": true, "hide_footer": true, "seo": {"title": "Account created", "title_exact": true, "noindex": true},
  "blocks": [{"component": "core/redirect", "props": {"to": "https://app.example.com/start", "title": "Account created", "text": "We are opening the app for you.", "button": "Open the app", "delay": 5, "keep_campaign": true, "keep_params": ["oppref"]}}]
}
```

- `to` is written by you and never comes from the address of the visit, so nobody can use the page to send people somewhere else.
- `keep_campaign` takes `utm_*`, `gclid` and the like. `keep_params` takes only the names in the list. If the target already has a parameter of the same name, the one of the target stays.
- Parameters may carry personal data. Pass on only what the target needs.
- `automatic: false` leaves only the button. `delay: 0` goes at once. Without JavaScript, the button always works, but it does not take the parameters, and only `delay: 0` goes by itself.
- `replace: true` takes the page out of the history: the back button leads to whoever sent the person here, and not to the redirect again. A redirect of `redirect_save` never enters the history and does not need it.
- The preview does not leave the page, so the owner can read it.

## Checking

```json redirect_list
{"from": "/download"}
```

`problems` says what is wrong: a target that no longer exists, a loop or a device left without a page. `site_diagnose` has the same list for the whole site. The search, `/sitemap.xml`, `/robots.txt`, `/feed.xml` and the panel belong to the system and are valid targets.

## Rules

- A redirect by device is always temporary (302). A permanent one would stay in the browser even after it changed.
- `redirect_save` replaces the whole redirect of that address, rules included. Read it with `redirect_list` before changing it.
- Empty `to` with no `rules` deletes it.
- Point straight to the final address. One that leads to another delays the visit.
