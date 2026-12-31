# Plugin API 1.2

Everything a plugin can use from the system. This page is generated from the code.

The classes are in `AgentPress\Plugin`. The walkthrough, with a complete plugin, is in the guide `plugins`. To see the plugins of the site:

```json plugin_list
{}
```

## Registration

### Plugin

What `plugin.php` returns.

- `register(Registry $r): void`: Say here what the plugin offers. It runs on every page: do not query the database or other systems in this method.

### Registry

A handler is a closure or `[ClassName::class, 'method']`. Its parameters are filled by type (`Site`, `Request`, `array` with the data) or by name (parts of the address, arguments of the tool). The constructor of the class may ask for `Site`.

- `$r->component(string $name, Closure|array $data, bool $live = false): void`: Data for the block `components/<name>`. It gets the fields of the block in an `array` and returns what the template reads in `data`. With `live: true` the page is not cached; without it, call `$site->refreshPages()` when the data changes.
- `$r->job(string $name, Closure|array $handler): void`: Work requested with `$site->jobs->push()`.
- `$r->on(string $event, Closure|array $handler): void`: Listens to an event. It runs in the queue, after the visitor got the answer. If it throws an exception, it is tried up to three times.
- `$r->route(string $method, string $path, Closure|array $handler, bool $crossSite = false): void`: Public address. Variable parts go in braces: `/bookings/{id}`. Return a `Response`. Posts from other sites are refused unless `crossSite: true` (notices from other systems, which you must verify).
- `$r->schedule(string $name, int $everyMinutes, Closure|array $handler): void`: Repeated task, every 10 minutes at the least. The exact time is not guaranteed.
- `$r->tool(Tool $tool): void`: Tool for agents. List its name in `tools`, in plugin.json, too.

## The system, in `$site`

### Site

Handed ready to any handler with a `Site $site` parameter.

- `$site->content: Content`: Published content.
- `$site->db: Database`: Tables of the plugin.
- `$site->files: Files`: Private files.
- `$site->goals: Goals`: Goals.
- `$site->http: Http`: Calls to other systems.
- `$site->jobs: Jobs`: Work for later.
- `$site->log: Log`: Debug log.
- `$site->mail: Mail`: E-mail.
- `$site->settings: Settings`: Settings of the plugin.
- `$site->asset(string $file): string`: Address of a file in `assets/`, such as `assets/photo.webp`.
- `$site->locale(): string`: Language of the site, such as `en`.
- `$site->name(): string`: Name of the site.
- `$site->now(): DateTimeImmutable`: Now, in UTC. Store dates in UTC.
- `$site->path(string $path = '/'): string`: Address within the site, for HTML built in PHP. In templates, use `link()`.
- `$site->refreshPages(): void`: Rebuilds the cached pages that show blocks of this plugin.
- `$site->timezone(): string`: Time zone of the site, such as `America/Sao_Paulo`.
- `$site->today(): string`: Today in the time zone of the site, such as `2026-05-31`.
- `$site->tooMany(string $what, string $who, int $max, int $seconds): bool`: Counts one attempt and says whether `$who` went over `$max` in `$seconds`. Use it in every route that writes.
- `$site->url(string $path = '/'): string`: Full address, for e-mails and other systems.

### Database

Only the tables declared in `tables`, written in braces: `SELECT * FROM {bookings} WHERE id = ?`. Values always go in `$params`, never inside the SQL.

- `$site->db->exec(string $sql, array $params = []): int`: INSERT, UPDATE or DELETE. Returns how many rows changed.
- `$site->db->insert(string $table, array $values): int`: Writes a row and returns its number. Table name without braces.
- `$site->db->int(string $sql, array $params = []): int`: The first column of the first row, as an integer. Good for COUNT(*).
- `$site->db->lock(string $name, Closure $fn, int $waitSeconds = 5): mixed`: One person at a time. Use it to check availability and write, so two people cannot get the same place.
- `$site->db->row(string $sql, array $params = []): ?array`: The first row, or null.
- `$site->db->rows(string $sql, array $params = []): array`: All rows.
- `$site->db->transaction(Closure $fn): mixed`: All or nothing. Undone if anything throws.
- `$site->db->update(string $table, array $values, array $where): int`: Changes the rows where the columns in `$where` have those values.
- `$site->db->value(string $sql, array $params = []): mixed`: The first column of the first row.

### Settings

Values of `settings`, in plugin.json. The owner fills them in the panel; an agent, with `plugin_configure`.

- `$site->settings->get(string $name): mixed`: The value in its declared type: text, number, true or false.
- `$site->settings->text(string $name): string`: The value as text.

### Http

HTTPS only, and only the domains in `external_hosts` or in a setting of type `url`. A network failure does not throw: check `ok()`. In a route the visitor waits; prefer a job.

- `$site->http->get(string $url, array $headers = [], int $timeout = 10): HttpResponse`: Fetches an address.
- `$site->http->post(string $url, array|string $data, array $headers = [], int $timeout = 10): HttpResponse`: Sends. An `array` goes as JSON; a text goes as it is.
- `$site->http->request(string $method, string $url, array $headers = [], string $body = '', int $timeout = 10): HttpResponse`: Any method.

### HttpResponse

What the other system answered.

- `$answer->body: string`: Text received. It comes from outside: check it before use.
- `$answer->error: string`: Reason, when there was no answer.
- `$answer->status: int`: HTTP status; `0` if there was no answer.
- `$answer->json(): array`: The body as an `array`; empty if it is not JSON.
- `$answer->ok(): bool`: True from 200 to 299.

### Mail

Plain text, through the queue of the site.

- `$site->mail->owner(string $subject, string $text, string $replyTo = ''): bool`: To the owner of the site.
- `$site->mail->send(string $to, string $subject, string $text, string $replyTo = ''): bool`: Returns false if the address is not valid or the limit is over.

### Jobs

Work for after the answer.

- `$site->jobs->push(string $name, array $data = [], int $delaySeconds = 0): void`: Queues the work registered with `job()`. `$delaySeconds` postpones it.

### Goals

Counts something that happened in the site analytics.

- `$site->goals->reach(string $event, ?float $value = null): void`: It becomes a goal with `goal_save`, kind `event`, `match` `<plugin>:<event>`. Call it in the route, while the visitor waits.

### Content

Read only, and only what is public. Each item has `id`, `type`, `title`, `path`, `url` and `fields`.

- `$site->content->entry(string $id): ?array`: One entry by `id`, or null.
- `$site->content->find(string $type, int $limit = 50, array $filters = []): array`: Entries of a type. `$filters` compares fields: `['capacity' => 4]`.

### Files

Files the browser cannot reach. Lowercase names, with up to two folders: `invoices/2026.pdf`. The code folder is read-only.

- `$site->files->delete(string $name): void`: Deletes.
- `$site->files->get(string $name): ?string`: The content, or null.
- `$site->files->list(string $folder = ''): array`: Names of the files in a folder.
- `$site->files->put(string $name, string $content): void`: Writes or replaces. Up to 10 MB.

### Log

Kept in the files of the site. Do not write visitor data in it.

- `$site->log->error(string $message, array $context = []): void`: Notes a problem the plugin worked around.
- `$site->log->info(string $message, array $context = []): void`: Takes a note.

## Requests and responses

### Request

The request that reached the route.

- `$request->method: string`: `GET`, `POST` and others.
- `$request->params: array`: The variable parts of the address.
- `$request->path: string`: The address, without what comes after `?`.
- `$request->body(): string`: The body as it arrived. Use it to verify signatures.
- `$request->data(): array`: All fields.
- `$request->header(string $name): string`: One header, or empty text.
- `$request->input(string $name, string $default = ''): string`: One field of the form or the JSON, trimmed.
- `$request->ip(): string`: Network address of the visitor. Meant for `tooMany()`; do not store it.
- `$request->member(): ?array`: Who is signed in as a member (`id`, `name`, `email`, `groups`), or null.
- `$request->query(string $name, string $default = ''): string`: One value after `?`, trimmed.
- `$request->wantsJson(): bool`: True if the caller expects JSON.

### Response

What the route returns.

- `$response->body: string`: The body.
- `$response->headers: array`: The headers.
- `$response->status: int`: HTTP status.
- `$response->title: ?string`: The title, in answers from `page()`.
- `Response::download(string $content, string $name, string $type = 'application/octet-stream'): self`: A file to download.
- `Response::form(Request $request, bool $ok, string $message, array $errors = [], string $redirect = ''): self`: Answer to a form. Whoever sent it through the script of the site gets JSON and sees the errors by the fields; the others see a page. `$errors` is `['field' => 'message']`.
- `$response->header(string $name, string $value): self`: The same answer with one more header. Cookies and security headers belong to the system.
- `Response::json(mixed $data, int $status = 200): self`: JSON.
- `Response::page(string $title, string $html, int $status = 200): self`: A page with the look of the site: its layout, theme, site CSS, header and cookie button. `$html` goes in as it is: pass everything from outside through `htmlspecialchars()`.
- `Response::redirect(string $to): self`: Takes the visitor to another address.
- `Response::text(string $text, int $status = 200, string $type = 'text/plain'): self`: Plain text, or another type, such as `text/calendar`.

## Tools for agents

### Tool

The agent sees `<plugin>_<name>` and needs the permission `plugin:<plugin>`, which only a person grants.

- `new Tool(string $name, string $description, array $input, Closure|array $handler, bool $write = false, bool $visitorData = true)`: `$input` is the JSON Schema of the arguments, such as `['properties' => ['day' => ['type' => 'string']], 'required' => ['day']]`. The handler returns an `array`. Set `write: true` if it changes something. Use `visitorData: false` only if the answer never carries text written by visitors.

## Events

### Events

The data arrives in an `array`.

- `Events::CHANGESET_PUBLISHED (changeset.published)`: A changeset was published: `changeset_id`, `title` and `items`, each with `kind`, `id`, `handle`, `title`, `path` and `operation`.
- `Events::FORM_SUBMITTED (form.submitted)`: A form of the site arrived and is not spam: `form`, `submission_id`, `page`, `fields` (name and value) and `labels`.
- `Events::MEMBER_CONFIRMED (member.confirmed)`: Someone confirmed their membership: `member_id`, `name` and `email`.
- `Events::PERSON_ERASED (person.erased)`: Someone asked for their data to be deleted: `email`. Delete or anonymize what the plugin keeps under that address.

## Errors

### PluginError

Throw it to refuse a request. The message is shown to the person and does not count as a failure of the plugin.

- `$e->status: int`: HTTP status of the answer.
- `new PluginError(string $message, int $status = 422)`: For example, `throw new PluginError('Choose another date.')`.

### DatabaseError

Database error.

- `$e->duplicate: bool`: True when the row already existed in a unique key.

## plugin.json

| Field | Type | Use |
| --- | --- | --- |
| `name` | string, required | Name shown in the panel. |
| `version` | string, required | Three numbers, such as `1.0.0`. The system adds `+2`, `+3` each time the same version is written again. |
| `api` | string, required | Version of the API it was written for: `1.1`. A plugin for `1.0` keeps working. The `preferences` category needs `1.1`. |
| `description` | string | One sentence about what it does. |
| `tables` | list of string, up to 20 | Its own tables, without prefix. Create them in `migrations/001_name.sql`. |
| `external_hosts` | list of string, up to 30 | Domains the PHP code calls with `$site->http`, such as `api.example.com`. |
| `settings` | list of object, up to 30 | Values the owner fills in the panel. |
| `settings[].name` | string, required | Name used in `$site->settings`. |
| `settings[].label` | string, required | Label of the field in the panel. |
| `settings[].type` | `text`, `long_text`, `number`, `boolean`, `choice`, `url`, `email`, `secret`, required | `secret` is stored encrypted and never shown again. |
| `settings[].default` | any | Value until someone changes it. Never put a secret here. |
| `settings[].options` | list of string, up to 40 | Options for type `choice`. |
| `settings[].help` | string | Short explanation under the field. |
| `scripts` | list of object, up to 20 | JavaScript of the plugin on the pages of the site. |
| `scripts[].file` | string | A `.js` file in `assets/`. |
| `scripts[].src` | string | Instead of `file`: address of an external script. |
| `scripts[].category` | `necessary`, `statistics`, `marketing`, `preferences`, required | `necessary` only for what the page needs to work and that collects nothing. The others load only for people who accepted the category. |
| `scripts[].on` | string | `all`, or `component:<name>` to load only where that block appears. |
| `scripts[].events` | list of string, up to 40 | The names it passes to `window.agentpress.track()`. `component_get` shows which services receive each one. Needs `"api": "1.2"`. |
| `origins` | object | Outside addresses the scripts use in the browser. Anything missing here is blocked. |
| `origins.script` | list of string, up to 20 | Other scripts it loads. |
| `origins.connect` | list of string, up to 20 | Addresses it calls with `fetch`. |
| `origins.frame` | list of string, up to 20 | Frames. |
| `origins.image` | list of string, up to 20 | Images. |
| `origins.style` | list of string, up to 20 | Style sheets. |
| `origins.font` | list of string, up to 20 | Fonts. |
| `cookies` | list of object, up to 30 | Cookies and other data the scripts keep in the browser. The owner sees them in the panel. The system erases the cookies of a category when the visitor refuses it or withdraws consent. |
| `cookies[].name` | string, required | Name of the cookie. |
| `cookies[].category` | `necessary`, `statistics`, `marketing`, `preferences`, required | The same as the script that writes it. |
| `cookies[].purpose` | string, required | What it is for, in the language of the site. |
| `cookies[].days` | integer, required | How many days it stays. `0`: until the browser closes. |
| `tools` | list of string, up to 30 | Names of the tools registered in plugin.php. |
| `rehearse` | list of object, up to 20 | What to try before activation, on copies of the tables and with nothing leaving the server. Each item has one of `route`, `event`, `job`, `schedule` or `tool`. |
| `rehearse[].route` | string | Method and address: `POST /bookings`. |
| `rehearse[].event` | string | An event, such as `form.submitted`. |
| `rehearse[].job` | string | Work registered with `job()`. |
| `rehearse[].schedule` | string | A repeated task. |
| `rehearse[].tool` | string | A tool, without the plugin name in front. |
| `rehearse[].data` | object | Form fields, data of the event or job, or arguments of the tool. |
| `rehearse[].json` | boolean | Sends `data` as JSON. |
| `rehearse[].expect` | object | What must happen. |
| `rehearse[].expect.status` | integer | Expected HTTP status. |
| `rehearse[].expect.contains` | string | Text that must appear in the answer or in what the plugin would do (e-mail, call). It must hold with the real data of the site. |

## Limits

- Time for each call: route 20 s, block 8 s, tool and event 30 s, job 45 s.
- Code: up to 200 files and 5 MB per version.
- E-mail: 200 per hour for each plugin. Request to a route: up to 5 MB.
- A plugin that fails is taken down or goes back to the previous version by itself.
