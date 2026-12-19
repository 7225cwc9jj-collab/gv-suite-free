=== GV Suite ===
Tags: contact form, quotes, enquiries, email, smtp
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Save contact and quote requests in WordPress before sending email. Track follow-ups and find enquiries even if a notification fails.

== Description ==

A customer requests a quote while your email service is down. Open GV Suite > Enquiries to read the saved request, mark it as contacted and check what happened to the notification.

* Start with a contact or vehicle quote form. Create named copies for different services or locations.
* Change labels, field order and notification address for each form. Choose whether vehicle and service details are required on quotes.
* Preview a form, then add it to a page or post with the GV Suite Form block or a shortcode.
* Find enquiries by exact email address, filter by notification status and track the number at each stage.
* Use WordPress mail or configure a separate SMTP connection just for GV Suite. Retry confirmed failures from the inbox.
* Choose an automatic, light or dark dashboard appearance.

The local inbox works without a GV Web account, subscription or API key. Users need the manage_options capability to read enquiries.

[Source code and build instructions](https://github.com/7225cwc9jj-collab/gv-suite-free) | [Report a problem](https://github.com/7225cwc9jj-collab/gv-suite-free/issues)

Use made-up details in public reports. Leave out real enquiries, credentials, private site addresses and logs.

== Installation ==

1. Install GV Suite under Plugins > Add Plugin. For a manual installation, choose Upload Plugin and select the installable plugin ZIP.
2. Activate GV Suite for this site. On multisite, activate separately on each site.
3. Open GV Suite > Forms. Select a form or create a named copy. Check the notification address. A blank address uses the site administrator's email.
4. Add a GV Suite Form block to a page or post and select the form. Alternatively, paste the form's shortcode into a Shortcode block. The original templates use `[gv_form type="contact"]` and `[gv_form type="quote"]`.
5. Publish the page, open it as a visitor and submit a test using details you control. Confirm the entry in GV Suite > Enquiries and check the destination mailbox separately.

== Frequently Asked Questions ==

= How do I use different addresses for different services? =

Open Forms > Create a form. Give it a public name and choose which form's fields to copy. The new form initially uses the site administrator's email. Save the right recipient for each service, then select the matching form on each page. Pages sharing a form also share its settings. You can pause a named form without losing its settings or enquiries.

= Does marking an enquiry as booked reserve an appointment? =

No. New, Contacted, Booked and Closed describe your progress. Changing a stage does not reserve time, email the visitor or change the notification status.

= What should I do if notifications stop? =

Read the saved messages in Enquiries. In Email setup, choose Send me a test to send a real test message to your own WordPress account email. Check the mailbox and spam folder. A handoff only means the mail service accepted the message.

For a confirmed failure, fix the mail setup and retry from the entry. The retry uses the original recipient. If the outcome is unknown, check your provider's logs. GV Suite blocks retries in that case because the service may already have accepted the message.

= What data leaves WordPress? =

GV Suite stores visitor answers in your site's database. A notification tells your mail service the recipient, the enquiry type and a link to the protected inbox entry. It omits the visitor's answers. Existing mail plugins may route or log mail. GV Suite includes no visitor tracking, AI provider, automatic reply or mailing list enrolment.

WordPress mail is the default. If you choose custom SMTP, your server connects to the host you configure over TLS and authenticates when sending a notification or test. Check that provider's terms and privacy policy before enabling it. See the [mail setup guide](https://github.com/7225cwc9jj-collab/gv-suite-free/blob/main/docs/mail.md).

= How long are enquiries kept? =

An hourly WordPress task removes enquiries older than 90 days by default. Review the period under Enquiries > Data retention. Shorter periods can permanently delete existing records. Reliable cleanup needs working WP-Cron. Use the WordPress Tools menu to export or erase personal data. Backups and mail provider logs have their own retention policies.

A short-lived keyed network identifier helps limit repeated submissions. Review your privacy notice before publishing a form.

= What happens when a module is off? =

Turning off Forms hides embedded forms. Turning off Mail returns notifications to WordPress mail. The inbox and scheduled cleanup remain active. Deactivating or deleting the plugin preserves settings and entries and stops scheduled cleanup. Remove unwanted records before uninstalling.

= Can I cache pages with forms? =

Exclude form pages from full-page caching to avoid stale verification tokens. Never cache submission responses. Place the form in the main content of an individual page or post and test on the published page outside the editor.

= How do updates work? =

Back up your site and database before updating. For a WordPress.org installation, use the normal WordPress plugin update screen. For a standalone GitHub installation, upload the reviewed replacement plugin ZIP through WordPress. The plugin has no separate update service.

== Changelog ==

= 0.2.0 =
* Create named forms with independent settings and add them with the GV Suite Form block or shortcodes.
* Look up enquiries by exact email address and track progress separately from email delivery.

= 0.1.0 =
* Initial community build with Forms, Mail, Enquiries, a module dashboard, extension interfaces and English and Arabic strings.
