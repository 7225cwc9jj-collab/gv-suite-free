# Testing the 0.2.0 preview

Use a clean test site. Keep live mail disabled and use fictional examples. This build includes the two original templates, independent named copies, a block selector and local follow-up stages. The downloadable 0.1.0 installer on the main branch has the original feature set.

## Upgrade and rollback

1. Back up the whole database and the existing plugin folder as a pair. Keep the backup outside the web root. Check that you can restore it on a disposable site.
2. On a copy with no live data or outgoing mail, record the settings of each form. Submit a fictional quote through 0.1.0. Check the enquiry, recipient and mail outcome.
3. Build with Python 3.9 or newer. Upload `dist/gv-suite-0.2.0.zip` through WordPress, replacing 0.1.0. Activate per site. A schema upgrade adds three stage fields and an index. Existing enquiries start at New.
4. Confirm the old quote still has its original answers and mail outcome. Mark it Contacted. Confirm the count changes and no message is sent. Open the same entry in two tabs, save a different stage in the first and check the second cannot overwrite it with stale data.
5. Test both original shortcodes, a new named copy and the editor block on published pages. Check a paused form disappears and reappears after resuming. Clear any full-page cache and exclude form pages.
6. Before rolling back, stop new submissions and protect any new records. Restore the matching database and plugin backup together. A database restore discards records made after the backup. Check the original pages and inbox before reopening the site. Restoring only the PHP files cannot restore named form or block support.

## Distribution

`python3 tools/build.py` produces the independent ZIP and a development archive. `python3 tools/directory.py` builds a separate WordPress.org review package with the independent update opt-out removed. Both are built from the same allowlist. Only the independent package is intended for manual preview installation.

## Test results

Tested with WordPress 6.6.2 and 7.2, PHP 8.5.9 and MySQL 8.4.2 using local mail interception. On WordPress 7.2 the directory upgrade test retained the existing quote, settings and mail outcome. Checks covered 15 isolated SMTP cases, 60 integration assertions, 16 named form checks, 17 block checks and six HTTP scenarios. The [test guide](../tests/README.md) covers setup. The original [0.1.0 results](verification.md) apply to that release alone.

The supported minimums remain targets. Additional work includes native review of Arabic, assistive technology, third-party mail plugins, hosting caches and real delivery. An administrator must check the recipient and test delivery separately. Free has no checkout, calendar reservation or automated contact campaigns.
