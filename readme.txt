=== Zinn® Backups ===
Contributors: zinndigital
Plugin URI: https://zinndigital.com/wordpress-plugins/zinn-backups
Author: Neil Lock — CEO, Zinn Digital® Ltd
Author URI: https://zinndigital.com
Tags: backup, restore, migration, dropbox, google drive
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.4.7
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Back up to your own cloud storage (Google Drive, R2, S3 and more), restore safely, even without WordPress, and import other plugins' backups.

== Description ==

Zinn® Backups copies your WordPress site — every file in wp-content and the whole database — to storage you own, and puts it back when you need it. Nothing is kept on your web server: each part of a backup is uploaded and removed before the next one is made, so a backup never eats the disk space your hosting gives you, and it survives if the server is lost.

= Your own storage =

Choose one of:

* **Cloudflare R2**, **Amazon S3**, **Wasabi**, **Backblaze B2**, **DigitalOcean Spaces** or any other S3-compatible storage
* **Dropbox** (sign in with your own Dropbox app; the plugin only sees its own app folder)
* **Google Drive** (sign in with your own Google OAuth client; the plugin only sees the files it creates)

Credentials are encrypted before they are saved in your database.

= Backups that work on ordinary hosting =

* Works without shell access, `mysqldump` or `exec` — the database is read through WordPress itself.
* Long backups run in short steps that pick up where they stopped, so a host's 30-second limit does not end them.
* Large uploads go in 8 MB chunks, resumed after a network hiccup.
* Every file is checked against its SHA-256 checksum before it is restored.
* A file or folder the backup could not read (usually a permissions problem) is never left out silently: Recent activity shows "N files left out" with the list of names, the backup log counts them, and it tells you how to fix it.

= Restore safely =

The backup's database is loaded into temporary tables first and swapped in with one atomic step at the very end. If anything goes wrong on the way, your site's database is untouched. Your storage settings are kept across the restore, so you are never locked out of your own backups.

= Restore even when WordPress is down =

Most backup plugins can only restore from inside a working WordPress. Zinn® Backups also ships a free **standalone extractor**, so a backup is never locked inside a broken site.

It sits in the plugin's `bin` folder (and in the plugin's public GitHub repository) and opens a backup on any computer or host with PHP: `php zinn-backups-extract.php extract <backup folder> <destination>`. It checks every part against the manifest, decrypts encrypted backups, follows an incremental backup back to the earlier backups it needs and writes the database out as `database.sql`. WordPress is not needed.

= Import from other backup and migration plugins =

Move a site in from a backup made by:

* UpdraftPlus (all the files of one backup set: `-db.gz`, `-plugins.zip`, `-themes.zip`, `-uploads.zip`, `-others.zip`)
* All-in-One WP Migration (`.wpress`, unencrypted)
* Duplicator (zip archives)
* BackWPup, WPvivid, Jetpack VaultPress Backup and BlogVault downloads
* Zinn® Migrate
* any zip, tar or tar.gz archive of a WordPress site with its `.sql` dump, or a `.sql`/`.sql.gz` dump on its own

Upload the files (any size — they are sent in small pieces, so your host's upload limit does not apply), paste a Google Drive or Dropbox share link or any download address, or put the files in `wp-content/uploads/zinn-backups-import/` by FTP. The site's address and table prefix are changed to this site's automatically, and serialized data stays valid.

= Pro features =

Everything above is free and stays free, restoring included. [Zinn® Backups Pro](https://zinndigital.com/wordpress-plugins/zinn-backups-pro) is an add-on that installs on top of this plugin and adds:

* Several storage destinations at once, up to ten, so a copy survives if one is lost.
* Scheduled backups: hourly, twice a day, daily, weekly or monthly, from the hour you choose.
* Incremental backups after a full one, with a fresh full backup every few runs.
* Retention rules that never remove a backup a kept incremental backup builds on.
* Encryption with your own passphrase before anything leaves the server.
* A one-time code to copy a backup to another site, e-mail notices and a white label.

Pro costs $49 a year for one site, $99 for five sites and $199 for unlimited sites, and every plan starts with a 14-day free trial, no card needed.

= WP-CLI =

`wp zinn-backups backup`, `list`, `restore`, `import`, `destination`, `key`, `loader`, `status` and `cancel`. Secrets are read from environment variables or STDIN, never from the command line.

`wp zinn-backups key set|get|remove` sets, shows and removes the keys that connect your storage (for S3 and R2: `access-key` and `secret-key`). A new key is checked before it is saved, and a key is never printed in full: `get` shows only its last four characters.

= AI agents (MCP), read-only =

Connect an AI app such as Claude to this site with a WordPress application password, and it can see your backups: list every backup in your storage, read the backup that is running and the recent history, and list where backups are stored (never your storage keys). It can only read: nothing an AI app can call starts, restores or deletes a backup or changes a setting. Administrators only; switch it off under **Zinn® Backups → Settings → AI agents (MCP)**.

= Keeps running when the plugin is switched off =

If you turn on "Keep backups running when the plugin is switched off" (Zinn® Backups → Settings, or the one-time offer after activation), Zinn® Backups shows you a small loader to copy into your must-use plugins folder (Settings shows the code and the path; `wp zinn-backups loader install` prints it). The plugin never writes into that folder itself. It is off until you turn it on. If the plugin is then switched off — by you, by another plugin, or because a restored database no longer lists it as active — a backup or restore in progress carries on and the WP-CLI commands keep working. It never loads the plugin twice, stays out of WordPress's recovery mode, and turns itself off if loading the plugin ever fails. Switch it off under Zinn® Backups → Settings (or `wp zinn-backups loader remove`); deleting the plugin removes it.

= Source code =

The complete source is public at https://github.com/Zinn-Digital/zinn-backups

== Installation ==

1. Install and activate the plugin.
2. Open **Zinn® Backups → Storage** and connect your storage.
3. Open **Backups** and press **Back up now**.

== External services ==

The plugin sends data only to the storage you connect, only when you back up, restore, list or delete backups, or test the connection:

* **Amazon S3 and S3-compatible storage (Cloudflare R2, Wasabi, Backblaze B2, DigitalOcean Spaces and others)** — the backup files are uploaded to and downloaded from the bucket you name. Cloudflare: terms https://www.cloudflare.com/terms/ and privacy https://www.cloudflare.com/privacypolicy/. Amazon: terms https://aws.amazon.com/service-terms/ and privacy https://aws.amazon.com/privacy/. For other providers, see the provider's own terms.
* **Dropbox** — signing in sends your app key and the code Dropbox shows you to `api.dropboxapi.com`; backups are uploaded to and downloaded from your app folder through `content.dropboxapi.com`. Terms https://www.dropbox.com/terms, privacy https://www.dropbox.com/privacy.
* **Google Drive** — signing in sends your OAuth client id and secret and the sign-in code to `oauth2.googleapis.com`; backups are uploaded to and downloaded from `www.googleapis.com`. Terms https://policies.google.com/terms, privacy https://policies.google.com/privacy.
* **Download links you paste on the Import tab** — the plugin downloads the file from that address (for Google Drive links, from `drive.usercontent.google.com`; for Dropbox links, from `dropbox.com`).

* **Updates from Zinn Digital® (only on sites Zinn Digital® hosts).** The hosting platform writes an update address and a site key into wp-config.php (`ZINN_UPDATE_URL`, `ZINN_UPDATE_SECRET`). Where they exist, WordPress's normal update check asks that address, which ends in `/v1/wp/plugin-update/<site id>`, whether a newer Zinn® Backups is available, sending the plugin's slug and version and the site's address, signed with the site's key. On any other site the constants do not exist and nothing is asked. Terms https://zinndigital.com/legal/terms, privacy https://zinndigital.com/legal/privacy.
* **Hosting-customer Pro discount (only on sites Zinn Digital® hosts).** The plugin's screen shows administrators a card offering hosting customers a personal discount code for Zinn® Backups Pro. Nothing is sent when the page loads. Only when an administrator presses the card's button does the site send one request to Zinn Digital® at `https://api.zinndigital.com/v1/wp/pro-discount/<site id>`, containing the plugin's slug, the word `issue` and the administrator's WordPress language, signed with the site's own key. The site's address and key come from constants the platform writes into wp-config.php on the sites it hosts; the card reuses only the host and site id of the address, which ends in `/v1/wp/plugin-update/<site id>`, and never sends anything to that address itself. On any other site they do not exist and the card is never shown. The answer is the customer's code and a Freemius checkout link, to which the browser is then sent. The card is not shown once Zinn® Backups Pro is active. Terms https://zinndigital.com/legal/terms, privacy https://zinndigital.com/legal/privacy.

= AI apps you connect (MCP sign-in) =

Only when an AI app such as Claude starts connecting to the site's MCP server does the site fetch that app's public OAuth client metadata from the address the app gives, for example `https://claude.ai/oauth/mcp-oauth-client-metadata` for Claude. Another AI app is reached only at the address that app gives, under its own terms and privacy policy. No site content is sent.

* Claude: terms https://www.anthropic.com/legal/consumer-terms, privacy policy https://www.anthropic.com/legal/privacy

Apart from that, no data about your site or its visitors is sent to Zinn Digital®.

== Frequently Asked Questions ==

= Does the backup stay on my server? =

No. Each part is uploaded to your storage and deleted from the server before the next part is made. Only a small file list and the job's progress are kept between steps, in a private folder that web visitors cannot open.

= What is not backed up? =

WordPress's own files (wp-admin and wp-includes) unless you tick the option, caches, and other backup plugins' archive folders. Restoring never replaces wp-config.php. A file WordPress cannot read (its permissions stop the web server opening it) cannot be backed up either: the backup lists such files in its log and under the backup in Recent activity, so you can make them readable and back up again.

= Can I restore a backup onto a different site or domain? =

Yes. Connect the same storage on the other site, find the backup under **Backups** (it is marked "From another site"), and restore it. Addresses are rewritten to the new site's.

= What is the zinn-backups-loader.php file in my must-use plugins? =

The loader that keeps backups and restores running if Zinn® Backups is switched off. It does nothing while the plugin is active. It is only there if you turned on "Keep backups running when the plugin is switched off" and copied the code that Settings shows into that file; Zinn® Backups never writes it there itself. Untick the setting to remove it; deleting Zinn® Backups removes it too.

= Why does a restore change files in my plugins and themes folders? =

Putting your site's files back is what a restore is for, so a restore writes the plugins, themes and other files from your backup into the same places on the site, as other backup plugins do. It only happens when you start a restore yourself: the restore needs the Zinn® Backups capability and a nonce-checked request, and it never starts on its own.

= Does it support multisite? =

Not yet. The plugin refuses to run on a multisite network rather than make a backup it cannot restore.

= What happens to files that are not in the backup? =

They are kept. A restore writes the backup's files over the site's; it never deletes anything by default.

If you want the uploads folder to match the backup exactly (for example to remove media added after the backup, or a file someone dropped into uploads), add `define( 'ZINN_BACKUPS_RESTORE_DELETE_LEFTOVER_UPLOADS', true );` to wp-config.php. After the files are restored, every file in the uploads folder that the backup does not list is deleted. Files outside the uploads folder, symbolic links and every folder a backup leaves out (caches, the plugin's own work folder, your "leave out" list) are never touched, and the restore dialog says so before you start.

= My site is down. Can I get my files out of a backup without WordPress? =

Yes. Download the backup folder (the one with `manifest.json`, plus the earlier backups an incremental one names) from your storage, then run the standalone extractor that ships in the plugin's `bin` folder (it is also in the plugin's public GitHub repository):

`php zinn-backups-extract.php info <backup folder>` shows what the backup holds and which earlier backups it needs.
`php zinn-backups-extract.php list <backup folder>` lists every file.
`php zinn-backups-extract.php extract <backup folder> <destination>` writes the files and `database.sql`. Add `--only=wp-content/uploads/` to take one folder.

For an encrypted backup, set the `ZINN_BACKUPS_PASSPHRASE` environment variable or type the passphrase when asked. It needs PHP 8.2 or later with the zip extension; opened in a web browser, the file does nothing.

= Can an AI app restore or delete my backups? =

No. The AI agent (MCP) abilities only read: the list of backups, the backup status and history, and where backups are stored. Starting a backup, restoring, deleting and every setting stay with an administrator on the plugin's screens or WP-CLI.

== Screenshots ==

1. The Backups tab with a backup running and the list of backups in your storage.
2. Connecting Cloudflare R2.
3. Importing an UpdraftPlus backup.

== Changelog ==

= 1.4.7 =
* The Zinn® Deploy line in our product list says what is free: your first app.

= 1.4.6 =
* Improved clean-up when the plugin is deleted.

= 1.4.5 =
* Your backup passphrase is kept when a plugin is deleted or its licence ends.

= 1.4.4 =
* The Storage tab now says Ready only after your storage has answered, and shows the reason when it cannot be reached.

= 1.4.3 =
* When this server cannot verify the SSL certificate of the storage, the error now says so in plain words, with what to do, and the job stops at once instead of trying again.
* After an update that was not made on the WordPress screens (WP-CLI, a hosting panel, a copied folder), the site uses the new files at once instead of running old and new ones together for up to a minute.
* Parts of a large backup are now sent to S3 storage marked as plain data. They used to be marked as a web form.
* The notice about keeping backups running no longer makes the page wider than a phone screen.

= 1.4.2 =
* Translation template (POT) regenerated.

= 1.4.1 =
* The translation template is regenerated to match the current strings.

= 1.4.0 =
* AI agents can start a backup, but only while you allow it: on the Settings tab give a time-limited permission (1 hour, 24 hours or 7 days, up to 10 starts), see every start an agent made, and end it at any time.

= 1.3.5 =
* The AI visibility link in the Zinn® panel now goes straight to its page.

= 1.3.4 =
* The Zinn® panel lists our other products (SEO Autopilot, AI visibility, RankLume, Zinn® Campaigns, Zinn® Social, Zinn® Deploy, cloud servers, domains, Best Launch Directories) and the Zinn Hub® offer is named for the page it opens: buy and sell websites.

= 1.3.3 =
* The marketplace offer in the Zinn® panel now opens Zinn Hub®, where the marketplace lives.

= 1.3.2 =
* AI agents: with Zinn® Backups Pro 1.1.0, get-schedule and set-schedule join the free abilities, so an assistant can read and change the backup schedule.

= 1.3.1 =
* Developers: a zinn_backups_abilities_init action fires after the abilities are registered, so an add-on can add its own to the same category.

= 1.3.0 =
* AI agents (MCP): two new read-only abilities. "Read the protection overview" says whether this site is protected now (a signed-in storage and a successful backup in the last 7 days) and names every reason it is not. "Read the backup settings" returns the backup settings; storage keys are never returned.
* WP-CLI: wp zinn-backups overview prints the same overview and exits 1 when the site is not protected, so a monitor can run it. wp zinn-backups settings get|set reads and changes the backup settings; only the options you give change, and a mistyped value is refused.

= 1.2.0 =
* New: a Zinn® Backups section on Tools > Site Health > Info (and so in "Copy site info to clipboard"): where your backups go (each destination's name, kind, switched on, ready), the last backup and the last successful one, whether one is running, the keep-running loader and the AI agent setting. No key, password or file path is ever shown, and everything but the version stays out of a copy made for WordPress.org support.

= 1.1.0 =
* AI agents (MCP): read-only abilities to list backups, read the backup status and history, and list where backups are stored. Nothing an agent can call starts, restores or deletes a backup.

= 1.0.26 =
* Readme: restore even when WordPress will not start (the standalone extractor).

= 1.0.25 =
* New: a standalone extractor (`bin/zinn-backups-extract.php`) lists, checks and extracts a backup without WordPress, including encrypted and incremental backups, for a site that is down.

= 1.0.24 =
* Tested up to WordPress 7.2.

= 1.0.23 =
* European Portuguese (pt_PT) translation (ANS-259).

= 1.0.22 =
* Fixed: the translation template matches the current source.

= 1.0.21 =
* Fixed: a code comment no longer trips the WordPress.org review check on the must-use loader.

= 1.0.20 =
* Fix: the loader saved with 'wp zinn-backups loader install > file' is now recognised as installed (the empty file the shell creates first is no longer taken for someone else's file, and a trailing newline or Windows line endings no longer make the copy look out of date).

= 1.0.19 =
* Translations added for the newest screen texts in every language.

= 1.0.18 =
* WordPress.org review fixes: nothing is written into or removed from the must-use, plugins or themes folders by free code without your action, add-ons hook in through actions, and translated text is filtered for every role.

= 1.0.17 =
* WordPress.org review classes: no wp-config keys read (zinn-backups); 4-character zdrt front-end prefix (zinn-reseller).

= 1.0.16 =
* The Pro discount check no longer sends the site address in its user agent.

= 1.0.15 =
* Fix: a file or folder the backup cannot read is now named in the left-out list as well (the scan used to skip it before the archive step could see it).

= 1.0.14 =
* A backup now names the files it had to leave out (files WordPress could not read, or that were deleted while it ran): the first 200 are listed in the backup log and under the backup in Recent activity, with what to do about them, and the backup-complete message gives the count.

= 1.0.13 =
* The readme links the plugin's public source repository.

= 1.0.12 =
* Shows the Zinn® Pro Membership offer in the plugin's Zinn® panel.

= 1.0.11 =
* Fix: no PHP file is written into the uploads folder any more. The private work and import folders are sealed with index.html, .htaccess and web.config, and an index.php an older version wrote there is removed (only when it is exactly ours), so security scanners no longer see a script in uploads.

= 1.0.10 =
* Fix: no longer crashes on hosts that disable PHP functions such as gzopen or ignore_user_abort; each call is checked first and a backup step that cannot run says why.

= 1.0.9 =
* New: the ZINN_BACKUPS_RESTORE_DELETE_LEFTOVER_UPLOADS constant deletes, after a files restore, the uploads files that are not in the backup (off by default; left-out folders and symbolic links are never touched).

= 1.0.8 =
* Fix: a WP-CLI command given input it must refuse (for example destination add with no bucket) now prints the reason as an error instead of stopping with a PHP fatal error; destination remove with an unknown id is refused instead of reporting success.

= 1.0.7 =
* Keeps running when switched off: a must-use loader carries a backup or restore on, and keeps the WP-CLI commands working, if the plugin is switched off or a restored database no longer lists it (opt-in under Settings, off until you turn it on; never loads it twice). New: wp zinn-backups key set|get|remove for the storage keys, checked before saving and never printed in full; wp zinn-backups loader status|install|remove.

= 1.0.6 =
* Plural forms in every language now follow that language's own plural rules (Russian, Polish, Czech, Croatian, Serbian, Arabic, Hebrew, French and others), re-filled by the translator with a human check on the forms it could not tell apart.

= 1.0.5 =
* Security hardening: a database value of any size, with any quotes, backslashes or semicolons, can never turn into SQL when a backup is restored, whatever the server's SQL mode; a restore never runs server-wide or account settings from a backup file.

= 1.0.4 =
* Security: importing from the import folder now only accepts archives that are actually in that folder.

= 1.0.3 =
* The plugin summary now describes where backups go as your own cloud storage (Google Drive, R2, S3 and more).

= 1.0.2 =
* Zinn® Backups Pro is out: a link to it on the Plugins screen, and the hosting-customer discount card on sites Zinn Digital® hosts.
* Security: the request a running backup sends to its own site to take the next step now carries a single-use token that expires after five minutes, instead of one key for the whole job.

= 1.0.1 =
* Not yet published: the dashboard notice follows the hosted-only distribution until the WordPress.org release.

= 1.0.0 =
* First release: backups of files and database to Dropbox, Google Drive, Cloudflare R2, Amazon S3 and S3-compatible storage; restore through temporary tables and an atomic swap; import from UpdraftPlus, All-in-One WP Migration, Duplicator, BackWPup, WPvivid, Jetpack VaultPress Backup, BlogVault and Zinn® Migrate archives; WP-CLI commands.

== Upgrade Notice ==

= 1.0.0 =
First release.
