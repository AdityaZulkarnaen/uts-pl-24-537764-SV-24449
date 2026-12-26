# syntax=docker/dockerfile:1

# Image dikunci dengan tag versi + digest (tag bisa dipindah, digest tidak).

# Stage 1: build aplikasi Vue dengan Node.js (tidak ikut ke image akhir)
FROM node:22.23.4-alpine@sha256:0e1754758c2df4cfa3e68d59e2e1b7374bb7fd9ea6328eaaacf15cc934af8202 AS build

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci

COPY . .

# Relative by default: Nginx below proxies /api to the backend service.
ARG VITE_API_BASE_URL=/api
ENV VITE_API_BASE_URL=${VITE_API_BASE_URL}

RUN npm run build

# Stage 2: sajikan hasil build dengan Nginx (tanpa node_modules), non-root.
# nginxinc/nginx-unprivileged tidak dipakai karena rilisnya tertinggal
# (1.30.6 masih membawa 4 CVE CRITICAL nginx yang sudah ditambal di 1.30.7+).
FROM nginx:1.30.9-alpine@sha256:83cc137be6094da4a311e2882a048eb15d463ff06250f4c05dd611d27468bdce

# Agar master process bisa jalan sebagai user nginx (uid 101), bukan root:
# - hapus direktif `user` (hanya berlaku untuk root),
# - pid file dan file sementara dipindah ke /tmp,
# - /var/cache/nginx dan /etc/nginx/conf.d (tujuan render template oleh
#   entrypoint) dimiliki user nginx.
# apk upgrade: tambalan paket Alpine yang sudah rilis tapi belum masuk image dasar.
RUN apk upgrade --no-cache \
    && sed -i '/^user /d' /etc/nginx/nginx.conf \
    && sed -i 's,^pid .*;,pid /tmp/nginx.pid;,' /etc/nginx/nginx.conf \
    && sed -i '/^http {/a \    client_body_temp_path /tmp/client_temp;\n    proxy_temp_path /tmp/proxy_temp;\n    fastcgi_temp_path /tmp/fastcgi_temp;\n    uwsgi_temp_path /tmp/uwsgi_temp;\n    scgi_temp_path /tmp/scgi_temp;' /etc/nginx/nginx.conf \
    && chown -R nginx:nginx /var/cache/nginx /etc/nginx/conf.d

# Backend address inside the Docker Compose network (service name, not an IP).
ENV API_UPSTREAM=http://backend:8000

# Template dan file statis tetap milik root (hanya dibaca), sehingga proses
# nginx tidak bisa mengubah halaman yang ia sajikan.
COPY nginx/default.conf.template /etc/nginx/templates/default.conf.template
COPY --from=build /app/dist /usr/share/nginx/html

USER nginx

# Port di atas 1024: user non-root tidak boleh bind ke port 80.
EXPOSE 8080
