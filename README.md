# Bataille Navale

Application web de Bataille Navale (Laravel 11 + Laravel Reverb), avec progression, armurerie, séries de tirs et mode équipe jusqu'au 16v16.

## Organisation des branches

- `main` : branche stable
- `feature/<sujet>` : nouvelle fonctionnalité (ex. `feature/mcd`, `feature/socle-laravel`)
- `fix/<sujet>` : correction de bug

Notes du projet (coffre Obsidian) : dossier [`obsidian/`](obsidian/00%20-%20Accueil.md).

## Stack

- **Backend** : Laravel 11, authentification Breeze (Blade)
- **Temps réel** : Laravel Reverb + Laravel Echo
- **Front** : Blade + Tailwind CSS + Alpine.js
- **3D** : Three.js (`resources/js/jeu/`)
- **BDD** : MySQL (SQLite possible en local)

## Installation

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
php artisan reverb:install   # génère les clés REVERB_*
```

Créer la base `bataille_navale` dans MySQL, puis :

```bash
php artisan migrate --seed
```

## Lancer le projet

3 terminaux :

```bash
php artisan serve          # le site : http://localhost:8000
npm run dev                # Vite (JS / CSS)
php artisan reverb:start   # serveur WebSocket pour le temps réel (salon, 1v1 en ligne, équipes)
```

Pas besoin de `php artisan queue:work` : les événements temps réel sont envoyés immédiatement (`ShouldBroadcastNow`).

Facultatif en dev : `php artisan schedule:work` lance la commande `parties:verifier-chronos` chaque minute (elle fait passer les tours dont le chrono est écoulé quand plus personne n'a la page ouverte ; en temps normal, ce sont les navigateurs qui s'en chargent). Réglages du chrono et de la déconnexion : `config/jeu.php` (variables `JEU_*`).

Pour jouer en ligne en local, ouvrir deux navigateurs (ou une fenêtre privée), un par compte, puis **Multijoueur** → créer un salon → partager le code.

Comptes de test : `Amiral` / `password` (niveau 5) et `Moussaillon` / `password`.

## Tests

```bash
php artisan test
```
