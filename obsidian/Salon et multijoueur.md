---
tags: [bataille-navale, multijoueur, reverb, oral]
---
# Salon et multijoueur

Retour : [[00 - Accueil]] · [[Temps réel avec Reverb]] · [[Moteur de jeu et IA]]

## L'idée principale (à dire en premier à l'oral)
**Le serveur décide toujours de tout. Reverb sert juste à PRÉVENIR les autres navigateurs qu'il s'est passé quelque chose.**
1. Un joueur agit → requête HTTP normale (POST) → Laravel vérifie et enregistre en base.
2. Laravel **diffuse** un événement à Reverb (serveur WebSocket).
3. Reverb le pousse aux navigateurs abonnés (Laravel Echo) → la page se met à jour **sans recharger**.

## Le salon (maquette 06), « à la Black Ops 2 »
- `/salons` : créer un salon (mode **1v1** ou **NvN** de 2v2 à 16v16), rejoindre avec un **code** (6 caractères, sans 0/O/1/I), ou depuis la **liste des salons ouverts**.
- **Salon public ou privé** (case à cocher à la création, colonne `salons.est_prive` → [[MCD]]) : seuls les salons **publics** sont listés. Un salon privé se rejoint **par son code** ou **par invitation** ; la route « rejoindre depuis la liste » refuse un salon privé (403) à qui n'en est pas membre. Badge « 🔒 privé » dans le salon.
- Page du salon : 2 colonnes **Équipe 1 / Équipe 2**, places libres en pointillés, bouton **Changer d'équipe**, bouton **Prêt**.
- L'**hôte** (badge doré) peut **expulser** et **lancer** quand les 2 équipes sont complètes (donc équilibrées) et que tout le monde est prêt.
- En équipe, l'hôte peut **« Compléter avec des IA et lancer »** : les places vides sont prises par des IA qui placent leur flotte tout de suite.
- **Quitter** : si l'hôte part, le membre arrivé le plus tôt devient hôte ; s'il n'y a plus personne, le salon passe `ferme`.
- Un joueur n'est que dans **un salon à la fois** (rejoindre un salon fait quitter l'ancien).
- **Inviter un joueur** : section « Inviter un joueur » dans le salon.
  - **Mes amis en ligne** : la liste vient du serveur (`SalonController::amisEnLigne`, amitiés acceptées + présence) et se met à jour à chaque heartbeat du salon ; bouton **Inviter** (puis « Invité ✓ »).
  - **Par pseudo** : pour un joueur qui n'est pas un ami.
  - L'invité reçoit un encart « X t'invite » sur **n'importe quelle page** (canal privé `App.Models.User.{id}`, événement `InvitationSalon`), avec un bouton Rejoindre.
- Après la partie, le salon se **rouvre** (tout le monde « pas prêt ») → bouton « Retour au salon (revanche) » sur les écrans de fin.

**Robustesse** : `Salon::ajouterMembre()` et le lancement se font dans une **transaction avec verrou** (`lockForUpdate`) : deux joueurs qui prennent la dernière place en même temps ne peuvent pas dépasser la taille du salon, et un double clic sur « Lancer » ne crée qu'une partie.

Code : `app/Models/Salon.php` (règles du salon), `app/Http/Controllers/SalonController.php` (fin), `resources/js/multijoueur/salon.js`, `resources/views/salons/`.

### `statut_presence` (table `users`)
`en_salon` quand on crée/rejoint un salon · `en_partie` au lancement · `en_ligne` quand on quitte le salon ou à la fin de la partie · `hors_ligne` à la déconnexion (logout). Affiché « hors ligne » aussi après 2 min sans activité → [[Chrono et déconnexion]].

## Les canaux : présence vs privé
| Canal | Type | Qui a le droit (`routes/channels.php`) | Pourquoi ce type |
|---|---|---|---|
| `salon.{id}` | **présence** | les membres du salon | on veut savoir **qui est connecté** à la page (point vert) : Echo donne `here`, `joining`, `leaving` |
| `partie.{id}` | **privé** + **présence** | les participants de la partie | privé : recevoir les tirs ; présence : voir qui a la page ouverte (« déconnecté ») → [[Chrono et déconnexion]] |
| `App.Models.User.{id}` | **privé** | le joueur lui-même | ses invitations |

Un canal **public** n'est pas utilisé : n'importe qui pourrait écouter.
Avant de s'abonner, Echo demande l'autorisation à Laravel (`POST /broadcasting/auth`) qui exécute la fonction de `routes/channels.php`.

## Les événements (`app/Events/`)
Tous implémentent `ShouldBroadcastNow` : envoyés **pendant** la requête, donc **pas besoin de worker** de file d'attente. Si Reverb est éteint, l'erreur est notée dans les logs sans faire planter le jeu (trait `DiffusionSansErreur`).

| Événement | Canal | Contenu | Qui l'écoute, pour quoi faire |
|---|---|---|---|
| `SalonMisAJour` | `salon.{id}` | l'état **complet** du salon (pseudo, niveau, équipe, prêt, hôte) | la page du salon remplace son état ; si je n'y suis plus → j'ai été expulsé |
| `PartieLancee` | `salon.{id}` | l'URL du placement | tous les membres partent au placement |
| `InvitationSalon` | `App.Models.User.{id}` | pseudo de l'hôte, code, mode | l'encart d'invitation |
| `PlacementValide` | `partie.{id}` | qui a validé, son équipe, combien restent | écran d'attente ; en équipe, la page de placement recharge les navires des coéquipiers |
| `PartieDemarree` | `partie.{id}` | l'URL de la bataille | l'écran d'attente se débloque tout seul |
| `TirEffectue` | `partie.{id}` | les **événements publics** du tour (case, résultat, navire **coulé**, série…) + URL de fin | la bataille anime les tirs reçus |
| `PartieTerminee` | `partie.{id}` | « X a abandonné » ou victoire par forfait, équipe gagnante, URL de fin | redirection vers victoire / défaite |
| `TourPasse` | `partie.{id}` | « X n'a pas joué à temps », tirs des IA, nouvelle échéance | chrono et journal → [[Chrono et déconnexion]] |

## SÉCURITÉ : ne jamais diffuser un navire non coulé
- `PlacementValide` ne contient **aucune** position (les adversaires écoutent aussi ce canal).
- `TirEffectue` passe par une **liste blanche** (`TirEffectue::evenementsPublics`) : pour chaque type d'événement, seules les clés connues sont gardées, et le navire n'est décrit que si le résultat est `coule` (il est alors visible de tous).
- Ensuite chaque navigateur recharge **son** état avec `GET /parties/{id}/etat` → `EtatPartie::pour($moi)` : je reçois ma flotte, celle de mes coéquipiers, et seulement les navires ennemis coulés.
- Testé : `test_tir_effectue_est_diffuse_sans_la_position_des_navires_non_coules`.

## Déroulé d'un tir en ligne
```
Navigateur A (son tour)            Laravel                          Reverb          Navigateur B
   clic case (x, y)
   POST /parties/1/tirs  ───────▶  MoteurDeJeu::jouerTour()
   (en-tête X-Socket-ID)           - c'est bien son tour ?
                                   - case libre ? → enregistre le Tir
                                   - (+ tirs des IA éventuelles)
                                   TirEffectue::diffuserAuxAutres() ──▶ canal privé ──▶ listen('TirEffectue')
   ◀── JSON { evenements, etat }                                        partie.1        anime les événements
   anime + redessine                                                                    GET /parties/1/etat
                                                                                        redessine, « À toi de jouer »
```
**Pas de double animation** : A a déjà le résultat dans sa réponse HTTP. Le serveur diffuse « aux autres » (`dontBroadcastToCurrentUser`) : Laravel lit l'en-tête `X-Socket-ID` envoyé par `partie.js` (`Echo.socketId()`) et Reverb n'envoie pas l'événement à cette connexion-là.

Les tirs reçus passent dans une **file d'attente** (`file = file.then(...)`) : en équipe, plusieurs tirs peuvent arriver de suite, on les anime un par un.

## Mode équipes (2v2 → 16v16)
### Taille de grille : `Partie::tailleGrillePour(joueurs PAR ÉQUIPE)` = `ceil(10 × √n)`
| Mode | Calcul | Grille | Cases par joueur |
|---|---|---|---|
| 1v1 | 10 × √1 | **10×10** | 100 |
| 2v2 | 10 × √2 = 14,1 | **15×15** | 112 |
| 4v4 | 10 × √4 | **20×20** | 100 |
| 16v16 | 10 × √16 | **40×40** | 100 |

Choix : `n` = joueurs **par équipe** (pas le total). Raison : chaque équipe a SA grille, qui doit contenir les flottes de SES joueurs, environ 100 cases par flotte, comme en 1v1. Avec le total, le 1v1 donnerait `ceil(10 × √2) = 15` au lieu du 10×10 classique, et le 16v16 donnerait 57×57 (3 249 cases, beaucoup trop de vide).

### Une grille commune par équipe
- Chaque joueur a **sa flotte** (5 navires), posée sur la grande grille **commune** de son équipe.
- Le serveur refuse un navire qui **chevauche** celui d'un coéquipier, et une caisse sur la case d'une caisse d'un coéquipier (`Placement::verifier` reçoit les cases déjà prises ; verrou `lockForUpdate` pour deux validations simultanées).
- En 3D, pendant le placement, les navires déjà validés des coéquipiers sont **bleus** ; ils sont rechargés quand un coéquipier valide (`PlacementValide`).
- On tire sur la grille commune de l'équipe adverse ; les cases déjà visées par **mon équipe** sont interdites.

### Ordre des tours : on alterne les équipes
`ordre_tour` est fixé au lancement : **E1 joueur 1, E2 joueur 1, E1 joueur 2, E2 joueur 2…** (dans chaque équipe, ordre d'arrivée dans le salon, les IA après les humains).
Le moteur n'a pas changé : `participants[(numero_tour − 1) % nombre]`. Si c'est une IA, elle joue tout de suite dans la même requête (`faireJouerLesIA`).

### Règles choisies (et testées)
- **Flotte coulée → le joueur continue de tirer** à son tour. Pourquoi : plus simple (pas de « saut » de tour à calculer), et le joueur reste utile à son équipe au lieu d'attendre. Il perd ses armes spéciales (elles sont sur ses navires). Test : `test_victoire_quand_toute_l_equipe_adverse_est_coulee`.
- **Victoire** quand **toutes** les flottes de l'équipe adverse sont coulées.
- **Caisses** : n'importe quel coéquipier qui tire sur une caisse de l'équipe la ramasse (→ [[Règle des caisses]]).
- **Abandon** : défaite pour **toute** l'équipe du joueur, victoire pour l'autre (on ne peut pas jouer à sa place).

## Tests (`tests/Feature/`)
- `SalonTest` : créer, rejoindre (code, liste), complet, quitter + transfert d'hôte, équipe, prêt, expulser, lancer refusé si pas prêts / incomplet / pas hôte, lancement → participants, IA, invitation, **salon privé** (non listé, refusé depuis la liste, accessible par code), **amis en ligne**.
- `RobustesseTest` : un intrus reçoit 403 sur toutes les routes d'une partie, quitter / expulser vérifiés, double lancement, dernière place prise une seule fois.
- `PartieEnLigneTest` (8) : tirs bloqués avant le placement de tous, hors de son tour, `TirEffectue` sans navires non coulés, navire coulé révélé, état personnel, **canaux refusés aux non-participants**, abandon.
- `PartieEquipeTest` (8) : taille de grille, ordre des tours, chevauchement entre coéquipiers, caisses, victoire, IA entre les humains, abandon.
- Les diffusions sont vérifiées avec `Event::fake([...])` ; `phpunit.xml` utilise `BROADCAST_CONNECTION=null`.

## Vérifié dans 2 navigateurs (Playwright)
Amiral crée, Moussaillon rejoint par le code → apparaît chez l'Amiral sans rechargement ; prêts ; lancement → les deux au placement ; écran d'attente qui se débloque seul ; 3 tirs chacun, mis à jour chez l'autre ; abandon → victoire / défaite. Aussi un 16v16 (2 humains + 30 IA) : grille 40×40 affichée et jouable.
