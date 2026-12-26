# Blocks

How to build and edit the body of a page.

A page body is a list of blocks. Each block has a `component`, its `props` and an `id`. It can also have a `style`, explained in the `layout` guide, and `by_param` and `keep_campaign`, in the `interactive` guide.

- `component_list` shows what exists. `component_get` shows the fields and a working example.
- `core/group`, `core/columns`, `core/layout` and `core/dialog` hold other blocks in `children`. In `core/columns`, each child is one column of the same width. `core/layout` makes sidebars and uneven grids.
- `core/nav` lists links with icons, and `core/icon` shows one icon. `icon_list` has the names. To add an icon to the site, see the `media` guide.
- `core/dialog` is a window that opens from a link, `core/theme-toggle` switches light and dark, and `core/chat-demo` shows a demonstration of a chat. See the `interactive` guide.
- An item of `core/pricing` or `core/cards` accepts `badge`, a short seal such as "Recommended" or "Coming soon". An item of `core/testimonials` accepts `rating`, from 0.5 to 5 stars. Use only the rating the person really gave.
- `core/redirect` takes the person to another page after some seconds. See the `redirects` guide.
- `core/listing` lists entries of a type and updates itself. Use it for rooms, posts and products. Use `core/cards` only for items that are not entries.

```json changeset_open
{"title": "Blocks example"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "Our house", "path": "/our-house",
  "blocks": [
    {"id": "opening", "component": "core/hero", "props": {"title": "A house from 1948", "layout": "plain"}},
    {"id": "story", "component": "core/group", "props": {"background": "surface"}, "children": [
      {"id": "text", "component": "core/text", "props": {"html": "<p>Rebuilt with wood from old barns.</p>"}}
    ]},
    {"id": "news", "component": "core/listing", "props": {"type": "post", "title": "Latest", "limit": 3}}
  ]
}
```

Edit parts by block id. All operations apply, or none does.

```json content_patch_blocks
{
  "changeset_id": "CHANGESET_ID", "entry_id": "ENTRY_ID",
  "ops": [
    {"op": "set", "block": "opening", "path": "props.title", "value": "The house"},
    {"op": "insert", "block": {"component": "core/text", "props": {"html": "<p>Open all year.</p>"}}, "after": "text"},
    {"op": "move", "block": "news", "before": "story"}
  ]
}
```

## Operations

| Operation | Fields |
| --- | --- |
| `set` | `block`, `path` (starts with `props.`, `style.` or `by_param.`, or is `keep_campaign`; list positions are numbers: `props.items.0.title`), `value` |
| `unset` | `block`, `path` |
| `insert` | `block` (the new one) and `after`, `before` or `into` with an id. Without a position it goes to the end; `"at": "start"` puts it first |
| `move` | `block` and a position |
| `replace` | `block`, `with` (the new block; the id is kept) |
| `remove` | `block` |

Text fields accept basic HTML: `p`, `h2` to `h4`, lists, links, `strong`, `em`, `blockquote` and tables. Anything else is removed.
