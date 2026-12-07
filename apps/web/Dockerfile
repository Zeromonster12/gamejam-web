# syntax=docker/dockerfile:1

FROM node:22-alpine AS builder
WORKDIR /app
ENV NEXT_TELEMETRY_DISABLED=1
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
ARG SITE_URL=http://localhost
ENV SITE_URL=$SITE_URL
RUN npm run build

FROM httpd:2.4-alpine AS runner
RUN sed -i \
      -e 's/^Listen 80$/Listen 3000/' \
      -e 's/^#\(LoadModule rewrite_module\)/\1/' \
      -e 's/^#\(LoadModule headers_module\)/\1/' \
      -e 's/^#\(LoadModule deflate_module\)/\1/' \
      -e 's/^ServerTokens .*/ServerTokens Prod/' \
      conf/httpd.conf \
 && printf '%s\n' \
      'ServerName localhost' \
      'ServerTokens Prod' \
      'ServerSignature Off' \
      'PidFile /tmp/httpd.pid' \
      '<Directory "/usr/local/apache2/htdocs">' \
      '  AllowOverride All' \
      '  Require all granted' \
      '</Directory>' >> conf/httpd.conf \
 && rm -rf htdocs/*
COPY --from=builder --chown=root:root /app/out/ htdocs/
USER www-data
EXPOSE 3000
HEALTHCHECK --interval=30s --timeout=5s --start-period=5s --retries=3 \
  CMD wget -qO- http://127.0.0.1:3000/robots.txt >/dev/null || exit 1
