<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 011: how the readers see the links and their copies

State: written on 2026-12-31, not coded. Depends on: 010, 022, 024.
The reports of the readers are [slice 026](026-reports.md).

Each point is **decided** unless marked *proposed*.

## What is known of a link

- **State shown: OK or broken.** The decision of an administrator wins over the
  checker. A link which cannot be checked, or whose state is unknown, is OK until
  something says otherwise. *Proposed:* failing is still OK, and a failure seen
  while capturing (slice 012) counts only once the checker confirms it.
- **Usable copy: yes or no.** There is a copy, and no administrator declared it
  unusable. That of the article, else the latest of the link.

A decision of an administrator stays when the checker disagrees; the
disagreement is shown to them in the link checker.

*Proposed:* "Set aside" (slice 024) becomes the decision "OK": the link goes on
being checked.

## The four cases

| Link | Copy | A click leads to | Menu: see | Menu: tell | Classes |
|---|---|---|---|---|---|
| OK | yes | the address | the copy | broken | `owark-ok owark-has-copy` |
| OK | no | the address | | broken | `owark-ok owark-no-copy` |
| broken | yes | **the copy** | try the address | OK | `owark-broken owark-has-copy` |
| broken | no | the address | | OK | `owark-broken owark-no-copy` |

## Who can do what

| Action | Visitor, logged in or not | Can edit the article | Administrator |
|---|---|---|---|
| See the copy, try the address | yes | yes | yes |
| Say broken or OK | report (026) | report (026) | changes the state |
| Replace the link, in this article | no | yes | yes |
| *Proposed:* declare the copy unusable | no | no | yes |

## In the page

- Every external link which is collected gets an icon before it, discreet, more
  visible when the link is broken. The icon opens the menu.
- Each link carries the classes of its case, for the theme to style. *Proposed
  default:* a broken link without copy is struck through.
- All of this is done **when the page is shown**: the article is not written, and
  a link which answers again is itself again.
- Without JavaScript, the broken links still lead to the copies.
- Not in the feeds, in print, nor in the books of Otherguise.
- The menu can get other entries later (the other copies, the Web Archive).
- *Proposed:* off until turned on in the settings. The links of comments are left
  as they are for now.

## The copies become public

Until now only an administrator sees them. Offering everybody the copy of a page
which is still online publishes the content of others again: its author may ask
for it to be withdrawn.

- The copy says its source and date, is not indexed, and runs no script (as now).
- "Unusable" withdraws it at once.
- [USER_AGENTS.md](../../USER_AGENTS.md) says the copies are private: to change
  with the code.

## To settle while coding

- "Replace" for someone who can edit the article: the page of slice 024, limited
  to that article.
- Pages kept by a cache must be purged when a state changes.
- The menu must work with the keyboard and on a telephone.

## Checks

The four cases for a visitor, an editor and an administrator; feeds and print
untouched; a copy declared unusable is refused to a visitor; on the server, with
a block theme and a cache if there is one.
