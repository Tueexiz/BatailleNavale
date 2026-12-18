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

Lancer (3 terminaux) :

```bash
php artisan serve
npm run dev
php artisan reverb:start
```

Comptes de test : `Amiral` / `password` (niveau 5) et `Moussaillon` / `password`.

## Tests

```bash
php artisan test
```
