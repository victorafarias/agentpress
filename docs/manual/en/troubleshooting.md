# Solve problems

Look for what you are seeing.

Start with **System**: the **Status** part says what needs attention. An agent does the same with `site_diagnose`.

## I cannot get into the panel

**Forgot password** sends a link by e-mail. If the site does not send e-mails:

1. In the `agentpress-dados` folder, create a file called `RECUPERAR` with the account's e-mail inside.
2. Open `/painel/esqueci` in the browser.
3. Open the file again: its content became a link. It works for one hour and only once.

Without the phone used for two-step verification, use one of the **Recovery codes**. Without the codes too, follow the three steps above: the link from the file turns verification off.

## The panel says "Secure connection required"

Turn on the free certificate in the hosting panel and open the address with `https://`.

## A page with an error code appeared

The code locates the record in `agentpress-dados/storage/logs`, in the day's file. Search for it and show the passage to your agent or to whoever looks after the hosting. Passwords and tokens do not appear there.

## The agent does not connect

| What it gets | What it is |
| --- | --- |
| `invalid_token` | A token that is wrong, expired, revoked or made for another address. Create another in **Agents** |
| `authorization_required` | The program did not send the token, or the server removed the `Authorization` header. Ask the hosting to pass it on to PHP. Meanwhile, send the token in the `X-AgentPress-Token` header |
| A 403 page from the server | The hosting's firewall blocked it. See below |
| `agents_paused` | Agents are paused. Use **Resume agents** |
| A 404 page | The address must end in `/mcp`. On nginx, the configuration from [Install](install.md) is missing |

### The hosting's firewall

Some firewalls mistake text containing code for an attack. Ask the hosting for an exception for the `/mcp` address only. On servers with ModSecurity, the rule is:

```apache
SecRule REQUEST_URI "@rx ^/mcp(?:$|\?)" "id:1000100,phase:1,pass,nolog,ctl:ruleEngine=Off"
```

AgentPress checks every call to that address: token, permission, format and usage limit.

## Scheduled posts or e-mails are late

**Hosting scheduler** needing attention means the command did not run in the last hour. Check that the PHP path is the one for the version shown under the command. On many hostings the `php` command points to an old version, and the right one has a name like `/usr/bin/php8.3`.

## E-mails do not arrive

In **System**, use **Save and send a test**. The cause appears on the screen and in **Failed tasks**. If the test goes out and does not arrive, look in the spam folder and use an SMTP server with a sender from your own domain.

If the cause says the hosting refused the mail() function, only SMTP solves it. Create a mailbox in the hosting panel and fill in its server, port, address and password in **System**. On Hostinger, the server is `smtp.hostinger.com` and the port is 465.

Once the cause is solved, go back to **Failed tasks**: **Send again** puts the e-mail back in the queue, and **Dismiss** gives up on it and clears the warning. An old password link may have expired; in that case, dismiss it and ask for another.

## The site broke after a change

- Content or design: **History**, **Undo**.
- A plugin: **Plugins**, **Turn off all plugins**. Without the panel, create an empty file called `SAFE_MODE` in the `agentpress-dados` folder, and delete it once solved.
- An update: the previous version comes back by itself within a few visits. The reason is in **System**.
- None of that worked: [restore in the same place](backup.md).

## "The site is under maintenance"

The system could not reach the database. It is almost always temporary. If the database password changed, correct it in `agentpress-dados/config.php`.

## The update or the backup does not move

Both run in the background. Without the scheduler, they only advance with each visit. If they are in **Failed tasks**, the cause is next to them.
