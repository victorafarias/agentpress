# Install

From the ZIP file to the panel, with no command line.

## What the hosting needs

- PHP 8.3 or newer, with the extensions `pdo_mysql`, `mbstring`, `openssl`, `sodium`, `curl`, `fileinfo`, `dom`, `zip` and `gd` (or `imagick`).
- MySQL 8.0 or MariaDB 10.6, or newer.
- An HTTPS certificate. The panel and the agents do not work without it.

You do not need to know whether yours has all this. The installer checks and tells you how to fix it.

## Step by step

1. In the hosting panel, create an empty database. Write down the database name, the user and the password.
2. Upload the contents of the ZIP to your domain's folder, almost always called `public_html`. File managers usually have an option to extract the ZIP right there.
3. Open the site address in a browser. The installer appears by itself and goes through six steps: **Language**, **Server**, **Database**, **Site**, **Your account** and **Privacy**.
4. On the last step, use **Install**. You land in the panel, already as **Owner**.

If the database is on another server, the installer asks for a code it saved among your files. That proves the hosting is yours.

Once installed, the installer no longer exists. Anyone who opens its address gets a page not found.

## Right after

Two things in **System** make a difference:

1. **Scheduler**: schedule the command shown on the screen every 5 minutes, in the hosting panel (look for "Cron" or "Scheduled tasks"). Without it, scheduled posts, e-mails and backups only move when someone visits the site. The screen shows the whole line, with the schedule at the start:

```text
*/5 * * * * php /home/usuario/public_html/agentpress/core/cron.php >/dev/null 2>&1
```

If the hosting has a single field, paste the whole line. If the schedule has fields of its own, choose every 5 minutes there and paste only the command:

```sh
php /home/usuario/public_html/agentpress/core/cron.php
```

Some, like Hostinger, already have the start of the command filled in, up to your account's folder. There, add only the rest of the path.

2. **Sending e-mail**: fill it in and use **Save and send a test**. An SMTP server delivers better than the hosting's own sending, which usually has limits per minute and per day.

Then [connect an agent](connect.md) and ask for the first page.

## Where things are

```text
public_html/
  index.php          the entrance to the site
  assets/            the system's styles and scripts
  media/             your images and public files
  agentpress/        the system, replaced whole at every update
  agentpress-data.php  says where this site's data folder is
agentpress-dados/    your site: settings, plugins, backups and logs
```

Never delete `agentpress-dados` or `media`. If the hosting does not allow writing above the public folder, `agentpress-dados` stays inside it, closed to the internet, and the installer only goes on after confirming it is closed.

## More than one site in the same account

Each site is a full installation: repeat the steps in the folder of each domain. They can use the same database, with a different **Table prefix** in each one.

When the folders of two sites are side by side, the second keeps its data in a folder with an ending of its own, like `agentpress-dados-4f21de`. The `agentpress-data.php` file of each site says which one is its own. Where this manual says `agentpress-dados`, use that one.

## nginx

Apache and LiteSpeed use the `.htaccess` file that comes in the package. On OpenLiteSpeed, restart the server after uploading the files, because it may keep the old rules. nginx ignores that file: copy the configuration from the `nginx.conf.exemplo` file, in the `agentpress` folder, changing the domain, the certificates and the PHP address. Without it, internal files are exposed and the installer refuses to go on.
