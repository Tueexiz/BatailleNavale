#!/bin/sh
# Démarrage du site : base créée et mise à jour, puis serveur web.
# Les comptes de démonstration (mot de passe « password ») ne sont jamais installés en ligne.
set -e
[ -f "$DB_DATABASE" ] || touch "$DB_DATABASE"
php artisan migrate --force
# Catalogue (bateaux, armes, séries) : une seule fois, il ne se réinstalle pas par-dessus.
if [ "$(php -r 'echo (new PDO("sqlite:".getenv("DB_DATABASE")))->query("select count(*) from armes")->fetchColumn();')" = 0 ]; then
  php artisan db:seed --class=CatalogueSeeder --force
fi
php artisan view:cache
exec frankenphp run --config /etc/caddy/Caddyfile
