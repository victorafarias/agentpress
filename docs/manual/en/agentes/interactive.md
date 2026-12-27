# Interactive blocks and campaign

Texts that follow the address, windows, theme switch, moving band, chat demonstration and campaign in links.

Everything here is native: the behavior comes from the system, and the page still has no scripts of yours. Without JavaScript, each block shows a still version that makes sense.

```json changeset_open
{"title": "Landing page"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "Start here", "path": "/start-here", "hide_header": true, "hide_footer": true,
  "blocks": [
    {"id": "opening", "component": "core/hero", "props": {"title": "Study at your pace", "text": "Ten minutes a day.", "layout": "plain", "action": {"label": "Create account", "href": "#sign-up"}},
      "by_param": {"param": "a", "cases": {"history": {"title": "Understand history"}, "music": {"title": "Learn to listen", "text": "One piece a day."}}}},
    {"id": "chat", "component": "core/chat-demo", "props": {"label": "Your question", "answer": "<p>Good question. With an account, the answer is made for you.</p>", "invite_title": "Keep talking", "action": {"label": "Create account", "href": "#sign-up"}, "note": "Demonstration: the answer on this page is always the same."}},
    {"id": "topics", "component": "core/cards", "keep_campaign": true, "props": {"title": "What you will find", "layout": "marquee", "speed": "slow", "items": [{"title": "Classes", "link": {"label": "See", "href": "https://app.example.com/classes"}}, {"title": "Texts"}, {"title": "Groups", "badge": "Coming soon"}]}},
    {"id": "sign-up", "component": "core/dialog", "props": {"title": "Create your account", "kind": "modal"}, "children": [{"component": "core/text", "props": {"html": "<p>It takes a minute.</p>"}}]},
    {"id": "call", "component": "core/text", "props": {"html": "<p><a href=\"#sign-up\">Create account</a></p>"}, "style": {"position": "floating", "corner": "bottom_bar", "appear": "after_first", "hide_on": ["tablet", "desktop"], "background": "primary"}}
  ]
}
```

## Texts that follow the address

`by_param` changes fields of a block according to a parameter. With the page above, `/start-here?a=music` shows another title and another text.

- `props` is what everyone sees without the parameter, or with a value out of the list. Search engines see it too.
- In each case, send only the fields that change. Up to 12 cases per block.
- The value can also come from the `redirect_state` of a form, in the `forms` guide.
- All the texts are in the HTML of the page. Do not put in them a price or an offer that only some people may know.
- It does not work in blocks that hold others nor in `core/redirect`.

```json content_patch_blocks
{"changeset_id": "CHANGESET_ID", "entry_id": "ENTRY_ID", "ops": [{"op": "set", "block": "opening", "path": "by_param.cases.music.title", "value": "Listen better"}]}
```

## Windows and drawers

`core/dialog` holds other blocks and stays closed until someone follows a link to `#` and its id, from any block. `kind` is `modal`, `drawer-left` or `drawer-right`. The focus of the keyboard stays inside, Escape closes it, and the previous place comes back. For a menu that becomes a drawer on phones, use `phone_sidebar` of `core/layout`, in the `layout` guide.

## Moving band

`"layout": "marquee"` in `core/cards` makes the cards move without stopping, with `speed` `slow`, `normal` or `fast`. It stops with the mouse over it, with the focus inside and in a box the person ticks. Whoever asks for less motion on the device sees the cards still.

## Chat demonstration

`core/chat-demo` shows the question the person types and the answer you wrote, always the same, with an invitation at the end. It calls no artificial intelligence and does not send what was typed. Say on the page that it is a demonstration. With `question_param`, the question goes along in the address of the button, if the person presses it.

## Campaign in outgoing links

The parameters the visit arrived with (`utm_*`, `gclid`, `fbclid`, `ttclid` and the like) can go along in links to other sites, in two ways:

- `keep_campaign: true` in a block: its links to other sites take the parameters.
- On every page, for the domains the owner lists in **People**, **Messages**, **Campaign in outgoing links**. Only those also get attribution cookies, and only the owner changes the list and the cookies. `links.campaign_params`, in `settings_update`, adds other parameter names.

What the link already defines is never replaced. With the cookie notice on, the cookies and the memory from one page to the next wait for the marketing consent. Without JavaScript, the link goes as it was written.
