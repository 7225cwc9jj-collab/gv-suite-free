# Contributing to GV Suite

Start from this free source tree. Create a small change with an example of the behaviour it improves. Run the [checks](tests/README.md) and include the WordPress and PHP versions you tested.

## Your first contribution

Browse the [open tasks](ROADMAP.md#help-wanted-today). You can contribute without writing code. Try the task on a test site or in the [browser demo](https://github.com/7225cwc9jj-collab/gv-suite-free/tree/main/site), state which one you used and leave a short report on the issue. Include the exact steps and result. A report that confirms something works is valuable too.

For code or documentation, comment on an issue to coordinate, fork the repository, create a branch from the relevant version and submit a small pull request linked to the issue. Include a failing case and the result after your change when fixing a bug. A maintainer will check the steps, review privacy and compatibility, and explain the decision on the issue. If you want credit, specify your public handle.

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
