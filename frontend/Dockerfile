# Stage 1: build the Vue app with Node.js.
FROM node:24.22.1-alpine@sha256:06d7adf3e0ef61a13f1d28682726366f97a15aa1888c934d3ecec86c33918b53 AS build

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .

# The API base URL is configuration, not code. "/api" goes through the Nginx proxy below.
ARG VITE_API_URL=/api
ENV VITE_API_URL=${VITE_API_URL}
RUN npm run build

# Stage 2: serve only the static build with Nginx (no node_modules, no Node.js).
# 1.30.9 = latest stable; 1.30.6 is affected by the CVEs ZAP reported (alert 20020).
FROM nginx:1.30.9-alpine@sha256:83cc137be6094da4a311e2882a048eb15d463ff06250f4c05dd611d27468bdce

# BACKEND_UPSTREAM is the Compose service name + port of the Laravel API.
ENV BACKEND_UPSTREAM=backend:8000

# Run the master process as the image's own `nginx` user (uid 101) instead of root:
# pid file to /tmp, drop the `user` directive (only meaningful for root), and give nginx the
# two folders it writes to: its temp/cache dir and conf.d, where the template is rendered at start.
# The digest freezes the base, so Alpine fixes published after it (busybox, ...) are pulled in here.
RUN apk upgrade --no-cache \
    && sed -i -e '/^user /d' -e 's#^pid .*#pid /tmp/nginx.pid;#' /etc/nginx/nginx.conf \
    && chown -R nginx:nginx /var/cache/nginx /etc/nginx/conf.d

COPY docker/security-headers.conf /etc/nginx/snippets/security-headers.conf
COPY docker/default.conf.template /etc/nginx/templates/default.conf.template
COPY --from=build /app/dist /usr/share/nginx/html

USER nginx

# Unprivileged port: a non-root process should not rely on binding below 1024.
EXPOSE 8080
