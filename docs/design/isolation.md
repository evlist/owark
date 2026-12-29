<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Isolation

Everything here is *proposed*; only the restrictions of the container are coded and tried on a server; **the isolation of the network is not**. The deployment on a given server (network, firewall, resolver, proxy) is decided outside this public repository.

## What differs from browsing

With its sandbox and up to date, the Chromium of the container resists a hostile page almost as well as one used by hand; **one protection less**, the isolation of sites ([slice 007](../slices/007-chromium-updates.md)). The rest of the risk comes from what surrounds it:

- **Its place on the network:** with no flaw at all, a page can make it call internal addresses, and SingleFile reads for the copy resources the page itself may not read. This is what the firewall is for.
- **Nobody watches:** it opens every link, also of an expired domain taken over or of a comment.
- **Updates:** a browser used by hand updates itself; here the container does it, with the Chromium of Debian ([slice 007](../slices/007-chromium-updates.md)).
- **What is beside it:** an escape lands on a server that hosts sites.
- **What becomes of the result:** the copy is shown again by a site.

## The capture container

- Called over a **Unix socket** shared with each caller: it listens on no port and cannot reach its callers over a network. TCP is accepted too (**decided** 2026-12-29), later and if needed ([slice 006](../slices/006-service-tcp.md)); then this protection rests on a firewall.
- Its only network leads outside, plus a DNS resolver. The host and the private, shared and link-local addresses are refused by a firewall, in IPv4 and IPv6, so that this holds after a redirect or a name pointing inside.
- Non-root, read-only file system, no capability, `no-new-privileges`, limits of memory, processes, time, size and concurrent captures.
- **Chromium keeps its sandbox** (so it is launched by us: SingleFile CLI disables it when it launches it); under Docker it needs a wider `seccomp` profile (`singlefile_container/seccomp.json`, tried in the development session).
- No volume of WordPress is mounted.

## Showing a copy

The output is not trusted: if Chromium is compromised, anything can come out. A copy made by SingleFile carries its own policy, which **allows inline scripts**, so it is not enough. The server that shows a copy sends:

```
Content-Security-Policy: sandbox; default-src 'none'; img-src data:; style-src 'unsafe-inline'; font-src data:; media-src data:
X-Content-Type-Options: nosniff
Referrer-Policy: no-referrer
```

ideally from another origin than the site, and in an `<iframe sandbox>` with the "this is an archive" banner around the frame. Quality comes from the capture tool, safety from the headers: they also apply when the copy is opened directly.
