# Enquiries and data handling

## What the site stores

GV Suite writes each enquiry to the current site's `gv_suite_entries` table using the WordPress table prefix. The record contains a form type, submitted answers, the configured notification recipient, the UTC creation time, notification state, attempt count and last attempt time. Two lookup hashes support duplicate detection and privacy requests. These hashes do not anonymise the record. The database contains the answers in readable form. Restrict access to database backups and disable query logging on production sites.

Only users with `manage_options` can open the inbox in GV Suite. The email sent to the configured recipient contains an admin link that still requires sign-in and permission. GV Suite does not put answers in this email, send a reply to the visitor or enrol them in marketing.

## What a notification status means

| Status | Next step |
| --- | --- |
| Pending | The enquiry is saved and the mail attempt has not started. |
| Sending | A worker has claimed the attempt. Refresh the page shortly. |
| Handed to mailer | Check your mail provider for delivery details. |
| Failed | Check the original recipient and current mail settings. Open the enquiry and select **Retry notification**. |
| Outcome unknown | Check the provider logs. The message might have been accepted, so automatic and manual resend are blocked. |

An enquiry is unique per site, form type, submission UUID and normalised answer set. Replaying the same submission while the entry exists returns the existing ID. Changing an answer or starting a fresh submission can create another entry. Notification attempts use a conditional database update. A retry is bound to the attempt number shown on the page. A second click on the same retry cannot claim another attempt even if the first one failed quickly.

Opening the inbox or running scheduled maintenance recovers records more than 15 minutes old that still appear pending or sending. A pending record becomes eligible for manual retry. An interrupted send is marked uncertain. No background retry runs.

Developers can listen to the `gv_suite_entry_saved` WordPress action. The arguments are the local numeric entry ID and the form type, `contact` or `quote`. The handler runs after persistence, before the first notification. Avoid slow work or forwarding personal data without an appropriate basis.

## Retention and privacy requests

In **GV Suite → Enquiries → Data retention**, choose 30, 90, 180 or 365 days or keep records until manual deletion. The default is 90 days from submission. The hourly `gv_suite_maintenance` event removes up to 500 expired entries per run. WP-Cron depends on site traffic or a server scheduler. Turning Forms or Mail off keeps retention active. Deactivating the whole plugin suspends scheduled cleanup and preserves entries.

For a verified request, use **Tools → Export Personal Data** or **Tools → Erase Personal Data** in WordPress. Matching uses the submitted email address, ignoring case and surrounding spaces. Exports include form type, UTC submission time and the visitor's submitted values. Erasure permanently removes matching enquiries and associated notification state. Site owners can also delete a single entry after confirming on its detail page. Manage backups, provider records and any third-party copies separately.
