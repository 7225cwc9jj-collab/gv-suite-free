# GV Suite Free for WordPress

GV Suite is a free WordPress plugin from GV Web. A visitor can request a quote or send a message. WordPress records it before attempting email, so a broken mail connection does not erase the enquiry.

**Preview 0.2.0 · GPL-2.0-or-later · PHP 8.1+ · WordPress 6.6+ · MySQL or MariaDB**

**[Download the previous 0.1.0 installer](https://github.com/7225cwc9jj-collab/gv-suite-free/raw/refs/heads/main/downloads/gv-suite-0.1.0.zip)** · [Release notes](CHANGELOG.md) · [Report a problem](https://github.com/7225cwc9jj-collab/gv-suite-free/issues/new?template=feedback.md)

The download above is for the earlier version. To test **0.2.0**, use a disposable site, run `python3 tools/build.py` in this checkout and install `dist/gv-suite-0.2.0.zip`. GitHub’s green **Code** button downloads the development project. [Read the upgrade and rollback notes](docs/preview.md).

<details>
<summary>Verify the 0.1.0 installer with SHA-256</summary>

On a Mac, open Terminal in the folder containing the download and run `shasum -a 256 gv-suite-0.1.0.zip`. Compare the first value with the one below.

```text
cc5317218651c5aff2a3618a0909288b9d9b4f05d67c90db1fcc398ad74176e4
```

</details>

## Try it without a WordPress site

[Download the interactive demo](https://github.com/7225cwc9jj-collab/gv-suite-free/raw/refs/heads/main/downloads/gv-suite-free-demo.zip), unzip it and open `index.html`. Leave the simulated email outage on and send a test quote. Find the saved message, then restore the mail service and retry. The browser simulation uses no accounts or remote storage. The enquiry stage selector simulates the 0.2.0 workflow.

[Read the roadmap](ROADMAP.md) · [Pick a first task](https://github.com/7225cwc9jj-collab/gv-suite-free/labels/good%20first%20issue) · [Help test a form](https://github.com/7225cwc9jj-collab/gv-suite-free/issues/1)

## Publish your first form

1. Upload the **installable plugin ZIP** under **Plugins → Add Plugin → Upload Plugin**. Activate GV Suite on the individual site. For a source checkout, run `python3 tools/build.py` first and use the plugin archive in `dist/`.
2. Open **GV Suite → Forms**. Select a template, review its labels, order and notification recipient, and save any changes.
3. Add the **GV Suite Form** block to a regular post or page and choose an active form. Alternatively, use the Shortcode block with one of the examples below. Publish and open the public page.
4. Submit a test using details you control. Check **GV Suite → Enquiries** and the recipient's inbox separately. A mail handoff is not proof of delivery.

| Template | Shortcode | Fields |
| --- | --- | --- |
| Contact | `[gv_form type="contact"]` | Name, email and message |
| Request a quote | `[gv_form type="quote"]` | The same three fields, plus vehicle and service |

Create as many named copies of the two templates as your site needs. Each copy has separate settings. Review the notification recipient before publishing. A copy starts with the site administrator address. Use **Pause** on a named form to stop displaying it while keeping its settings. All pages embedding the same form share its settings. Vehicle and service can be made required. Name, email and message are always required. Only users with `manage_options` can read the inbox.

## How it works

- **Overview** shows recent requests and email status without showing visitors' names or contact details. Turn either module off without losing its settings.
- **Follow-up** lets you find a request by exact email and mark it New, Contacted, Booked or Closed. These labels track progress without scheduling anything or sending a message.
- **Enquiries** stores submissions in a site-specific table, prevents duplicate saves on replay, tracks known failures and suppresses retries when delivery is uncertain. [Data handling](docs/data.md) describes the default 90-day cleanup, privacy tools and manual removal.
- **Email setup** keeps WordPress mail by default. A dedicated, encrypted [SMTP route](docs/mail.md) is optional. Notification emails link to the admin inbox. The plugin never automatically contacts the visitor.
- **Settings** offers per-user automatic, light or dark appearance and opt-in permissions for installed [GV Connect and GV AI adapters](docs/extensions.md). The package includes no external AI provider or automatic AI processing.
- **Languages** use WordPress site and user locales. English is the source language and a first Arabic translation is included. Other locales fall back to English until a catalogue is available. Custom field labels remain as entered.

## Before using it on a live site

Back up the database, review your privacy notice, use HTTPS and test the mail path. Keep form pages out of full-page caches and never cache POST responses. The plugin has a hidden spam trap and a best-effort burst limit. A shared proxy address may group visitors. Configure server-level rate controls if needed.

Use a site with working WP-Cron. Review retention before enabling collection. Existing mail plugins, site caches, database backups and server logs have their own privacy settings. Deactivation preserves data and suspends cleanup. Remove unwanted records first. The plugin uses per-site activation and does not offer network-wide activation.

## Source and checks

This repository contains only the free edition. It has no paid code, licensing client, external installer, build-time dependency on a private repository or shared Git history. Separately installed extensions register through WordPress hooks.

- [Run the tests](tests/README.md) and read the [release checks](docs/verification.md).
- [Contribute](CONTRIBUTING.md) or review [the extension API](docs/extensions.md).
- Build both archives with `python3 tools/build.py`. The command uses only the Python standard library. It refuses unexpected files in the plugin subtree and packages the source from a separate explicit list.
- Install updates manually from a trusted, reviewed ZIP. Review the [change log](CHANGELOG.md) and test a backup before replacing the installed plugin.

## Licence

Copyright 2026 GV Web. GV Suite is free software under the [GNU General Public License, version 2 or any later version](LICENSE). The same licence covers the plugin, source, documentation and tests. WordPress and the PHPMailer supplied with WordPress are runtime dependencies and are not redistributed here.
