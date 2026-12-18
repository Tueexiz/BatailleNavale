# Bataille Navale

Application web de **bataille navale** en français, jouable contre une IA ou en ligne, du **1v1 jusqu'au 16v16** en équipes.

Au-delà du jeu classique : progression (niveaux, expérience, pièces), boutique et armurerie (armes spéciales montées sur les navires), séries de tirs, caisses à ramasser, amis, salons publics ou privés, chrono par tour et gestion des déconnexions. L'affichage du plateau est en 3D (Three.js) et le multijoueur est en temps réel (WebSocket).

![Bataille en cours](docs/captures/09-bataille-en-cours.png)

## Lancement rapide sous Windows (un double-clic)

1. Installer **Laragon Full** (PHP 8.3, Composer et Node.js inclus), puis *Menu > Outils > Path > Ajouter Laragon au Path*.
2. Cloner le dépôt (ou `git pull` s'il est déjà cloné).
3. **Double-cliquer sur `LANCER.bat`** à la racine du projet.

Le script `scripts/lancer-windows.ps1` :
- vérifie les outils ;
- met le code à jour ;
- crée le `.env` (base SQLite, rien à configurer) ;
- installe les dépendances ;
- crée la base de démo ;
- compile le front ;
- ouvre 3 fenêtres : site, Reverb, chronos ;
- ouvre le navigateur sur http://localhost:8000.

Les fois suivantes, il garde la base existante. Pour repartir de zéro, lancer `LANCER.bat -Reinitialiser`. Pour arrêter, fermer les 3 fenêtres « Bataille Navale ».

## Sommaire

1. [Fonctionnalités](#fonctionnalités)
2. [Stack technique](#stack-technique)
3. [Prérequis](#prérequis)
4. [Installation pas à pas](#installation-pas-à-pas)
5. [Installation sous Windows (Laragon / XAMPP)](#installation-sous-windows-laragon--xampp)
6. [Lancer le projet](#lancer-le-projet)
7. [Comptes de démonstration](#comptes-de-démonstration)
8. [Structure du code](#structure-du-code)
9. [Tests et intégration continue](#tests-et-intégration-continue)
10. [Réglages du jeu](#réglages-du-jeu)
11. [Captures d'écran](#captures-décran)
12. [Documentation du projet](#documentation-du-projet)

## Fonctionnalités

- **Partie contre l'IA** : l'IA chasse intelligemment (elle cherche au hasard, puis vise autour d'une touche pour couler le navire).
- **Multijoueur en ligne** : salons de 1v1 à 16v16, code de salon à partager, salon **public** (visible dans la liste) ou **privé** (accessible seulement par code ou invitation).
- **Invitations** : inviter un ami en ligne depuis sa liste d'amis, ou n'importe quel joueur par son pseudo. L'invitation s'affiche sur toutes les pages du site.
- **Placement** : placement manuel ou aléatoire de la flotte, avec un **chrono de placement**. À zéro, les flottes non validées sont placées au hasard et la bataille commence.
- **Chrono par tour** : si un joueur ne tire pas à temps, son tour passe. Après plusieurs tours manqués, il est considéré comme parti.
- **Déconnexion** : détection des joueurs absents (signal de présence régulier, mise en veille du navigateur, fermeture de l'onglet). Une partie abandonnée par tous se termine **sans vainqueur**.
- **Équipes** : les coéquipiers partagent ce qu'ils découvrent (sonar, détection).
- **Séries de tirs** : enchaîner les touches déclenche des bonus (éclaireurs, brouillage radar, barrage, pression).
- **Brouillage** : l'adversaire brouillé ne voit plus le résultat de ses tirs pendant un tour.
- **Progression** : expérience, niveaux, pièces gagnées en fin de partie.
- **Boutique et inventaire** : acheter des armes et les monter sur ses navires.
- **Amis** : demandes d'amis, statut en ligne / en partie.
- **Profil** : statistiques (victoires, défaites, précision, meilleure série…) et historique des parties.

## Stack technique

| Rôle | Outil |
|---|---|
| Backend | **Laravel 11** (PHP 8.3), authentification Breeze (Blade) |
| Temps réel | **Laravel Reverb** (serveur WebSocket) + **Laravel Echo** (côté navigateur) |
| Front | **Blade** + **Tailwind CSS** + **Alpine.js** |
| 3D | **Three.js** (`resources/js/jeu/Scene3D.js`) |
| Base de données | **MySQL** (ou **SQLite** en local) |
| Outils | Composer, Node.js / npm, Vite |
| Tests | PHPUnit (`php artisan test`), GitHub Actions |

Principe important : **c'est le serveur qui décide**. Le navigateur envoie seulement des intentions (« je tire en B4 ») ; le serveur vérifie, calcule le résultat, l'enregistre puis le diffuse à chaque joueur, en filtrant ce qu'il a le droit de voir. Un joueur ne peut donc pas tricher en modifiant le JavaScript.

## Prérequis

- **PHP 8.3** avec les extensions `mbstring`, `pdo_mysql` (ou `pdo_sqlite`), `bcmath`, `intl`, `openssl`
- **Composer** 2
- **Node.js** 20 ou plus, avec **npm**
- **MySQL** 8 (ou MariaDB) — ou simplement **SQLite** pour tester en local
- **Git**

## Installation pas à pas

```bash
# 1. Récupérer le projet
git clone <url-du-depot> BatailleNavale
cd BatailleNavale

# 2. Installer les dépendances PHP et JavaScript
composer install
npm install

# 3. Créer le fichier de configuration
cp .env.example .env
php artisan key:generate
php artisan reverb:install      # remplit les clés REVERB_* dans .env (répondre « non » s'il propose d'installer autre chose)
```

### 4. Choisir la base de données

**Option A — MySQL** (configuration par défaut du `.env`) : créer une base vide `bataille_navale`, puis vérifier dans `.env` :

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=bataille_navale
DB_USERNAME=root
DB_PASSWORD=
```

**Option B — SQLite** (aucun serveur à installer) : dans `.env`, remplacer le bloc `DB_*` par :

```dotenv
DB_CONNECTION=sqlite
```

puis créer le fichier vide `database/database.sqlite` (sous Linux / macOS : `touch database/database.sqlite`).

### 5. Créer les tables et les données de démonstration

```bash
php artisan migrate --seed
```

Pour repartir de zéro plus tard : `php artisan migrate:fresh --seed`.

## Installation sous Windows (Laragon / XAMPP)

### Avec Laragon (recommandé)

1. Installer **Laragon** (version « Full ») : il fournit PHP, MySQL, Composer et Node.js. Vérifier dans *Menu → PHP → Version* que **PHP 8.3** est sélectionné.
2. Cloner le projet dans `C:\laragon\www\BatailleNavale`.
3. Ouvrir le **terminal de Laragon** (bouton *Terminal*) dans ce dossier, puis :
   ```bat
   composer install
   npm install
   copy .env.example .env
   php artisan key:generate
   php artisan reverb:install
   ```
4. Cliquer sur **Start All** (démarre MySQL), puis *Menu → MySQL → Create database* : `bataille_navale`.
5. Lancer `php artisan migrate --seed`.

### Avec XAMPP

1. Installer **XAMPP** avec **PHP 8.3**, puis installer séparément **Composer** (installateur Windows) et **Node.js** (version LTS).
2. Dans `C:\xampp\php\php.ini`, vérifier que ces lignes ne sont **pas** commentées (pas de `;` devant) : `extension=intl`, `extension=mbstring`, `extension=pdo_mysql`, `extension=openssl`.
3. Démarrer **MySQL** depuis le panneau XAMPP, puis créer la base `bataille_navale` dans phpMyAdmin (`http://localhost/phpmyadmin`).
4. Dans un terminal (PowerShell ou *cmd*) ouvert dans le dossier du projet :
   ```bat
   composer install
   npm install
   copy .env.example .env
   php artisan key:generate
   php artisan reverb:install
   php artisan migrate --seed
   ```

> Sous Windows, on n'utilise **pas** Apache pour le site : `php artisan serve` suffit (voir ci-dessous). Si `php` n'est pas reconnu, ajouter `C:\xampp\php` à la variable d'environnement `PATH`.

## Lancer le projet

Ouvrir **4 terminaux** dans le dossier du projet :

```bash
php artisan serve           # 1. le site : http://localhost:8000
npm run dev                 # 2. Vite : compile le JS et le CSS à la volée
php artisan reverb:start    # 3. le serveur WebSocket (salons, parties en ligne, invitations)
php artisan schedule:work   # 4. les tâches planifiées (chronos, abandons)
```

À quoi sert chaque commande :

- `php artisan serve` : le serveur web PHP de développement.
- `npm run dev` : Vite recompile le JavaScript et le CSS à chaque modification. (En production : `npm run build` une seule fois.)
- `php artisan reverb:start` : le serveur temps réel. Sans lui, le jeu contre l'IA marche, mais pas le multijoueur.
- `php artisan schedule:work` : lance chaque minute la commande `parties:verifier-chronos`. Elle fait avancer les parties dont **plus personne n'a la page ouverte** : placement expiré, tour expiré, partie abandonnée par tous. Quand les joueurs sont présents, ce sont leurs navigateurs qui préviennent le serveur, donc cette commande est un filet de sécurité.

Pas besoin de `php artisan queue:work` : les événements temps réel sont envoyés tout de suite (`ShouldBroadcastNow`).

**Jouer en ligne en local** : ouvrir deux navigateurs (ou une fenêtre normale + une fenêtre privée), se connecter avec deux comptes différents, puis **Multijoueur → Créer un salon** et partager le code (ou inviter l'autre compte depuis la liste d'amis).

## Comptes de démonstration

Créés par `php artisan migrate --seed` (fichier `database/seeders/DatabaseSeeder.php`). On se connecte avec le **pseudo** ou l'**e-mail**. Mot de passe pour tous : **`password`**.

| Pseudo | E-mail | Ce qu'il montre |
|---|---|---|
| **Amiral** | amiral@test.fr | Niveau 5, 3 000 pièces, 3 armes, historique de parties, amis, une demande d'ami reçue |
| **Moussaillon** | moussaillon@test.fr | Débutant, ami d'Amiral et de Corsaire |
| **Corsaire** | corsaire@test.fr | Niveau 3, une arme, attend dans un salon public 2v2 |
| **Vigie** | vigie@test.fr | A envoyé une demande d'ami à Amiral |
| **Sirène** | sirene@test.fr | Attend dans le salon public 2v2, a reçu une demande d'Amiral |

Les parties de l'historique ont réellement été jouées par le moteur de jeu au moment du seed (les statistiques du profil sont donc cohérentes).

## Structure du code

```
app/
├── Jeu/                     ← le cœur du projet (règles du jeu, sans HTML)
│   ├── MoteurDeJeu.php      ← tirs, tours, chronos, fin de partie (transactions + verrous)
│   ├── EtatPartie.php       ← ce que CHAQUE joueur a le droit de voir (anti-triche)
│   ├── Placement.php        ← vérification et placement aléatoire des flottes
│   ├── IntelligenceArtificielle.php
│   └── ArmesSpeciales.php   ← sonar, salve, bordée…
├── Http/Controllers/        ← reçoivent les requêtes, appellent le moteur, renvoient la vue
│   ├── PartieController.php, SalonController.php, PresenceController.php
│   ├── BoutiqueController.php, InventaireController.php, AmiController.php, ProfilController.php
├── Http/Middleware/NoterActivite.php   ← met à jour « dernière activité » du joueur
├── Events/                  ← messages temps réel diffusés par Reverb (TirEffectue, TourPasse…)
└── Models/                  ← Eloquent : User, Partie, Participant, Navire, Tir, Salon…

resources/
├── views/                   ← pages Blade (jeu/, salons/, boutique, profil…)
└── js/
    ├── jeu/                 ← Scene3D.js (Three.js), partie.js, placement.js, attente.js, chronoPlacement.js
    ├── multijoueur/         ← salon.js, invitations.js
    ├── presence.js          ← retour de veille, fermeture d'onglet
    └── echo.js              ← connexion WebSocket (Laravel Echo)

routes/
├── web.php                  ← toutes les URL du site
├── channels.php             ← qui a le droit d'écouter quel canal temps réel
└── console.php              ← commande planifiée parties:verifier-chronos

config/jeu.php               ← réglages du jeu (chronos, délais de déconnexion…)
database/migrations/         ← création des tables (voir docs/MCD.md)
database/seeders/            ← données de démonstration
tests/Feature/               ← tests automatiques
docs/                        ← MCD (Markdown + draw.io) et captures d'écran
obsidian/                    ← notes du projet (coffre Obsidian)
```

## Tests et intégration continue

```bash
npm run build        # les tests affichent des pages : il faut les assets compilés
php artisan test
```

Les tests utilisent une base SQLite en mémoire : ils ne touchent pas à la base de développement. Ils couvrent notamment : parties contre l'IA, parties en ligne et en équipe, chronos (tour et placement), déconnexions et mise en veille, partie abandonnée, salons publics/privés, invitations, boutique, inventaire, amis, profil, progression, seeder de démonstration et une revue de robustesse (un intrus ne peut accéder à aucune route d'une partie qui n'est pas la sienne).

**Intégration continue** : à chaque `push` et chaque *pull request*, GitHub Actions (`.github/workflows/tests.yml`) installe PHP 8.3 et Node 20, installe les dépendances, compile les assets et lance `php artisan test`.

## Réglages du jeu

Tous les réglages sont dans `config/jeu.php` et peuvent être changés dans `.env` :

| Variable | Défaut | Rôle |
|---|---|---|
| `JEU_DUREE_TOUR` | 30 | secondes pour tirer |
| `JEU_DUREE_TOUR_REDUITE` | 10 | secondes pour tirer sous l'effet de la série « Pression » |
| `JEU_DUREE_PLACEMENT` | 90 | secondes pour placer sa flotte en ligne |
| `JEU_INTERVALLE_PRESENCE` | 15 | intervalle du signal « je suis là » du navigateur |
| `JEU_DELAI_INACTIVITE` | 60 | sans signal depuis ce délai → joueur déconnecté |
| `JEU_GRACE_DEPART` | 10 | délai laissé après fermeture d'onglet (pour un simple rechargement) |
| `JEU_TOURS_MANQUES_MAX` | 3 | tours manqués d'affilée avant d'être considéré comme parti |
| `JEU_DELAI_EN_LIGNE` | 120 | délai pour apparaître « en ligne » auprès des amis |
| `JEU_DELAI_ABANDON` | 300 | tous les joueurs absents depuis ce délai → partie terminée sans vainqueur |

## Captures d'écran

| | |
|---|---|
| ![Accueil](docs/captures/01-accueil.png) Accueil | ![Salon privé et invitation d'un ami](docs/captures/03-salon-invitation-envoyee.png) Salon privé, invitation d'un ami |
| ![Chrono de placement](docs/captures/07-attente-chrono.png) Chrono de placement | ![Bataille](docs/captures/09-bataille-en-cours.png) Bataille en 3D |
| ![Victoire](docs/captures/10-victoire.png) Victoire | ![Profil](docs/captures/15-profil.png) Profil et statistiques |

## Documentation du projet

- **MCD** (modèle conceptuel de données) : [`docs/MCD.md`](docs/MCD.md) et le schéma [`docs/MCD.drawio`](docs/MCD.drawio) (à ouvrir avec draw.io / diagrams.net).
- **Notes du projet** (coffre Obsidian) : dossier [`obsidian/`](obsidian/00%20-%20Accueil.md) — choix techniques, architecture, moteur de jeu, temps réel, journal de bord, préparation de l'oral.

### Organisation des branches

- `main` : branche stable
- `feature/<sujet>` : nouvelle fonctionnalité (ex. `feature/finitions`)
- `fix/<sujet>` : correction de bug
