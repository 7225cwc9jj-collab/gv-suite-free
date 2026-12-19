# GV Suite 0.1.0 verification

Checks performed on a disposable WordPress 7.2 installation with PHP 8.4.27, MariaDB 11.8.9 and WP-CLI 3.0.1. Only synthetic visitors were used. The local mail catcher intercepted WordPress mail without contacting any provider.

| Area | Evidence |
| --- | --- |
| Package | PHP lint and Node syntax checks passed. The package test verified deterministic contents, exclusion of sibling data and rejection of unexpected files and symlinks. The release ZIP installed and activated on a separate local WordPress installation. |
| Site separation | Two installations with different table prefixes kept their settings and entries separate. Deactivation stopped the scheduled task. Reactivation restored it and retained both settings and an existing enquiry. |
| Mail route | `php tests/smtp.php` passed 15 isolated tests of configuration and notification outcomes with a simulated SMTP transport. |
| Storage failure | With the local test table temporarily unavailable, submission returned an error. The synthetic message was absent from the WordPress debug log. |
| WordPress behaviour | `wp eval-file tests/integration.php` passed 52 assertions including persistence before notification, duplicate handling, schema reinstallation, retention, export, erasure, adapter grant isolation, revocation and offline behaviour. |
| HTTP flow | `python3 tests/web_flow.py` passed five grouped scenarios. They cover actual public pages, concurrent duplicate POSTs, rejection and replay, protected inbox, switches, settings, test mail and form edits. |
| Languages | WP-CLI compiled the Arabic catalogue. Two administrator logins returned English left-to-right and Arabic right-to-left markup, using a minimal local core direction fixture. All five tab responses had unique control IDs and valid label targets. Missing strings fell back to English. |
| Authorisation | A subscriber received HTTP 403 for the inbox. A request with an invalid admin nonce also received HTTP 403. |

A separate SQLite drop-in experiment found that counting an unchanged update as a new row could fire the saved event twice. The insert path now uses a unique key and only emits the event for a new row. The 52 assertions passed on that fixture after the fix. SQLite is outside the supported database targets for this build.

The [test guide](../tests/README.md) explains how to reproduce the automated checks. The declared minimum versions are compatibility targets. Other WordPress and PHP versions, visual and assistive-technology testing, a native speaker review of Arabic, network activation, production mail providers and third-party themes remain outside this test run. No external AI calls or paid services were used.
