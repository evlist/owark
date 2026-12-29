<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 008: the WordPress plugin collects the links

State: **validated and coded on 2026-12-29** (**decided** as written); tried on a throwaway WordPress 7.2, not on a site of Eric's. Depends on: 003.

## Goal

The plugin (in `wordpress/`) knows which links of a site are to be archived. Nothing is captured yet.

## Settings page

| Setting | Default |
|---|---|
| Archive the links of posts and pages (and which content types) | on |
| Archive the links of **published comments** (**decided** that it is a setting) | off |
| Also the address a commenter gives for their site | off |
| Addresses and domains never archived (the site itself by default) | |
| Path of the socket of the service | `/run/owark/owark.sock` |

## Content

- External links are collected when a post is published or updated, and when a comment is approved, never before: a link of a comment is chosen by a stranger.
- A queue: one entry per address, with the contents that cite it and its state.
- A WP-CLI command collects the links of the existing contents, with `--dry-run` and a report; it can be run twice.
- Uninstalling removes the queue and the settings.

## Choices made while coding

- Read only what everybody can read: published posts without password, approved comments on them. A post withdrawn takes the links of its comments with it.
- Kept without the fragment; scheme and host in lower case. Addresses carrying a password, and relative ones, are not kept.
- An address nothing cites any more is forgotten, as long as it was never archived.
- The tables are `owark_links` and `owark_citations`. The table `owark` of the plugin of 2011 to 2020 is never touched: it holds the old archives.
- The path of the socket is a setting, not used yet.

## Not collected

Links that only appear once a post is rendered: embeds (a bare address on its line), shortcodes, blocks built on the server.

## Tried (development session, 2026-12-29)

`sh wordpress/tests/real-wordpress/run.sh`: 28 checks and the command run twice, then uninstall. The settings saved through the form in a browser. Coding standards (`phpcs`) clean. *Not tried:* multisite, a large site, an existing site.
