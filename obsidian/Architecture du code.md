---
tags: [bataille-navale, code]
---
# Architecture du code

Retour : [[00 - Accueil]]

```
.github/workflows/tests.yml                 intégration continue : tests à chaque push (GitHub Actions)
README.md                                   installation, lancement, comptes de démo
app/
  Jeu/                                      règles du jeu → [[Moteur de jeu et IA]]
  Events/                                   événements temps réel (Reverb) → [[Salon et multijoueur]]
  Http/Controllers/PartieController.php    parties (maquettes 07 à 10), contre l'IA et en ligne
  Http/Controllers/SalonController.php     salons multijoueur (maquette 06)
  Http/Controllers/AccueilController.php   menu principal (maquette 03)
  Http/Controllers/BoutiqueController.php  catalogue et achat (maquette 04) → [[Boutique, inventaire et amis]]
  Http/Controllers/ProfilController.php    profil, statistiques, historique (maquette 05)
  Http/Controllers/InventaireController.php  équiper / déséquiper une arme
  Http/Controllers/AmiController.php       demandes d'amis
  Http/Controllers/PresenceController.php  heartbeat de toutes les pages (POST /presence) → [[Chrono et déconnexion]]
  Http/Middleware/NoterActivite.php         note l'activité du joueur (statut « en ligne »), 1 écriture / minute max
  Http/Requests/Auth/LoginRequest.php       connexion par pseudo OU email
  Models/                                   1 modèle par entité du [[MCD]]
config/jeu.php                              réglages : durée du tour et du placement, heartbeat, délais de déconnexion et d'abandon
database/
  migrations/                               tables (MLD)
  seeders/CatalogueSeeder.php               bateaux, armes, séries
  seeders/DatabaseSeeder.php                données de démo : 5 comptes, parties jouées par le moteur, amis, salon
resources/
  css/app.css                               classes .panneau et .titre-section
  js/app.js                                 démarre Alpine, enregistre les composants
  js/echo.js                                connexion Reverb
  js/jeu/                                   la 3D → [[Three.js expliqué]] (+ attente.js : écran d'attente en ligne)
  js/jeu/chronoPlacement.js                 compte à rebours du placement (partagé par placement.js et attente.js)
  js/presence.js                            retour sur l'onglet (heartbeat immédiat) et fermeture de page (keepalive) → [[Chrono et déconnexion]]
  js/multijoueur/                           salon.js (page du salon, inviter un ami), invitations.js (encart d'invitation + heartbeat du site)
  views/
    auth/login.blade.php, register.blade.php    maquettes 01 et 02
    accueil.blade.php                           maquette 03
    boutique.blade.php                          maquette 04
    profil.blade.php                            maquette 05 (3 onglets Alpine)
    partials/messages.blade.php                 messages flash succès / erreur
    regles.blade.php
    salons/index.blade.php, show.blade.php      maquette 06 (liste / création, puis le salon)
    salons/partials/invitations.blade.php       encart des invitations (inclus dans layouts/app)
    jeu/placement.blade.php                     maquette 07
    jeu/attente.blade.php                       attente des autres joueurs (en ligne)
    jeu/partie.blade.php                        maquette 08
    jeu/victoire.blade.php, defaite.blade.php   maquettes 09 et 10
    jeu/sans-vainqueur.blade.php                partie abandonnée par tous
    jeu/partials/                               morceaux communs (gains, stat, chrono-placement)
    layouts/                                    gabarits app / guest / navigation
routes/web.php                              toutes les pages
routes/channels.php                         qui peut écouter quel canal Reverb
routes/console.php                          commande parties:verifier-chronos (planifiée chaque minute) : placements expirés, parties abandonnées, tours expirés
tailwind.config.js                          charte graphique (couleurs blanc, bleu, vif, encre, braise)
tests/Feature/                              tests automatiques (149), dont ChronoPlacementTest, PartieAbandonneeTest,
                                            MiseEnVeilleTest, RobustesseTest, DemoSeederTest
docs/                                       MCD.md, MCD.drawio, captures/ (captures d'écran du README)
```

## Charte graphique
| Nom | Couleur | Usage |
|---|---|---|
| bleu | `#a9d3df` | fond des pages (bleu pastel) |
| blanc | `#f3efe6` | panneaux, textes sur la mer (blanc cassé) |
| vif | `#d81b74` | ce qui attire l'œil : jouer, à toi, touché (rose) |
| encre | `#0b2f3d` | textes |
| braise | `#9d0f50` | le rose foncé, lisible en petit texte |

Polices : **Archivo** (texte), **Archivo Black** (grands titres et lettres 3D). Pas de barre de navigation.

## Gameplay codé
- Courbe d'XP : `User::xpRequise()` → `100 × n^1,5` ; `User::gagnerXp()` gère les montées de plusieurs niveaux
- Taille de grille en équipe : `Partie::tailleGrillePour(n)` → `ceil(10 × √n)` (1v1 = 10, 2v2 = 15, 16v16 = 40)
- Chrono de tour : `MoteurDeJeu::debutDeTour()` (échéance `parties.fin_tour_at`), `MoteurDeJeu::tempsEcoule()` (verrou, idempotent) → [[Chrono et déconnexion]]
- Déconnexion : `Participant::estDeconnecte()`, `MoteurDeJeu::reclamerForfait()`, `Salon::retirerLesInactifs()`, accesseur `User::presence`
- Brouillage contre un humain : `effets.tirs_brouilles`, masqué dans `EtatPartie::pour()`
- Chrono de placement : `parties.fin_placement_at`, `MoteurDeJeu::placementExpire()` (verrou, idempotent), route `parties.placement.expire`
- Partie abandonnée : `MoteurDeJeu::terminerSiAbandonnee()` → `cloturer(null)` (fin sans vainqueur)
- Départ signalé : `User::signalerDepart()`, `Participant::signalerDepart()` (antidate le dernier signe de vie, 10 s de grâce)
- Révélations d'équipe : `EtatPartie` fusionne les `effets.revelees` des coéquipiers
- Salon privé : `salons.est_prive`, `Salon::creerPar($hote, $taille, $estPrive)`, filtré dans `SalonController::index`
