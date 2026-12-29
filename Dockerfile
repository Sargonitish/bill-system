# Stage 1: Build React + TypeScript + Tailwind frontend
FROM node:22-alpine AS frontend-build
WORKDIR /app/frontend
RUN corepack enable
COPY frontend/package.json frontend/pnpm-lock.yaml frontend/pnpm-workspace.yaml ./
RUN pnpm install --frozen-lockfile --config.dangerouslyAllowAllBuilds=true
COPY frontend/ ./
RUN pnpm run build

# Stage 2: PHP 8.3 + Apache production runtime
FROM php:8.3-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libwebp-dev \
    libzip-dev \
    libsqlite3-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j$(nproc) pdo pdo_mysql pdo_sqlite gd zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# PHP production settings
RUN { \
      echo 'date.timezone = Asia/Kolkata'; \
      echo 'upload_max_filesize = 8M'; \
      echo 'post_max_size = 10M'; \
      echo 'memory_limit = 256M'; \
      echo 'session.cookie_httponly = 1'; \
      echo 'session.use_strict_mode = 1'; \
      echo 'session.cookie_samesite = Lax'; \
      echo 'display_errors = 0'; \
      echo 'log_errors = 1'; \
    } > /usr/local/etc/php/conf.d/bakery.ini

WORKDIR /var/www/html

# Copy backend and built frontend
COPY backend/ /var/www/html/backend/
COPY --from=frontend-build /app/frontend/dist/ /var/www/html/public/
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/entrypoint.sh /usr/local/bin/bakery-entrypoint.sh

RUN chmod +x /usr/local/bin/bakery-entrypoint.sh \
    && mkdir -p /var/www/html/backend/storage/backups \
                /var/www/html/backend/storage/sessions \
                /var/www/html/backend/storage/logs \
                /var/www/html/backend/public/uploads \
    && chown -R www-data:www-data /var/www/html/backend/storage /var/www/html/backend/public/uploads

EXPOSE 10000
ENTRYPOINT ["/usr/local/bin/bakery-entrypoint.sh"]
