---
tags: [bataille-navale, moteur, ia, oral]
---
# Moteur de jeu et IA

Retour : [[00 - Accueil]]

## L'idée principale (à dire en premier à l'oral)
**Le serveur décide de tout, le navigateur ne fait qu'afficher.**
Le JS envoie juste « je tire en (x, y) ». Le PHP vérifie que c'est mon tour, que la case n'a pas déjà été visée, calcule le résultat, puis renvoie :
- les **événements** (mon tir, le tir de l'IA, une arme, une série…) → pour les animations et le journal
- le nouvel **état** complet → pour redessiner les grilles

Pourquoi ? Sinon un joueur pourrait tricher en modifiant le JS (ex. « j'ai touché ! »). Pour la même raison, l'état envoyé ne contient **jamais** la position des navires ennemis non coulés.

## Les fichiers (`app/Jeu/`)
| Fichier | Rôle |
|---|---|
| `MoteurDeJeu.php` | Toutes les règles : création, placement, tours, tirs, caisses, armes, séries, fin et récompenses |
| `Placement.php` | Vérification d'une flotte (dépassement, chevauchement, 1 navire de chaque type) + placement aléatoire |
| `ArmesSpeciales.php` | Traduit l'effet d'une arme en liste de cases (croix, carré 2×2…) |
| `IntelligenceArtificielle.php` | Choix de la case visée par l'IA |
| `EtatPartie.php` | Ce que le navigateur a le droit de voir |
| `Http/Controllers/PartieController.php` | Fin : reçoit la requête, appelle le moteur, renvoie vue ou JSON |

## Le déroulé d'un tour (`MoteurDeJeu::jouerTour`)
1. `DB::transaction` + `lockForUpdate` : deux clics très rapides ne peuvent pas jouer deux fois
2. Vérifications : partie en cours ? mon tour ? case valide et pas déjà visée ?
3. Une arme est chargée ? → elle part automatiquement (sinon tir normal, qui recharge les armes)
4. Pour chaque case visée : navire ? caisse ? → on enregistre un `Tir`
5. Navire coulé quand le nombre de tirs sur lui = sa taille
6. Série : +1 si réussi (touche **ou** caisse), sinon remise à 0 ; on vérifie les paliers (3, 5, 7, 9)
7. Flotte adverse entièrement coulée ? → fin + récompenses
8. Sinon tour suivant (sauf tir bonus), et **l'IA joue tout de suite dans la même requête**

## Qui joue ? (`participantActif`)
`participants[(numero_tour - 1) % nombre de participants]`, triés par `ordre_tour`.
Tour 1 → joueur, tour 2 → IA, tour 3 → joueur… Le même calcul marche en ligne et en équipe : seul l'`ordre_tour` fixé au lancement change (équipes alternées) → [[Salon et multijoueur]].
Après chaque tir humain, `faireJouerLesIA()` fait jouer les IA tant que c'est leur tour (contre l'IA, ou en équipe complétée par des IA).

## L'IA : stratégie « chasse / cible »
- **Cible** : elle a touché un navire pas encore coulé → elle tire sur les cases voisines. Si 2 touches sont alignées, elle continue dans cet axe.
- **Chasse** : sinon, elle tire au hasard sur **une case sur deux (damier)**. Le plus petit navire fait 2 cases, il touche forcément une case noire du damier : ça divise les recherches par 2.
- **Aveuglée** (Brouillage / Pression du joueur) : tir au hasard pendant quelques tours. Contre un humain, ces séries ont un autre effet (résultats masqués, chrono réduit) → [[Chrono et déconnexion]]

## Armes spéciales
- Chaque tir **normal** recharge de +1 les armes des navires **à flot**
- Arme chargée → elle se déclenche au tir suivant, le compteur repart à 0
- **Navire coulé = arme perdue**
- Effets : croix (5 cases), double (+1 tir), sonar (révèle 3×3), bordée (2×2), raid aérien (3 en ligne), torpille (1er navire de la ligne), fusée (révèle une colonne)

## Récompenses
| | XP | Monnaie |
|---|---|---|
| Caisse (immédiat) | +30 | +50 |
| Victoire | 200 + 10 par touche | 150 |
| Défaite (consolation) | 50 + 5 par touche | 40 |

## Tests (`tests/Feature/PartieIATest.php`)
13 tests : placement refusé si chevauchement/dépassement, pas de tir avant le placement, pas 2 fois la même case, caisse = gain immédiat et série conservée, victoire complète, éclaireurs à 3 touches, arme qui se déclenche après 5 tirs, IA qui vise autour d'une touche, un autre joueur ne peut pas voir la partie.

**Anecdote utile à l'oral** : un test échouait 1 fois sur 20. L'IA coulait parfois le porte-avions en 5 tirs parfaits, ce qui lui faisait perdre son arme. Le jeu avait raison, c'est le test qui dépendait du hasard → on fixe la graine (`mt_srand(2026)`) pour que l'IA tire toujours pareil dans les tests.
