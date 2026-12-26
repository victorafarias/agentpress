# Redirects

Taking whoever opens one address to another, the same for everyone or by device.

It takes effect right away, without a changeset. When `content_update` changes the address of a page, the redirect of the old one is already created.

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

## Checking

```json redirect_list
{"from": "/download"}
```

`problems` says what is wrong: a target that no longer exists, a loop or a device left without a page. `site_diagnose` has the same list for the whole site.

## Rules

- A redirect by device is always temporary (302). A permanent one would stay in the browser even after it changed.
- `redirect_save` replaces the whole redirect of that address, rules included. Read it with `redirect_list` before changing it.
- Empty `to` with no `rules` deletes it.
- Point straight to the final address. One that leads to another delays the visit.
