# Checking the free edition

From the source directory, run these local checks with PHP 8.1 or later, Python 3.9 or later and Node.js.

```sh
find gv-suite tests -type f -name '*.php' -print0 | xargs -0 -n1 php -l
node --check gv-suite/assets/forms.js
node --check gv-suite/assets/block.js
php tests/smtp.php
python3 tests/build_test.py
python3 tools/build.py
python3 tools/directory.py
```

The SMTP test uses stand-ins for the mail transport. It opens no socket. The build test inserts fake private files into a temporary copy and checks the archive contents, reproducibility and rejection of unsafe inputs.

## WordPress tests

**Use an empty, disposable local site only.** Tests write settings, submit enquiries and remove fixtures. Never run them on a site with customer data. Do not copy the test directory to a web-accessible location.

1. Install a fresh, single-site WordPress with a local MySQL or MariaDB database. Use an explicit loopback URL such as `http://127.0.0.1:8080` for both home and site URL, default English and plain permalinks. Set `WP_ENVIRONMENT_TYPE` to `local` in the test configuration. Disable external mail in PHP (for example, `sendmail_path=/bin/false`) and external network traffic. Do not define SMTP settings.
2. Start a local PHP web server serving that installation, ideally with multiple workers. The web server and CLI must share access to a private temporary directory outside the web root. Put WP-CLI on PATH. Run the commands below from the test WordPress root, setting `SOURCE` to the absolute community source directory.
3. Use a fresh administrator with a working local login. Set `GV_ADMIN` and `GV_ADMIN_PASS` in the shell environment without checking them into source control. Leave all other plugins off and remove any unrelated must-use plugins from this disposable fixture.

```sh
export GV_URL='http://127.0.0.1:8080'
export GV_TEST_DISPOSABLE=yes
wp plugin install "$SOURCE/dist/gv-suite-0.2.0.zip" --activate
wp eval-file "$SOURCE/tests/integration.php"
wp eval-file "$SOURCE/tests/custom-forms.php"
wp eval-file "$SOURCE/tests/block.php"
python3 "$SOURCE/tests/web_flow.py"
unset GV_ADMIN_PASS GV_TEST_DISPOSABLE
```

The integration suite tests storage, handoff, recovery, retention, privacy, local provider permissions and failure handling. The HTTP flow logs in, creates a temporary page and installs a temporary must-use plugin to intercept WordPress mail. It exercises simultaneous submissions, a simulated rejection, an explicit retry, admin access, module switches and template editing. No external mail should leave the test machine. Discard the entire site when testing is complete, especially if a check was interrupted.

## Manual release checks

- Tab through the dashboard, form editor and public forms using just the keyboard. Check focus visibility, labels, inline error announcements, narrow screens and zoom.
- Compare automatic, dark and light appearance with English and Arabic users. Confirm the site language applies to visitors.
- Send to a local SMTP sandbox with a trusted TLS certificate to test your actual mail stack. Verify the destination separately from handoff.
- Test your own theme, caching setup, backup and restore path, and coexistence with any other mail plugin before live use.
