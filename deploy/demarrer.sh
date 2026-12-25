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
# Cache du navigateur : les fichiers de build/ changent de nom à chaque version, on les garde un an.
# Modèles 3D, sons et images gardent leur nom : une journée.
export CADDY_SERVER_EXTRA_DIRECTIVES='
	@compiles {
		path /build/assets/*
		file
	}
	header @compiles Cache-Control "public, max-age=31536000, immutable"
	@medias {
		path /modeles/* /sons/* /images/*
		file
	}
	header @medias Cache-Control "public, max-age=86400"
'
exec frankenphp run --config /etc/caddy/Caddyfile
