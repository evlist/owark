# SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
# SPDX-License-Identifier: GPL-3.0-or-later

FROM node:24-trixie-slim@sha256:fc3d17e5f2086c620cceb5410af6a7b1e44e6e3079865fbd991101784c896fe6

ENV PLAYWRIGHT_BROWSERS_PATH=/opt/browsers
WORKDIR /app
COPY package.json package-lock.json ./
# The version of Chromium is the one of playwright-core.
RUN npm ci --omit=dev \
	&& npx playwright-core install --with-deps --only-shell chromium \
	&& rm -rf /var/lib/apt/lists/* /root/.npm
# Where the socket of the service is, usually a volume.
RUN mkdir -p /run/owark && chown node:node /run/owark && chmod 755 /run/owark
COPY src ./src
COPY test ./test

USER node
ENV HOME=/tmp
ENTRYPOINT ["node", "/app/src/cli.mjs"]
