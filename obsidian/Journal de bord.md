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

### Refonte 3D, première partie (2026-12-19)
- 5 navires et une caisse modélisés dans Blender (`scripts/blender/`), mer, obus, explosions, naufrages → [[Three.js expliqué]]
- Nouvel écran de bataille plein écran : la caméra suit l'action, panneaux « Ta flotte » et « Flotte ennemie », aide intégrée, touche V pour changer de grille
- Correctif : en équipe, un tour manqué depuis plus de 2 s bloquait la partie quand une IA jouait ensuite → [[Chrono et déconnexion]]
- 148 tests OK. Partie contre l'IA jouée jusqu'à la victoire, 16v16 et mobile vérifiés. Partie en ligne à deux non rejouée avec la nouvelle scène.

### Refonte 3D, page de placement (2026-12-19)
- Plein écran : glisser-déposer ou clic, zone verte ou rouge, clic pour tourner, deux étapes (flotte, caisses), un bouton qui annonce la suite → [[Three.js expliqué]]
- Piège Alpine : une méthode `navire()` était cachée par la boucle `x-for="navire in navires"` (« this.navire is not a function »). Renommée `parId()`.
- Testé : contre l'IA jusqu'au lancement de la bataille, équipe 15×15 (navires alliés en bleu), mobile. 148 tests OK. Placement en ligne entre deux vrais joueurs non testé.
- Reste : accueil et autres pages

### Refonte 3D, accueil et autres pages (2026-12-19)
- Accueil plein écran : flotte en mer au couchant, un bouton « Jouer », puis le choix (IA, duel, équipe) ; la caméra change de navire. Lien « Reprendre ta partie » s'il en reste une → [[Three.js expliqué]]
- Victoire et défaite avec la scène 3D, chiffres qui défilent (GSAP) ; même style pour connexion, règles (sommaire), boutique, salons, profil, paramètres
- Textes de Breeze et erreurs de formulaire en français : `lang/fr.json`
- Test instable corrigé : en équipe, l'IA alliée se plaçait parfois sur la flotte fixe du test. Le joueur se place maintenant sur les cases libres (48 passages sans échec).
- 149 tests OK. Vérifié sur ordinateur, en 375 px de large et avec les animations réduites. Non testé : vrai téléphone, partie en ligne entre deux vrais joueurs.
- Reste : préparer l'oral avec les nouveautés

### Nouveau style : le titre en mer (2026-12-20)
- 3 couleurs (bleu pastel, blanc cassé, rose vif), plus de barre de navigation → [[Architecture du code]]
- Accueil : mot géant en 3D planté dans la mer, il change selon le mode choisi. Même décor pour la connexion, la victoire et la défaite.
- Placement et bataille : vraie mer avec des vagues, navires qui flottent, grille à la surface de l'eau. Les règles et les commandes n'ont pas changé → [[Three.js expliqué]]
- « Se déconnecter » est maintenant dans le profil.
- Test instable corrigé : l'IA pouvait ramasser une de ses propres caisses en tirant au hasard (`PartieIATest`).
- 149 tests OK. Vérifié : placement et tirs contre l'IA jusqu'à la victoire, 2v2 et 16v16 affichés, 375 px, clavier, animations réduites. Partie en ligne à deux (deux navigateurs séparés) : salon, prêt, placement et 4 tours joués. Non testé : vrai téléphone.
- Listes déroulantes au style du site, en CSS seul (`appearance: base-select`). Un navigateur qui ne connaît pas garde sa liste habituelle.
- Pour tester à deux sur un PC : deux navigateurs, ou une fenêtre privée. Deux onglets partagent la même session, donc le même joueur.

### Toutes les pages en mer, caméra plus fluide (2026-12-20)
- Boutique et règles : un menu de chapitres, le mot du chapitre surgit de l'eau et la caméra s'approche d'un navire → [[Three.js expliqué]]
- Profil, salons et compte : titre en 3D dans la mer, les panneaux glissent par-dessus.
- La boutique commence par « À quoi ça sert ? » : on gagne tout en jouant, jamais avec de l'argent réel.
- Saccade de la caméra en remontant : deux causes corrigées (inertie collée à la limite, navires envoyés trop tard à la carte graphique).
- 149 tests OK, achat réel vérifié dans le navigateur, 375 px, petit écran, animations réduites. Non testé : vrai téléphone.
- Reste : économie (bateaux plus puissants), règles et prix à valider avant de coder

### Économie : bateaux et pièces par niveau (2026-12-20)
- Cinq bateaux dans la boutique, pièces offertes à chaque niveau → [[Boutique, inventaire et amis]] et [[MCD]]
- Nouveau test `BateauTest` (8 tests). Deux anciens tests comptent maintenant la prime de niveau.
- 157 tests OK. Vérifié dans le navigateur : achats, inventaire, arme du porte-avions prête au premier tour, 375 px.
- Reste : ajouter BATEAU au diagramme `docs/MCD.drawio`, régler les prix en jouant

### Navires façon film d'animation et tirs en 3D (2026-12-23)
- Nouvelle flotte dans Blender : coques rondes, couleurs du site, équipage à pompon → [[Three.js expliqué]]
- Tirs en volume : la tourelle vise et tire (filmée dans une vignette), explosions, naufrages, une animation par arme spéciale. Bouton « Cinéma » : la caméra suit l'obus.
- Mouettes, dauphins et avion en patrouille. Rien de tout ça ne montre où sont les navires ennemis.
- 157 tests OK. Vérifié : partie contre l'IA jusqu'à la défaite, 16v16 affiché et fluide, 375 px. Non testé : vrai téléphone.

### Cinématiques, sons, météo et interface de bataille (2026-12-23)
- Mise à l'eau : un navire glisse de sa cale dans la vraie mer du jeu. « Au combat » ouvre la bataille. Un clic passe le film, jamais rejoué si on recharge → [[Three.js expliqué]]
- Bataille : trois derniers tirs affichés, journal complet à la demande (touche J). Sons (touche M). Ralenti sur le tir gagnant.
- Météo tirée au hasard pour chaque partie : jour, coucher de soleil ou tempête. Les cinq bateaux de la boutique ont leur propre modèle 3D.
- Bug corrigé : le journal ouvert avant le premier tir cachait la colonne J (la caméra ne se recadrait pas).
- 157 tests OK. Vérifié : partie contre l'IA du placement à la victoire, 390 px. Non testé : vrai téléphone.
