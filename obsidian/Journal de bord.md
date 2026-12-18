---
tags: [bataille-navale, journal]
---
# Journal de bord

Retour : [[00 - Accueil]]

## 2026-12-16
**Décisions** : Three.js pour la 3D, Blade + Alpine pour les pages, MySQL, MCD en draw.io → [[Choix techniques]]

**Fait**
- MCD Merise (11 entités, 19 associations) + MLD → [[MCD]]
- Projet Laravel 11 + Breeze (Blade) ; connexion par pseudo ou email
- Migrations et modèles Eloquent ; seeders (5 bateaux, 7 armes, 4 séries)
- Reverb + Echo installés → [[Temps réel avec Reverb]]
- Thème naval sombre ; pages connexion, inscription, accueil, règles
- Prototype 3D du placement : bateaux sur sa grille (R pour tourner, aperçu vert/rouge), caisses sur la grille ennemie, bouton aléatoire → [[Three.js expliqué]]
- 30 tests automatiques OK
- Correctif : les tests utilisent une base SQLite en mémoire (avant, ils vidaient la base de dev)

**Prochaines étapes**
1. Envoyer le placement au serveur et créer une partie contre l'IA
2. Maquette 08 : la partie (tirs, tours, états des cases)
3. Boutique (04) et inventaire (05)
4. Événement `TirEffectue` pour le 1v1 en ligne

## 2026-12-17
- **Décision** : les caisses posées sur la grille adverse sont ramassées par celui qui les a posées (seul à tirer sur cette grille) → [[Règle des caisses]]
- Page Règles et écran de placement mis à jour

### Partie contre l'IA (2026-12-17)
- Moteur de jeu côté serveur (`app/Jeu/`) → [[Moteur de jeu et IA]]
- IA « chasse / cible » ; elle a battu mon script de test qui tirait dans l'ordre (17 touches, 5 navires coulés)
- Bataille 3D (maquette 08) : marqueurs, impacts, coordonnées, jauge de série, compteurs d'armes, journal
- Victoire (09) et défaite (10) avec bilan, butin, caisses et progression de niveau
- Compte test `Amiral` : 3 armes équipées (Salve en croix, Sonar, Bordée) pour voir les armes en action
- Corrigé : précision à 106 % (une arme touche plusieurs cases) → chaque case visée compte comme un tir
- Corrigé : cadrage de la caméra calculé automatiquement selon la taille de l'écran
- 43 tests OK

**Prochaines étapes**
1. Boutique (04) et inventaire / équipement (05)
2. 1v1 en ligne avec Reverb (`TirEffectue`)
3. Salon et amis

### Boutique, inventaire et amis (2026-12-17)
- Boutique (04) : catalogue en cartes, états verrouillée / trop chère / achetable, filtres Alpine, achat en transaction avec `lockForUpdate` → [[Boutique, inventaire et amis]]
- Profil (05) en 3 onglets : statistiques et historique, inventaire (équiper / déséquiper), amis (demande, acceptation, refus, annulation, retrait)
- Règles vérifiées côté serveur : niveau, monnaie, bateau compatible, exemplaire appartenant au joueur ; une demande croisée est acceptée directement
- Navigation : liens Boutique et Profil ; « Paramètres du compte » garde la page Breeze
- 62 tests OK (19 nouveaux)

**Prochaines étapes**
1. 1v1 en ligne avec Reverb (`TirEffectue`), salon (06)
2. Présence des amis en temps réel

### Multijoueur (2026-12-17) → [[Salon et multijoueur]]
- **Salon (maquette 06)** : créer en 1v1 ou NvN (2 à 16), code court, liste des salons ouverts, équipes, prêt, expulsion, transfert de l'hôte, compléter avec des IA, invitation par pseudo
- **1v1 en ligne** : `TirEffectue` sur le canal privé `partie.{id}`, écran d'attente débloqué par `PartieDemarree`, indicateur « À toi de jouer » / « Tour de l'adversaire », abandon, écrans de fin adaptés (revanche au salon)
- **Sécurité** : on ne diffuse que les événements publics (liste blanche) ; chacun recharge son état avec `GET /parties/{id}/etat`
- **Équipes** : grille commune par équipe (`ceil(10 × √n)`, 40×40 en 16v16), une flotte par joueur sans chevauchement entre coéquipiers, tours alternés, un joueur coulé continue de tirer
- **3D** : cases en `InstancedMesh` (2 objets au lieu de 3 200 en 16v16), colonnes AA, AB…, navires alliés en bleu
- Vérifié dans 2 navigateurs (Playwright) : salon, attente, tirs alternés mis à jour sans rechargement ; et un 16v16 avec 30 IA
- 74 tests OK (31 nouveaux)

**Prochaines étapes**
1. Fusionner avec la boutique / l'inventaire / les amis (inviter un ami depuis sa liste)
2. Chrono de tour et gestion d'un joueur déconnecté
3. `hors_ligne` à la déconnexion

### Chrono et déconnexion (2026-12-17) → [[Chrono et déconnexion]]
- **Chrono de tour** en ligne : 30 s (10 s pendant 3 tours sous « Pression »). Le serveur stocke l'échéance (`parties.fin_tour_at`) ; le navigateur affiche une barre (rouge sous 5 s) en corrigeant le décalage d'horloge
- **Temps écoulé** : `POST /parties/{id}/temps-ecoule`, vérifié par le serveur, idempotent grâce au verrou `lockForUpdate` ; événement `TourPasse` ; commande `parties:verifier-chronos` planifiée chaque minute (filet de sécurité)
- **Déconnexion** : heartbeat toutes les 15 s (site, salon, partie) ; déconnecté = 3 tours manqués ou 60 s sans signe de vie ; bandeau « Adversaire déconnecté » avec compte à rebours puis victoire par forfait (vérifiée côté serveur) ; en équipe, les tours d'un absent passent au chrono
- **Présence** : `hors_ligne` au logout, « en ligne » si activité de moins de 2 min (liste d'amis) ; membres inactifs retirés du salon avec transfert d'hôte
- **Brouillage radar** contre un humain : résultats masqués dans l'état envoyé par le serveur (« ? » en 3D), révélés au tour suivant
- E2E Playwright en 2 navigateurs : chrono, tour passé, onglet fermé → forfait ; brouillage
- 112 tests OK (19 nouveaux)

**Prochaines étapes**
1. Chrono pendant le placement
2. Remplacer un joueur déconnecté par une IA en équipe ?

## 2026-12-18
### Finitions (branche `feature/finitions`, PR #7)
Les PR #1 à #6 sont fusionnées dans `main`. Objectif du jour : terminer toutes les questions ouvertes importantes et préparer la soutenance.
- **Chrono de placement** : 90 s pour placer sa flotte en ligne (`parties.fin_placement_at`) ; à 0, le serveur place au hasard les flottes non validées et la bataille démarre → [[Chrono et déconnexion]]
- **Partie abandonnée par tous** : après 5 min sans aucun humain, la commande planifiée la termine **sans vainqueur** (écran dédié, compté à part dans le profil)
- **Mise en veille du navigateur** : heartbeat immédiat au retour sur l'onglet ; à la fermeture, `fetch keepalive` prévient le serveur (10 s de grâce pour un rechargement)
- **Équipes** : les révélations (sonar, détection) sont partagées entre coéquipiers
- **Brouillage complet** : tirs bonus, révélations et trésor masqués aussi ; au passage, correction d'un problème N+1 dans `EtatPartie`
- **Salon privé** (`salons.est_prive`) : absent de la liste publique, accessible par code ou invitation → [[Salon et multijoueur]]
- **Inviter un ami en ligne** depuis sa liste, directement dans le salon
- **Revue de robustesse** : quitter / expulser vérifiés, lancement et « dernière place » protégés par transaction + verrou, test « un intrus reçoit 403 partout » ; `composer audit` : Guzzle mis à jour (7.19.1). Laravel est à la dernière version 11.x ; les failles restantes ne sont corrigées qu'en 12.x/13.x, or Laravel 11 est imposé
- **CI** : GitHub Actions lance les tests à chaque push (`.github/workflows/tests.yml`)
- **Seeder de démo** : 5 comptes, 7 parties réellement jouées par le moteur, amitiés, demandes en attente, un salon public 2v2
- **README** final, **MCD** mis à jour (draw.io + Markdown), note [[Préparer l'oral]]
- E2E Playwright (2 navigateurs) : salon privé, invitation d'un ami, chrono de placement puis placement automatique, partie jusqu'à la victoire / défaite, partie contre l'IA, boutique, profil — aucune erreur JavaScript
- 146 tests OK (34 nouveaux)

**Reste possible (hors périmètre)**
1. Remplacer un joueur déconnecté par une IA en équipe
2. Équilibrage des armes et des séries

### Lancement en un clic sous Windows (2026-12-18)
- `LANCER.bat` à la racine, qui appelle `scripts/lancer-windows.ps1`. Il :
  - vérifie PHP 8.3, Composer, Node et les extensions ;
  - fait un `git pull` ;
  - génère le `.env` en SQLite avec des clés Reverb aléatoires ;
  - lance `composer install` et `npm install`, la base de démo et `npm run build` ;
  - ouvre 3 fenêtres (serve, reverb:start, schedule:work) puis le navigateur.
- Le fichier PowerShell est en UTF-8 **avec BOM**, sinon Windows PowerShell 5.1 lit mal les accents. Le `.env` est écrit **sans BOM**, sinon Laravel lit mal la première ligne.
- `$ErrorActionPreference = 'Continue'` : avec `Stop`, PowerShell 5.1 considère comme des erreurs les messages que git et composer écrivent sur la sortie d'erreur.
- Vérifié : syntaxe validée avec PowerShell 7, étapes 1 à 6 exécutées pour de vrai, puis connexion et Reverb testés dans Chromium. Non testé sur un vrai Windows.
