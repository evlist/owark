# SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
# SPDX-License-Identifier: GPL-3.0-or-later

FROM node:24-trixie-slim@sha256:fc3d17e5f2086c620cceb5410af6a7b1e44e6e3079865fbd991101784c896fe6

# A version of the package, to try the update of an older one.
ARG CHROMIUM_VERSION=
WORKDIR /app
COPY package.json package-lock.json ./
# Chromium is the one of Debian, which the service updates (src/supervisor.mjs).
RUN apt-get update \
	&& apt-get install -y --no-install-recommends \
		chromium${CHROMIUM_VERSION:+=$CHROMIUM_VERSION} \
		${CHROMIUM_VERSION:+chromium-common=$CHROMIUM_VERSION} \
		ca-certificates fonts-liberation fonts-noto-color-emoji fonts-noto-cjk \
	&& rm -rf /var/lib/apt/lists/*
RUN npm ci --omit=dev && rm -rf /root/.npm
# Where the socket of the service is, usually a volume.
RUN mkdir -p /run/owark && chown node:node /run/owark && chmod 755 /run/owark
COPY src ./src
COPY test ./test

USER node
ENV HOME=/tmp
ENTRYPOINT ["node", "/app/src/cli.mjs"]
