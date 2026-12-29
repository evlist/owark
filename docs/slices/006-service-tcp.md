<!--
SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
SPDX-License-Identifier: GPL-3.0-or-later
-->

# Slice 006: the service over TCP

State: **later, if needed; nothing coded.** Depends on: 003. It would allow the service to run **on another machine**, which also isolates it better.

*Proposed:*

- The same requests as on the socket, turned on by a setting; the socket stays the default.
- **A shared secret is mandatory**, read from a file, never in the repository: the service refuses to listen on TCP without it.
- Between machines the traffic is encrypted by a reverse proxy or a tunnel, not by the container.
- On the same machine as the caller, a firewall rule lets the container only answer it.
