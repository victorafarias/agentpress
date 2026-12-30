# Connect an agent

Give an AI agent the site address and only the permissions it needs.

## From the panel

1. Open **Agents** and use **Connect agent**.
2. Choose the **Profile**.
3. Use **Create access**. The screen shows the address, the token and the configuration ready to copy. The token appears only once.
4. Paste the configuration into your program. The screen tells you when the agent connects.

| Profile | What it can do |
| --- | --- |
| **Reader** | Reads content and metrics. Good for reports |
| **Editor** | Writes and publishes pages, posts, menus and images |
| **Builder** | The same, plus design, forms and settings. The one to choose for building a site |
| **Developer** | The same, plus PHP plugins. Requires two-step verification and lasts 30 days at most |
| **Choose permissions** | You tick them one by one. This is how you give access to messages, people, backups and updates. Messages and people cannot go to the same agent as code or site settings: use one agent for each job |

The address is always the site's, ending in `/mcp`.

## If the program opens an authorization window

Claude, ChatGPT and other programs ask only for the address. Enter `https://exemplo.com.br/mcp`: it brings you to the panel, shows what is being asked and waits for your **Allow**. There is no token to copy.

Check the program's name and the permissions before allowing. If you did not start the connection, refuse.

## Claude Code

```text
claude mcp add --transport http my-site https://exemplo.com.br/mcp --header "Authorization: Bearer agp_SEU_TOKEN"
```

## Codex

In the `config.toml` file:

```toml
[mcp_servers.my-site]
url = "https://exemplo.com.br/mcp"
http_headers = { Authorization = "Bearer agp_SEU_TOKEN" }
```

## Other programs

```json
{ "mcpServers": { "my-site": { "type": "http", "url": "https://exemplo.com.br/mcp", "headers": { "Authorization": "Bearer agp_SEU_TOKEN" } } } }
```

## Check without an agent

This command shows whether the server accepts the token. The right answer has `protocolVersion`:

```sh
curl -s https://exemplo.com.br/mcp \
  -H "Authorization: Bearer agp_SEU_TOKEN" \
  -H "Content-Type: application/json" \
  -H "Accept: application/json, text/event-stream" \
  -d '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"test","version":"1"}}}'
```

If you get `invalid_token`, the token is wrong, expired or was made for another address. If you get a page from the server, see [Solve problems](troubleshooting.md).

## The first request

> Look at the site and create the home page of a guesthouse with four rooms.

The agent starts by reading the site. What it changes in pages, posts, menus and design goes into a package, appears in **History** with the reason and can be undone. Settings, tracking, categories, redirects and image details can go into the package too, and then you see them in the preview and undo them together: ask the agent for that. Outside a package they change right away, do not appear in **History** and cannot be undone there. Members always change right away.

## Good to know

- One access per program or person. That way the history tells you who did what, and you revoke one without touching the others.
- The token is only valid for the address that created it. If the site changes domain, create new accesses.
- In **Agents**, open the agent to see recent use, create another token or **Revoke agent**.
