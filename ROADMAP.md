# GV Suite Free roadmap

Our first goal is simple. If a customer asks for a quote while email is down, the business can still find the request in WordPress.

## Available for testing

[Version 0.1.0](https://github.com/7225cwc9jj-collab/gv-suite-free/raw/refs/heads/main/downloads/gv-suite-0.1.0.zip) includes contact and quote forms, a local inbox, configurable retention and notification retries for confirmed failures. Use a disposable WordPress site with sample data and a mail catcher. [Open the demo source](https://github.com/7225cwc9jj-collab/gv-suite-free/tree/main/site) to try a simulation without installing WordPress.

## In development

| Change | What a tester should be able to do |
| --- | --- |
| Named forms | Set up independent quote forms for two services, pause one and keep the other working. |
| Editor block | Choose an active form in the WordPress editor without copying a shortcode. Keep old shortcodes working. |
| Enquiry follow-up | Find an enquiry by email, update its stage and keep the notification result unchanged. |
| WordPress.org distribution | Reproduce the installable ZIP and verify that an upgrade keeps existing settings and enquiries. Directory review is still ahead. |

## Help wanted today

| If you enjoy… | A small first contribution | What to share |
| --- | --- | --- |
| Testing interfaces | [Use the keyboard and a narrow display](https://github.com/7225cwc9jj-collab/gv-suite-free/issues/1) | Theme, versions and the first point of friction |
| Languages | [Review Arabic labels and validation](https://github.com/7225cwc9jj-collab/gv-suite-free/issues/2) | English source, suggested Arabic and where it appears |
| Writing | [Document full-page caching](https://github.com/7225cwc9jj-collab/gv-suite-free/issues/3) | Steps another site owner can reproduce |
| Code | [Test two forms together](https://github.com/7225cwc9jj-collab/gv-suite-free/issues/4) | A focused test with fixture cleanup |

## What comes next

We want to learn where site owners get stuck before adding features. The next questions are how to review repeat requests without assuming everyone sharing an email address is the same person, how to track follow-ups without sending unwanted messages, and how to make form pages work across more themes and caches.

To propose a change, [describe a real task](https://github.com/7225cwc9jj-collab/gv-suite-free/issues/new?template=idea.md) and how you would know it works. We prioritise data loss, accessibility and reliability. Proposed features can change as we test them.

## Maintainer process

We reproduce reports with synthetic data, document the expected result, then review a small change and its tests. A fix needs a check that would have caught the original problem. We record tested versions and remaining limitations in the release notes. Contributors may request credit under their GitHub handle. Please keep customer data, private configuration and security details out of public discussions.
