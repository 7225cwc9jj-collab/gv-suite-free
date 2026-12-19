=== GV Suite ===
Tags: contact form, quotes, enquiries, email, smtp
Requires at least: 6.6
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Publish a contact or vehicle quote form, keep enquiries in WordPress and see when a notification needs attention.

== Description ==

GV Suite gives site owners two ready-to-use forms and a local inbox. Each form saves the enquiry before handing a notification to the mail service. Admins can read the original message even if email fails.

* Change labels, choose field order and set a notification address for each form.
* Make vehicle and service details optional or required on quotes.
* Preview the forms and copy a shortcode into an ordinary WordPress page.
* Filter the inbox by notification status and retry a confirmed failure.
* Keep the site's existing email setup or opt into a dedicated SMTP connection for GV Suite.
* Choose automatic, light or dark appearance for the dashboard.

No GV Web account, paid module, AI key or remote service is required for the local inbox.

== Installation ==

1. In WordPress, open Plugins > Add Plugin > Upload Plugin. Choose the installable gv-suite ZIP.
2. Activate GV Suite for this site. On multisite, activate separately on each site.
3. Open GV Suite > Forms and choose a template. Check the notification address. Leaving it blank uses the site administrator's email.
4. Put [gv_form type="contact"] or [gv_form type="quote"] in a Shortcode block on a page and publish the page.
5. Use a test enquiry to check GV Suite > Enquiries. Check email delivery separately.

== Frequently Asked Questions ==

= What should I do if notifications stop? =

Read the saved messages in Enquiries. Check Email setup and use Send me a test. If a notification failed, correct the mail setup and retry from its entry. An unknown outcome can mean the mailer has already accepted the message. Check its logs first. The plugin never retries uncertain sends.

= What data leaves WordPress? =

The mail service receives the configured destination, an enquiry type and a link to the administrator inbox. Visitor answers are stored on the site. Your existing mail plugins may also process or log mail. This plugin includes no analytics, AI provider, outbound visitor autoresponder or mailing list enrolment.

= How long are enquiries kept? =

By default an hourly WordPress task cleans up enquiries older than 90 days. Adjust this under Enquiries. Reliable scheduling requires working WP-Cron. Enquiry privacy exports and erasure use WordPress Tools. A short-lived keyed network identifier helps limit repeated submissions. Review your privacy notice before publishing.

= What happens when a module is off? =

Turning off Forms hides embedded forms. Turning off Mail returns notifications to the WordPress mail route. The inbox remains available and retention continues. Deactivating or deleting the plugin preserves settings and entries and stops scheduled cleanup. Delete sensitive entries before uninstalling if you no longer need them.

= Can I cache pages with forms? =

Exclude form pages from full-page caching to avoid stale verification tokens. Do not cache submission responses. Use the main content of individual pages and posts. Test on a published page, outside the editor preview.

= How do updates work? =

This independent release has no automatic updater. Back up your site and install a reviewed replacement ZIP through WordPress.

== Changelog ==

= 0.1.0 =
* Initial community build with Forms, Mail, Enquiries, a module dashboard, extension interfaces and English and Arabic strings.
