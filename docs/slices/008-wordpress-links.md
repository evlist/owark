<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 008: the WordPress plugin collects the links

State: **written, to be validated; nothing coded.** Depends on: 003. Everything here is *proposed* unless marked otherwise.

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
