# Contributing to GV Suite

Start from this free source tree. Create a small change with an example of the behaviour it improves. Run the [checks](tests/README.md) and include the WordPress and PHP versions you tested.

## What belongs here

- Original, maintainable PHP, CSS and JavaScript that can be redistributed under GPL-2.0-or-later. Record the source and licence of any proposed dependency before adding it.
- Accessible interfaces, translatable strings, local operation and clear failure messages. Keep the front end free of unrelated assets.
- Reproducible tests using synthetic visitors, example domains and a local mail catcher.

Keep paid add-ons in separate private repositories. Never merge a private codebase, its history, a client site, exports, secret configuration, research archives or customer data into this project. Update the allowlists in `tools/build.py` deliberately. Review all files and Git history before any public push. Do not submit credentials, unredacted diagnostic reports or private vulnerabilities in public issues. Use a maintainer's private reporting channel.

## Translation changes

The text domain is `gv-suite`. Use literal, complete strings with translator comments where placeholders need context. Preserve placeholder types, order and counts. Source strings are English. Arabic uses six plural forms.

From the repository root with WP-CLI installed, run `wp i18n make-pot gv-suite gv-suite/languages/gv-suite.pot --domain=gv-suite --skip-js`. Update each PO file against the new template and run `wp i18n make-mo gv-suite/languages`. Check the editor, inbox and public form with independent site and admin locales. Confirm fallback when a translation is missing.

## Releases

Update the plugin header, version constant, stable tag and changelog together. Check the installable ZIP on a fresh site using the [test instructions](tests/README.md). Confirm the two archives contain only reviewed files. Publish from a clean community repository with no local or private history. The checks workflow has read-only repository permissions and does not publish anything.
