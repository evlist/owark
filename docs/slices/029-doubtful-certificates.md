<!--
SPDX-FileCopyrightText: 2027 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 029: pages whose certificate cannot be verified

State: written on 2027-01-01, not coded.

Depends on: 003 (the service), 009 and 010 (the copies), 011 (what readers see).
Validating one copy shares its ground with 015.

Today a capture fails when the certificate of a site is not accepted. Old and
small sites often let theirs expire: a copy with a warning is worth more than no
copy.

## The risk

Without a valid certificate nothing proves who answered. The copy may be of
another content: put in the way by someone on the network or, more often, served
by a parked domain, a new owner, or the default site of a host.

## What is accepted

- **Decided:** expired and self-signed certificates are accepted.
- **Decided:** so are certificates for another name; their copies are
  **doubtful**, and readers see them only after an administrator validated them.
- **Decided:** in every case, the metadata of the copy keeps what was wrong.
- **Proposed:** the other copies accepted this way are shown, saying "the
  certificate of the site could not be verified".
- **Proposed:** a revoked certificate is still refused.
- **Proposed:** an option, off until turned on.

## The capture

- First as today. Only after a certificate error, once more without
  verification.
- Chromium names one error only: expired *and* for another name must be found
  doubtful. The name is checked from the certificate itself, whatever the error.
- In `meta.json`: the errors, and of the certificate its subject, names, issuer
  and dates; also the other hosts whose files were taken without verification.
- Accepting errors holds for the whole page, its images, styles and scripts
  included: a file from a host with a certificate for another name makes the copy
  doubtful too (**proposed**).
- The service only does it when the request asks for it.

## Doubtful copies

- Kept like the others, marked in the table and in the Archives page, with a
  filter.
- Not shown, nor their thumbnail, to who is not an administrator; the link is as
  if it had no copy (a broken one does not lead to it).
- An administrator sees it, then validates it or erases it. A validated copy is
  shown with the warning. A later copy of the same page is judged anew.
- WP-CLI: list and validate.

## Not in this slice

- The link checker: what it says of such a site does not change.
- Old protocols and ciphers that Chromium refuses.

## Checks

With a test server: expired, self-signed, another name, both expired and another
name, a file from such a host; off by default; a doubtful copy refused to a
visitor, by its address too, until validated.
