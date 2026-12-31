# Look after the site

What to do day to day: follow, undo, pause and invite people.

You ask the agent and follow along in the panel. The panel shows everything and lets you change the texts of the blocks, the design, the forms and the files.

## Follow what the agents do

**History** lists every package of changes: who did it, when and why. Open one to see before and after.

- **Undo** takes the site back to what it was before the change. It works for the latest one. To undo an older one, ask the agent: it can check what changed since.
- **Scheduled** is a change that is ready and waiting for its date.

## Adjust on the screen

An **Administrator** or the **Owner** changes these things without the agent. Each **Save and publish** goes live at once, appears in **History** and can be taken back with **Undo**.

- A page: in **Content**, open the page and use **Adjust the page**. There you find the colors, **Hide the site header**, **Hide the site footer**, the background and **Exact title, without the site name at the end**. An item, such as a room or a plan, also has **Item data**, with the fields your agent created. A field that says it is internal does not show on the site.
- The texts of a block: on the same page, use **Adjust** beside the block. **Content and behavior** has its texts, prices, buttons, links, images and lists. To add a question or a card, fill in a **New item**. To remove one, clear the texts of the item.
- The look of a block: on the same screen, further down. You can change background, border, shadow, width and position, also only on phones.
- A new block: **Add a block** has navigation, icon, form, redirect, theme switch and chat demo.
- The text that changes with the address: when adjusting a block, fill in **Parameter that changes the text** and **Texts by value**. Whoever opens the page with `?a=course`, for example, sees the text of that value.
- The whole site: in **Design**, use **Adjust the look of the site** to change **Site colors**, create a color variant, a font or an SVG icon. In **Color scheme switch**, visitors get to choose between light and dark.
- The top of the pages: on the same screen, **Header and top of the pages** has **When the page scrolls**, to keep the header on the screen, and **Space above the content**. In **By kind of page**, the lists, the blog or another kind have their own. One page decides for itself in **Adjust the page**.
- The cookie notice: in **Button that reopens the cookie notice**, choose between a link in the footer and a button in the corner of the screen, with its text, size, color, shadow and distance from the edge. It can have no background. **When something takes its place**, such as a bar at the bottom, it goes up by itself or to the other side. With it in a corner, **Other buttons that reopen the notice** go away, so there are not two.
- **Site CSS** is for someone who knows CSS. What you write there applies to the whole site at once, including the pages of plugins. General rules go in **Base CSS, before the components**. Exceptions, which must win over a component, in **Adjustments CSS, after the components**. If there is a mistake, nothing is saved and the screen says the line.
- The address of each page ends with a slash, such as `/contact/`. It is the one to use in ads and on other sites. Whoever opens it without the slash is taken to the right one.
- Addresses that lead to others: in **Content**, open **Redirects**. The change takes effect at once. To go back, edit the address again.
- Files: in **Content**, open **Files** to send pictures, fonts and other files. **Keep the original image, without recompressing** is for icons and logos.
- The icon of the browser tab: in **Design**, **Adjust the look of the site**, choose the picture in **Tab icon**. Without it, the logo is used.
- A page with no frame at all: when adjusting the page, tick **Full screen: only the blocks, edge to edge**.
- Forms: in **People**, open **Forms** to create a form, say where the answers go and what shows afterwards.

A page still being prepared does not appear there: it changes through the agent until it goes live.

About the texts:

- A text with a link, a list or bold shows the marks of the HTML, such as `<strong>`. Change the words and leave the marks.
- The screen says what it does not show, such as free HTML. That stays as it is when you save.
- If a block does not show its texts, they are in its code. Ask the agent: "turn the texts of this block into fields".
- If an agent has a change to the same page waiting to go live, the screen warns you. Saving there makes that change be refused later, even a scheduled one, and the agent has to redo it.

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

In the form, the administrator also chooses **Answers by API status**, such as the notice that the e-mail already has an account, **What the next page receives** and **Who checks the anti-robot answer**. The body may carry attribution cookies, such as the ones of ads: say so in your privacy policy.

The password a visitor types goes to that system and does not stay on the site, nor in the messages.

### Check against robots

If a lot of spam arrives, create the Turnstile keys at Cloudflare and save them in **Robot check**, on the same screen. Then tick **Ask for the Cloudflare Turnstile robot check** in the form. From then on Cloudflare receives the IP address of whoever opens that page: say so in your privacy policy.

### Campaign in links

To know which ad brought whoever signs up in another system of yours, open **People**, **Messages** and look for **Campaign in outgoing links**. The links to the sites you put in **Sites that receive the campaign** take the parameters of the visit, and the **Attribution cookies** you choose. An agent allowed to change settings can change this list too: check from time to time that only sites of yours are there.

With the cookie notice on, the cookies only go along after the person accepts marketing. They identify the visit to the other system: the privacy policy needs to say who gets them.

If the other system is on the same domain, such as `app.example.com`, fill in **Domain of the campaign cookies** with `example.com`. It can then read which campaign the person came from, even if they only open the app days later.

### Google, Meta, TikTok and the cookie notice

In **People**, open **Cookies and tracking**. In **New service**, choose the service and paste the account number it gives you. Nothing loads before the person accepts, and the notice names the company.

- **Domains** has the address of this site. A test copy at another address sends nothing to the companies.
- An outside script reads everything the page shows and what is typed in it. Use **Another service, by the address of the script** only with companies you trust, and check the list after an agent changes it.
- Already using Google Tag Manager? Choose **Google Tag Manager container**, paste the number that starts with `GTM-` and tick **What is inside the container**. Google tags and gallery templates work. Custom HTML and custom JavaScript stay blocked.
- Whoever edits the container changes the tracking of your site without going through AgentPress: they can create tags and send what the page shows, and what is typed in it, to the companies you ticked. They cannot run code of their own nor send it to another company. Give access to the container only to people you trust, and turn on each service in one way only, or the visits count twice.
- In **Cookie notice**, you change the place, the texts, the buttons and the colors. Changing a text makes the notice appear again for everyone.
- In **Shape of the card** and **Behavior**, you choose the width, what happens on phones, whether there is a close button and whether the page waits for the choice. Closing never accepts: it counts as refusing all.
- The notice uses the fonts of the site. To give it others of its own, there is **Fonts of the notice**.
- **Colors of each button** changes a single button. If accept and refuse end up different, the panel warns you, because consent pushed by color may not count.
- **Ask about preferences too** adds a category for what remembers language or screen settings, and asks everyone again.
- In **Events**, each service counts clicks, scrolling and forms, besides pages opened. It is easier to ask the agent: say what you want to count and under what name. AgentPress does not put in an event what the person types, but the script of the company is on the page and sees what is typed in it.
- On a page with a password field, such as a sign-up one, no service loads. If you need to measure there and trust the company, open the service and check **Also load on pages with a password field**. The panel says which pages were left out.
- The number of submissions that the companies show may be higher than the number of messages, because it includes what the filter kept as spam.
- **Cookies that this site may set** is the list for your privacy policy.

## Fonts from outside

The fonts that come with the system and the ones you send stay on your site. Google Fonts is off. To turn it on, open **People**, **Messages**, **Form integrations** and change **Where fonts may come from**. With it on, Google receives the IP address of every visitor, and your privacy policy needs to say so.

## Personal data requests

When someone asks for their data, or asks you to erase it, open **People**, **Members** and look for **Personal data request**. **Download the data** creates the file. **Erase the data** removes the account and the messages, and tells you whether the e-mail still appears on any page. Old backups keep the data until you delete them.

## Once a month

1. Open **System** and see whether anything needs attention in **Status**.
2. Make a [backup](backup.md) and keep it outside the hosting.
3. In **Agents**, revoke the accesses nobody uses.
4. Ask the agent: "run a diagnosis of the site". It looks for broken links, pages without a description and images without alternative text.
