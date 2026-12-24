# Ask for plugins

What changes when the agent writes code, and what to check before and after.

A plugin gives the site a new behaviour: taking bookings, working out a price, telling another system. Pages, design and forms do not need a plugin.

## Before

1. Understand the risk: whoever uses an access with the code permission controls the whole server, including the other sites in the same account. Give it only to an agent you trust, and prefer a hosting account just for this site.
2. Turn on **Two-step verification** in **Your account**.
3. Create an access with the **Developer** profile. The system does not let you combine code with messages or people in the same access: a malicious message in a form could give orders to the agent that installs plugins.
4. Have a recent [backup](backup.md).

## The request

Say what should happen, for whom, and what must not happen. An example:

> I want to receive booking requests: room, arrival, departure and e-mail. There can never be two confirmed bookings for the same room on the same dates. I want to confirm each one through a link in the e-mail.

The agent writes, the system checks the code and rehearses the version on copies of the tables, without sending e-mails. Only then does it go live.

## What the system does by itself

- For 24 hours the version is **Live, on probation**. Any failure brings the previous one back. If there is no previous one, the plugin is turned off.
- If the hosting does not let the site call itself, there is no rehearsal. Probation lasts 72 hours and is stricter.
- The panel does not load plugins: it opens even with a broken plugin.

This protects against mistakes. It does not protect against code written in bad faith.

## What to check

In **Plugins**, open the plugin:

- **What it says it uses** lists tables, cookies and other systems it calls. If one looks odd, ask the agent.
- **Settings** keeps keys and passwords of other systems, encrypted. Never give a password to the agent in the conversation.
- **Incidents** shows what failed. The agent sees the same list and can fix it.
- **See code** opens the files, read only.

## Going back

- **Turn off** takes the plugin off the site. Its data is kept.
- To go back to an earlier version, use the button next to **Versions**.
- **Turn off all plugins** is for when something is wrong and the cause is not clear. Without the panel, create an empty file called `SAFE_MODE` in the `agentpress-dados` folder.

The details for whoever writes the code are in the [plugins](agentes/plugins.md) and [plugin-api](agentes/plugin-api.md) guides.
