# Image de production : interface compilée, dépendances PHP, puis FrankenPHP (serveur web + PHP).
# Le contexte est la racine du dépôt : voir docker-compose.yml.
FROM node:22-alpine AS interface
WORKDIR /src
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
# Adresse publique du temps réel (Reverb), écrite dans le JavaScript au moment de la compilation.
ARG DOMAINE
ENV VITE_REVERB_APP_KEY=bataille-navale VITE_REVERB_HOST=$DOMAINE VITE_REVERB_PORT=443 VITE_REVERB_SCHEME=https
RUN npm run build

FROM composer:2 AS dependances
WORKDIR /src
COPY . .
RUN composer install --no-dev --no-interaction --no-progress --no-scripts --prefer-dist --optimize-autoloader --ignore-platform-req=ext-pcntl

FROM dunglas/frankenphp:1-php8.3
RUN install-php-extensions pcntl opcache \
 && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && useradd --uid 1000 app \
 && setcap -r /usr/local/bin/frankenphp \
 && mkdir -p /donnees && chown -R app:app /donnees /config/caddy /data/caddy
WORKDIR /app
COPY --chown=app:app --from=dependances /src /app
COPY --chown=app:app --from=interface /src/public/build /app/public/build
ENV SERVER_NAME=:8000
USER app
RUN php artisan package:discover --ansi
CMD ["sh", "deploy/demarrer.sh"]
