# Look after the site

What to do day to day: follow, undo, pause and invite people.

You ask the agent and follow along in the panel. The panel shows everything and lets you adjust the design, the forms and the files. The texts stay with the agent.

## Follow what the agents do

**History** lists every package of changes: who did it, when and why. Open one to see before and after.

- **Undo** takes the site back to what it was before the change. It works for the latest one. To undo an older one, ask the agent: it can check what changed since.
- **Scheduled** is a change that is ready and waiting for its date.

## Adjust on the screen

An **Administrator** or the **Owner** changes these things without the agent. Each **Save and publish** goes live at once, appears in **History** and can be taken back with **Undo**.

- A page: in **Content**, open the page and use **Adjust the page**. There you find the colors, **Hide the site header**, **Hide the site footer**, the background and **Exact title, without the site name at the end**.
- A block: on the same page, use **Adjust** beside the block. You can change background, border, shadow, width and position, also only on phones.
- A new block: **Add a block** has navigation, icon, form and redirect.
- The whole site: in **Design**, use **Adjust colors, fonts and icons** to create a color variant, a font or an SVG icon.
- Files: in **Content**, open **Files** to send pictures, fonts and other files. **Keep the original image, without recompressing** is for icons and logos.
- Forms: in **People**, open **Forms** to create a form, say where the answers go and what shows afterwards.

A page still being prepared does not appear there: it changes through the agent until it goes live.

## Stop everything

**Pause agents**, at the top of every screen, blocks all of them at the next call. The site stays up. **Resume agents** lets them in again.

If the panel does not open, create an empty file called `PAUSE` in the `agentpress-dados` folder. The effect is the same, and it works even with the database down.

## Understand the numbers

- **Overview** shows sessions per day with the published changes below, so you can compare before and after.
- Only visits from people who accepted the notice count as sessions. **Accepted statistics** tells you what share that is.
- **Engaged sessions** had 10 seconds of attention, two pages viewed or a goal.
- **Speed** measures the visitor's own device, not a lab test.
- A **Goal** is what you want people to do, such as sending a request. Ask the agent to create one.

## People

| Role | What they can do in the panel |
| --- | --- |
| **Viewer** | See metrics, content and history |
| **Administrator** | The same, plus adjustments, forms, agents, messages, members, plugins and backups |
| **Owner** | Everything, including downloading backups and choosing administrators |

To invite someone, open **People** and **Team**, and use **Invite to the team**. The link lasts 7 days.

**Members** are visitors with an account to see restricted pages. They cannot enter the panel. Put them in **Groups** and ask the agent to restrict the page to the group.

## Form messages

They are in **People**, **Messages**. In **Notices and retention** you say how many days to keep them and which outside addresses may receive them. After that they are erased.

### Form that sends to another system

A form can create the person's account in your app, for example. The agent builds the form, and you allow the destination in **People**, **Messages**, **Form integrations**:

1. In **Domains that may receive answers**, put the domain of the other system, such as `api.example.com`. Allow only what is yours or what you trust: it may receive even the password a visitor types.
2. In **Name of the secret** and **Value**, save the key that system gave you. Tell the agent only the name.

The password a visitor types goes to that system and does not stay on the site, nor in the messages.

### Check against robots

If a lot of spam arrives, create the Turnstile keys at Cloudflare and save them in **Robot check**, on the same screen. Then tick **Ask for the Cloudflare Turnstile robot check** in the form. From then on Cloudflare receives the IP address of whoever opens that page: say so in your privacy policy.

## Fonts from outside

The fonts that come with the system and the ones you send stay on your site. Google Fonts is off. To turn it on, open **People**, **Messages**, **Form integrations** and change **Where fonts may come from**. With it on, Google receives the IP address of every visitor, and your privacy policy needs to say so.

## Personal data requests

When someone asks for their data, or asks you to erase it, open **People**, **Members** and look for **Personal data request**. **Download the data** creates the file. **Erase the data** removes the account and the messages, and tells you whether the e-mail still appears on any page. Old backups keep the data until you delete them.

## Once a month

1. Open **System** and see whether anything needs attention in **Status**.
2. Make a [backup](backup.md) and keep it outside the hosting.
3. In **Agents**, revoke the accesses nobody uses.
4. Ask the agent: "run a diagnosis of the site". It looks for broken links, pages without a description and images without alternative text.
