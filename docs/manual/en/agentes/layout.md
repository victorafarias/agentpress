# Layout and styles

Sidebars, uneven grids, colors and effects of one block or one page, with no CSS written by hand.

The base theme already puts blocks in a column with good measures. Use this when the page asks for more: an app-style menu, a call that follows the reader, a band with a gradient.

```json changeset_open
{"title": "Account page"}
```

```json content_create
{
  "changeset_id": "CHANGESET_ID", "type": "page", "title": "Your account", "path": "/your-account",
  "hide_header": true, "hide_footer": true,
  "page_style": {"background": "surface", "width": "wide", "spacing": "compact"},
  "blocks": [
    {"id": "frame", "component": "core/layout", "props": {"arrangement": "sidebar-left", "sidebar": "app"}, "children": [
      {"id": "sections", "component": "core/nav", "props": {"label": "Sections of the account", "phone": "row", "items": [{"label": "Bookings", "href": "/your-account", "icon": "calendar"}, {"label": "Your data", "href": "/contact", "icon": "user"}]}},
      {"id": "content", "component": "core/group", "props": {}, "children": [
        {"id": "hello", "component": "core/text", "props": {"html": "<h2>Bookings</h2><p>Nothing booked yet.</p>"}},
        {"id": "offer", "component": "core/cta", "props": {"title": "Stay one more night", "action": {"label": "See dates", "href": "/contact"}}, "style": {"background": {"from": "#12351f", "to": "#285a41", "angle": 135}, "radius": "large", "shadow": "medium"}}
      ]}
    ]}
  ]
}
```

## Composed layouts

`core/layout` holds other blocks in `children`, and each child takes one space. To put several blocks in one space, wrap them in `core/group`.

| `arrangement` | Result |
| --- | --- |
| `sidebar-left`, `sidebar-right` | A sidebar of fixed width and the content. The sidebar is the first or the second child |
| `1-2`, `2-1`, `1-3`, `3-1`, `2-3`, `3-2`, `1-1` | Two columns, with these shares |
| `1-2-1`, `2-1-1`, `1-1-2` | Three columns |
| `feature` | The first child is large and the others stack beside it |

- `sidebar`: `plain` scrolls with the page, `sticky` stays on the screen, `app` has the full height and touches the edge.
- `gap`, `align` and `sidebar_width` adjust the measures. `stack_below` says from which screen down everything becomes one column.
- `collapsible` puts on the sidebar a button that narrows it: `icons` leaves only the icons, `hidden` leaves only the button.
- `phone_sidebar: "drawer"` hides the sidebar on phones behind a button, with the text of `drawer_button`. A link to `#` and the id of the block also opens it.
- `height: "screen"` takes at least the height of the screen.
- On phones the children stack in the same order. Put first what must be read first.
- `core/nav` makes the menu of the sidebar, from `menu` or from `items`, and marks the open page.

## Style of a block

Any block accepts `style`, beside `props`. Send only what differs from the theme.

| Option | Values |
| --- | --- |
| `background` | A color, or `{"from", "to", "angle"}` or `{"from", "to", "shape": "radial"}` |
| `background_image` | A photo behind it, only in `core/layout` and `core/group`. See below |
| `text` | A color. Leave it out: the site chooses one that can be read |
| `border`, `border_sides`, `border_color` | `none`, `thin`, `medium`, `thick`; `all` or one side; a color |
| `radius`, `shadow` | `none`, `small`, `medium`, `large` |
| `padding`, `margin_top`, `margin_bottom` | `none`, `xsmall`, `small`, `medium`, `large`, `xlarge` |
| `width` | The band of the page: `text`, `wide` or `full`, from edge to edge. Only outside other blocks |
| `min_height` | `half` or `screen`: half of the screen or all of it, at least |
| `max_width`, `content_width` | `xsmall` to `xlarge`: of the block, or of what is inside a full band |
| `align`, `text_align` | `start`, `center`, `end` |
| `position` | `sticky`, `top_bar` or `floating`. See below |
| `hide_on` | A list with `phone`, `tablet`, `desktop` |
| `tablet`, `phone` | The same options of size, space and alignment, only for that screen |

Colors are the names of the theme (`background`, `surface`, `primary`, `accent` and the others) or `#rrggbb`. Prefer the names: they follow the theme and its variants. Text without contrast is refused, with the nearest color that works.

```json content_patch_blocks
{
  "changeset_id": "CHANGESET_ID", "entry_id": "ENTRY_ID",
  "ops": [
    {"op": "set", "block": "offer", "path": "style.phone.padding", "value": "small"},
    {"op": "unset", "block": "offer", "path": "style.shadow"},
    {"op": "insert", "at": "start", "block": {"component": "core/text", "props": {"html": "<p>The reception is closed on Sunday.</p>"}, "style": {"position": "top_bar", "background": "accent"}}}
  ]
}
```

## Background photo

`background_image` puts a photo of the library behind a group or a layout, with a color over it. This is how to make an opening with text on one side and a form on the other:

`"style": {"width": "full", "min_height": "screen", "background_image": {"media": "MEDIA_ID", "overlay": {"color": {"from": "#0b3d24", "to": "#000000", "angle": 90}, "opacity": 70}, "position": "top"}}`

- `overlay.color` is a color or a gradient, and `opacity` goes from 0 to 100. A photo can be light or dark at any point, so an opacity that leaves the text unreadable is refused, with the lowest one that works.
- `position` is `center`, `top`, `bottom`, `left` or `right`. Without it, the focal point of the image is used.
- The photo is decoration, and screen readers do not announce it. Anything important it says needs to be in the text.

## Blocks held to the screen

| `position` | What it does |
| --- | --- |
| `sticky` | Stays on the screen inside its column. Only for a direct child of `core/layout` or `core/columns`, on large screens |
| `top_bar` | Stays at the top of the screen. One per page, outside any other block |
| `floating` | Stays in a corner, set with `corner`: `bottom_right`, `bottom_left` or `bottom`, or in a bar from edge to edge at the foot, `bottom_bar`. One per page, outside any other block |

- A floating block takes at most a third of the height and never covers what has the focus of the keyboard. Keep it to one sentence and one button.
- `appear: "after_first"` shows the floating block only after the first block leaves the screen. With `"hide_on": ["tablet", "desktop"]`, it becomes the fixed call of the phone.
- `backdrop_blur` blurs what passes behind a `top_bar`: `small`, `medium` or `large`. The background needs to be a single color.
- On very low screens and on paper, all three go back to their place.
- To let go on one screen, use `"phone": {"position": "normal"}`.

## Style of the page

`page_style` changes `background`, `text`, `width` (`narrow`, `normal`, `wide`), `spacing` (`compact`, `normal`, `airy`), `top_space` (`none`, `small`, `normal`, `large`, `xlarge`), the space above the content, and `header_position` (`static`, `sticky`, `fixed`), the header when the page scrolls, of one page. What is not in it follows the kind of page and then the site. It replaces the whole object, and `{}` clears it. Use it together with `theme_variant`, `hide_header`, `hide_footer` and `canvas_mode` (full screen, no margins), explained in the `theme` guide.

## Rules

- Nothing here accepts CSS, classes or addresses. If the list does not have what you need, create a component, or use the CSS of the site, in the `theme` guide, for what must hold on the whole site.
- Two or three styled blocks give rhythm. If every block has a style, none stands out.
- The owner can change these same options in the panel. Read the page with `content_get` before editing, and keep what is there.
