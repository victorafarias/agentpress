# Security

What the system protects, what it does not protect and what depends on you.

## What it does

- The installer disappears after it is used, and the core and the data do not open from the internet.
- Each agent has its own access, with permissions, a deadline and, if you want, only from certain IP addresses.
- Every action by an agent or a person goes into a chained log: deleting or changing a line from outside shows up in **System**.
- Passwords and keys of other systems are encrypted and never appear in an answer, an error or a log.
- A form only sends answers to another system if its domain is on the list you make in the panel. The password of a sign-up goes through the site and is not stored.
- Colors, borders and positions of a block come from a closed list, with no free CSS. A floating block cannot cover the page.
- An SVG you send loses scripts, events and outside addresses, and opens without being able to run anything.
- No outside service gets visitor data until the owner turns it on: Google Fonts and the robot check come off.
- Text written by visitors reaches agents marked as untrusted, and whoever reads messages cannot install code nor change the site settings, which turn on scripts of other companies.
- Updates are signed. The signing key is not kept on any server.

## What it does not do

- It does not contain an agent with the code permission. That agent controls the server: it can read the database password and, on many hostings, reach the other sites in the same account. The rehearsal and the automatic return protect against mistakes, not against bad faith.
- It does not protect the hosting account. Whoever gets in there has the files and the database.
- It does not judge what the agent writes. A wrong price and an improper promise are published just the same. Read the **History**.

## What depends on you

1. Turn on **Two-step verification** in **Your account** and keep the **Recovery codes** away from the phone.
2. Give the smallest profile that does the job. **Builder** makes a whole site without code.
3. One access per agent, with a deadline. Revoke what you do not use.
4. Have a [backup](backup.md) outside the hosting. It contains the site's key: keep it like a password.
5. Leave **Install security fixes automatically** turned on.
6. If you are going to use plugins, prefer a hosting account just for the site.

## If a token leaked

1. **Pause agents**, at the top of the screen.
2. In **Agents**, open the agent and use **Revoke agent**.
3. In **History**, see what it published and use **Undo** on what should not be there. Members, and settings and redirects saved outside a package, change right away and do not appear there: ask an agent you trust to check them. In **People**, see for yourself if you know every service in **Cookies and tracking** and the **Sites that receive the campaign**.
4. If it had the code permission, treat the server as broken into: change the database and hosting passwords, install on a clean account and restore a backup from before the leak.

## If someone got into your account

Change the password in **Your account**: the other sessions end at once. Create new codes and check **Team** in **People**.

## Personal data

Visits are only measured with a cookie after consent, and the IP address is not kept with them. Messages have a deadline to disappear. The privacy notice text is a template: ask someone in the field to validate it.

## Report a flaw in the system

Do not open a public report. The way is in the project's `SECURITY.md` file.
