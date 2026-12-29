<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 004: isolated deployment

State: **written, to be validated; nothing coded.** Depends on: 003. Everything here is *proposed*; the design is in [`../design/isolation.md`](../design/isolation.md).

## Goal

The service runs on a server where it can reach the public web and nothing else.

## Content

- A Compose file for a server: the restrictions of slices 001, 003 and 007 (the egress also reaches the Debian mirrors), a network of its own where it is the only client besides its DNS resolver, the socket volume, restart policy and health check.
- Firewall rules, IPv4 and IPv6, refusing the host and the private, shared and link-local addresses.
- The second instance, without network, for the old archives.
- A **check script**, run from the container, that must fail to reach the host, a private address, another container and the metadata addresses, and succeed to reach a public site; run again after a restart of Docker and of the machine.

## Where things go

**Decided** (2026-12-29):

| What | Where |
|---|---|
| Code, parameterized Compose file, check script, `.env.example` with made-up values | this public repository |
| Values of a server (network names, subnets, paths, resolver) | untracked `.env` and `compose.override.yaml` in the clone on the server, saved with the server's backups |
| Firewall and resolver configuration | a private repository |
| Secrets (none before slice 006) | a file of mode 600 |

The check script reads the addresses it must not reach from those values. The isolation must hold even for someone who knows them. The firewall and the resolver are decided with the infrastructure conversation before anything is applied.

## Tests

The check script, on the server. Nothing of this slice can be fully tried in a development session.
