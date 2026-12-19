# ==========================================
# Stage 1: Build the Vue.js frontend with Vite (Alpine, pinned version)
# ==========================================
FROM node:20.19.0-alpine AS builder

WORKDIR /app

# Copy dependency manifests first for layer caching
COPY package*.json ./
RUN npm ci

# Copy application source code
COPY . .

# Set API base URL environment variable for Vite build
ARG VITE_API_BASE_URL=/api
ENV VITE_API_BASE_URL=$VITE_API_BASE_URL

# Build for production
RUN npm run build

# ==========================================
# Stage 2: Serve static files using unprivileged Nginx (non-root)
# ==========================================
FROM nginxinc/nginx-unprivileged:1.27.5-alpine AS runner

# Jalankan apk upgrade sebagai root untuk menambal kerentanan OS, lalu kembali ke non-root
USER root
RUN apk upgrade --no-cache \
    && rm -rf /var/cache/apk/*

# Salin hasil build dan konfigurasi dengan kepemilikan nginx
COPY --chown=nginx:nginx --from=builder /app/dist /usr/share/nginx/html
COPY --chown=nginx:nginx nginx.conf /etc/nginx/conf.d/default.conf

# Jalankan container sebagai user non-root
USER nginx

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=10s --retries=3 \
    CMD wget -qO- http://127.0.0.1:8080/ >/dev/null || exit 1

CMD ["nginx", "-g", "daemon off;"]
