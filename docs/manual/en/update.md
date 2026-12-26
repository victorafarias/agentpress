# Update

Install a new version without taking the site down, and go back if something fails.

## From the panel

In **System**, **Version** shows the installed version and whether there is another. The update button asks for your password and starts in a moment. The site stays up.

An agent with permission to look after the system can do the same with the `system_update` tool.

## Security fixes

**Install security fixes automatically** comes turned on. Only versions marked as a security fix are installed. You get an e-mail when it happens.

## What the system does

1. Checks the package's signature. A file with one different byte is refused.
2. Makes a copy of the database.
3. Prepares the new version next to the current one and swaps both at once.
4. Watches. If the new version fails, the previous one comes back by itself, in the same visit or the next.

If the swap is interrupted at any point, even by the server going down, the site stays up with one of the two versions whole. The reason for a return appears in **System** and arrives by e-mail.

## If the server cannot reach the internet

1. Download the version's two files from the project's releases page: the ZIP and `agentpress-atualizacao.json`.
2. Create the folder `agentpress-dados/atualizacao` and upload both to it, without renaming.
3. In **System**, use **Check now**.

The signature is checked in the same way.

## By hand

If updating from the panel is not possible, extract the ZIP and upload the `agentpress` and `assets` folders and the `index.php` file again, replacing the existing ones. Do not touch `agentpress-dados` or `media`. The first visit updates the database. Make a [backup](backup.md) first: on this path there is no automatic return.

Check the downloaded file by comparing the result of this command with the one on the release page:

```sh
sha256sum agentpress-0.9.0.zip
```

## Plugins

If a plugin does not work with the new version, the update does not start and the screen says why. Ask the agent for a compatible version.
