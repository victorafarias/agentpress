# Backup

Copy the whole site into one file, restore it and move to another hosting.

## Make one

In **System**, **Backups**, use **Make a backup now**. It runs in the background, with the site up. When it is ready, use **Download** and keep the file outside the hosting.

An agent with permission to look after the system can also make one, with the `backup_create` tool. It cannot download the file.

The `.tar` file has the database, the images, the plugins with their data and the key that opens the site's secrets. Whoever has this file has the site: accounts, messages and passwords of other systems. Keep it as you would keep a password.

The system also copies the database and the plugins before every update. They are in `agentpress-dados/storage/copias`. The ones requested in the panel stay until you delete them, 10 at most. The ones made by agents and before updates are replaced by newer ones.

## Restore on another hosting

Restore only backups you made. A backup carries the plugins, which are code: whoever put it together gets control of the server.

1. Upload the AgentPress package to the new hosting, the same version or a newer one, as in [Install](install.md).
2. Upload the backup file to the folder above the site's folder, with the file manager.
3. Open the address. Go through **Language**, **Server** and **Database**, with an empty database.
4. On the next step, follow **I already have a site: restore a backup**.
5. Choose the backup and use **Restore**. The page moves on by itself. If it stops, it continues from where it was.
6. Sign in with the same account as always.

The pages, the images, the accounts and the history are the same. Three things change on purpose:

- The address. Links start using the new domain.
- The agents. A token is only valid for the address that created it. If the domain changed, create new accesses. If it is the same, they keep working.
- The scheduler. It lives in the hosting, not in the site. Schedule it again, as in [Install](install.md).

## Restore in the same place

For when the site broke and the automatic return did not solve it. Nothing is deleted on this path, so you can give up halfway.

1. Download the backup, if you still can, to have one outside the hosting.
2. Create a new, empty database in the hosting panel.
3. In the `agentpress-dados` folder, rename `config.php` to `config-antigo.php`. The site now shows the installer, so go straight to the next step.
4. Open the address and follow steps 3 to 6 above, with the new database. The backup is already in the list, because the installer also looks in `agentpress-dados/storage/copias`.

To give up, rename `config-antigo.php` back.

When everything is right, delete the old database and the `config-antigo.php` file.

## Check that the backup is good

A backup that was never restored is a hope. Once, restore it at a test address, with another database, and compare. The system checks every file and refuses an incomplete or altered backup, but only the rehearsal shows that you know the way.
