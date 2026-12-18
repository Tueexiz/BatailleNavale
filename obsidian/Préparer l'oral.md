---
tags: [bataille-navale, oral]
---
# Préparer l'oral

Retour : [[00 - Accueil]]

Objectif : **10 minutes** de présentation, puis les questions du jury. Une phrase à retenir pour tout le projet :

> **Le serveur décide de tout. Le navigateur affiche, et Reverb prévient les autres navigateurs.**

## Avant de passer (check-list)
- [ ] `php artisan migrate:fresh --seed` (base propre avec les comptes de démo)
- [ ] 4 terminaux lancés : `php artisan serve`, `npm run dev`, `php artisan reverb:start`, `php artisan schedule:work`
- [ ] Navigateur 1 connecté en **Amiral**, navigateur 2 (ou fenêtre privée) en **Moussaillon** — mot de passe `password`
- [ ] Pour une démo rapide du chrono de placement : `JEU_DUREE_PLACEMENT=30` dans `.env` (puis relancer `php artisan serve`)
- [ ] VS Code ouvert sur les fichiers à montrer (liste en bas), MCD (`docs/MCD.drawio`) ouvert dans draw.io
- [ ] `php artisan test` lancé une fois (146 tests verts) : garder le terminal sous la main

## Plan de la soutenance (10 min)
| Temps | Partie | Ce que je dis / montre |
|---|---|---|
| 0:00 – 1:00 | **Le projet** | Bataille navale en ligne, du 1v1 au 16v16, contre l'IA ou des joueurs. Progression, boutique d'armes, séries de tirs, amis. Stack : Laravel 11, Blade + Alpine + Tailwind, Three.js, Reverb |
| 1:00 – 2:30 | **Base de données** | MCD (11 entités) → MLD. Les 3 idées clés : PARTICIPANT ≠ JOUEUR (0,1 = l'IA), EXEMPLAIRE_ARME, ETRE_AMI réflexive → [[MCD]] |
| 2:30 – 6:30 | **Démo** | voir « Démo pas à pas » ci-dessous |
| 6:30 – 8:30 | **Le code** | Un tir de A à Z : `PartieController::tirer` → `MoteurDeJeu` (transaction + verrou) → `EtatPartie` (ce que chacun a le droit de voir) → événement `TirEffectue` → Reverb → `partie.js` chez l'adversaire |
| 8:30 – 9:30 | **Qualité** | 146 tests automatiques, CI GitHub Actions à chaque push, revue de robustesse, `composer audit` |
| 9:30 – 10:00 | **Bilan** | Ce que j'ai appris (temps réel, concurrence, 3D), limites connues, améliorations possibles (IA qui remplace un joueur parti en équipe) |

## Démo pas à pas
1. **Accueil (Amiral)** : niveau, pièces, amis en ligne. Montrer le **profil** : statistiques et historique (les parties du seed ont été vraiment jouées par le moteur).
2. **Boutique** : acheter une arme, puis l'**équiper** sur un navire dans l'inventaire (une arme = un seul bateau à la fois).
3. **Multijoueur (Amiral)** : créer un salon **1v1 privé** → badge « 🔒 privé ». Dans le navigateur 2, montrer que le salon n'est **pas** dans la liste publique (seul le salon 2v2 de Corsaire y est).
4. **Inviter** Moussaillon depuis « Mes amis en ligne » → l'encart d'invitation apparaît chez lui **sans recharger** (Reverb). Il rejoint ; les deux sont « Prêt » ; l'Amiral lance.
5. **Placement** : l'Amiral place sa flotte (bouton Aléatoire, puis Au combat). Montrer le **chrono de placement**. Moussaillon ne fait rien → à 0, sa flotte est **placée automatiquement** par le serveur et la bataille démarre.
6. **Bataille 3D** : quelques tirs de chaque côté. Montrer que le tir apparaît chez l'autre en direct, le **chrono de tour**, la **série** qui monte, le journal.
7. **Déconnexion** (si le temps le permet) : fermer l'onglet de Moussaillon → chez l'Amiral, bandeau « Adversaire déconnecté » + compte à rebours → **réclamer la victoire**.
8. **Écran de victoire** : XP et pièces gagnées ; retour au salon (revanche).
9. **Contre l'IA** (rapide) : l'IA vise autour d'une touche (stratégie chasse / cible).
10. **Tests** : `php artisan test` → tout est vert.

> Plan B si Reverb plante pendant la démo : le jeu reste correct (le serveur a tout enregistré), il suffit de recharger la page. Le dire calmement : c'est justement l'intérêt de « le serveur décide ».

## Les 15 questions probables du jury (réponses courtes)

**1. Pourquoi c'est le serveur qui décide, et pas le navigateur ?**
Parce que le navigateur est chez le joueur : il peut modifier le JavaScript ou les requêtes. Le navigateur envoie seulement une intention (« je tire en B4 ») ; le serveur vérifie (mon tour ? case valide ? pas déjà visée ?), calcule le résultat et l'enregistre. Même la fin d'un chrono est revérifiée avec l'heure du serveur.

**2. Comment empêchez-vous un joueur de voir les bateaux adverses ?**
`EtatPartie::pour($joueur)` construit l'état **pour un joueur précis** : on n'y met jamais la position des navires ennemis non coulés. Même en lisant le JSON dans les outils du navigateur, on ne trouve rien. Pareil pour le brouillage : les résultats sont masqués par le serveur, pas par le JavaScript.

**3. Pourquoi Reverb ? Pourquoi pas recharger la page toutes les 2 secondes ?**
Le « polling » enverrait des milliers de requêtes inutiles. Avec un WebSocket, la connexion reste ouverte et le serveur **pousse** l'information seulement quand il se passe quelque chose. Reverb est le serveur WebSocket officiel de Laravel (imposé), et Echo le client côté navigateur. Important : Reverb ne fait que **prévenir** ; toutes les actions passent par des requêtes HTTP classiques, vérifiées par Laravel.

**4. Quelle différence entre canal public, privé et de présence ?**
Public : tout le monde peut écouter. **Privé** (`partie.{id}`) : Laravel vérifie dans `routes/channels.php` que l'utilisateur est bien participant. **Présence** (`salon.{id}`, aussi `partie.{id}`) : canal privé qui, en plus, donne la liste des personnes connectées (qui est là, qui arrive, qui part).

**5. Comment passe-t-on du MCD au MLD ?**
Trois règles : une association **1,1 – 0,n** devient une **clé étrangère** du côté 1,1 ; une association **0,1** devient une clé étrangère **nullable** ; une association **n,n** devient une **table de liaison** (`amities`, `membres_salon`, `series_declenchees`). L'entité JOUEUR devient la table `users`, celle qu'attend l'authentification de Laravel.

**6. Expliquez une cardinalité de votre MCD.**
JOUER entre PARTICIPANT et JOUEUR : un participant est joué par **0 ou 1** joueur. **0 = c'est l'IA**. D'où `participants.user_id` nullable. Autre exemple : EQUIPER en 0,1 → un exemplaire d'arme est sur au plus un bateau ; pour équiper deux bateaux, il faut acheter deux exemplaires.

**7. Pourquoi une entité PARTICIPANT en plus de JOUEUR ?**
Un joueur fait beaucoup de parties. PARTICIPANT, c'est « ce joueur dans cette partie » : son équipe, son ordre de jeu, sa série en cours, ses statistiques du match, ses effets. Et ça permet d'avoir des participants **sans joueur** : les IA.

**8. Que se passe-t-il si deux requêtes arrivent en même temps ?**
Les actions importantes sont dans une **transaction** avec un **verrou de ligne** (`lockForUpdate`) sur la partie ou le salon. La 2e requête attend la fin de la 1re, puis relit les données à jour. Un double clic sur une case ne peut donc pas jouer deux fois. Exemples testés : deux navigateurs qui signalent « temps écoulé » ne passent qu'un tour, deux joueurs qui prennent la dernière place d'un salon : un seul y arrive, un double « Lancer » ne crée qu'une partie.

**9. Et la transaction, à quoi elle sert ?**
Un tir modifie plusieurs tables (tir, navire coulé, série, monnaie, tour suivant…). La transaction garantit que **tout** est enregistré ou **rien** : jamais une partie à moitié à jour si une erreur arrive au milieu.

**10. Comment marche le chrono ? On peut tricher en changeant l'heure du PC ?**
Non. Le serveur enregistre **l'heure limite** (`fin_tour_at`, `fin_placement_at`). Le navigateur affiche le compte à rebours en corrigeant le décalage entre son horloge et celle du serveur. À 0, il prévient le serveur, qui **revérifie avec sa propre heure** (sinon : erreur 422). Si plus personne n'a la page ouverte, la commande planifiée `parties:verifier-chronos` prend le relais chaque minute.

**11. Comment détectez-vous un joueur déconnecté ?**
Un « signe de vie » (heartbeat) toutes les 15 s ; sans signe de vie depuis 60 s, ou après 3 tours manqués d'affilée, le joueur est considéré parti et l'adversaire peut réclamer la victoire (vérifiée par le serveur). Quand l'onglet se ferme, le navigateur prévient le serveur (`fetch` avec `keepalive`) : 10 s de grâce pour un simple rechargement. Si tout le monde part, la partie se termine sans vainqueur après 5 min.

**12. Comment fonctionne l'IA ?**
Stratégie **chasse / cible**. En chasse, elle tire au hasard sur une case sur deux (en damier) : le plus petit navire fait 2 cases, il touche forcément une case du damier, ce qui divise les recherches par deux. Dès qu'elle touche, elle passe en cible : elle tire sur les cases voisines, puis continue dans l'axe quand deux touches sont alignées. Elle joue côté serveur, dans la même requête que le tir du joueur.

**13. Comment marche la 3D ? Comment savez-vous sur quelle case on clique ?**
Three.js : une **scène**, une **caméra**, un **renderer** qui dessine dans un `<canvas>`, et des **meshes** (forme + matériau). Pour le clic, un **Raycaster** lance un rayon depuis la caméra à travers la souris et renvoie la case touchée. Pour les grandes grilles (40×40), les cases sont un seul `InstancedMesh` : 1 600 cases dessinées en un seul appel à la carte graphique. La 3D ne fait qu'afficher : les règles sont ailleurs.

**14. Quelle sécurité avez-vous mise en place ?**
Authentification Breeze (mots de passe hachés avec bcrypt), protection **CSRF** sur tous les formulaires et requêtes, **validation** de toutes les entrées côté serveur, vérification que l'utilisateur est **membre** de la partie ou du salon (sinon 403 ; un test essaie toutes les routes avec un intrus), canaux privés autorisés dans `channels.php`, Eloquent contre les **injections SQL**, Blade `{{ }}` contre le **XSS**, données cachées filtrées par le serveur. `composer audit` : dépendances mises à jour ; les alertes restantes concernent Laravel 11, corrigées seulement en 12/13, or Laravel 11 est imposé.

**15. Comment avez-vous testé ?**
146 tests automatiques (PHPUnit, `php artisan test`), sur une base SQLite en mémoire. Le temps est **figé** puis avancé dans les tests (`travel(31)->seconds()`) : on teste un chrono de 30 s sans attendre. Les diffusions Reverb sont vérifiées avec `Event::fake`. GitHub Actions relance tous les tests à chaque push. En plus, des tests de bout en bout avec Playwright dans deux navigateurs (salon, invitation, placement automatique, partie complète).

### Questions bonus possibles
- *Pourquoi Blade + Alpine et pas React/Vue ?* Pages rendues par le serveur, pas de SPA à expliquer ; Alpine ajoute juste l'interactivité nécessaire dans le HTML.
- *Pourquoi une colonne JSON `effets` ?* Effets temporaires qui changent souvent de forme et ne sont jamais recherchés en SQL : une table par effet serait inutilement lourde.
- *Pourquoi pas de table NIVEAU ?* La courbe d'XP est une formule (`100 × n^1,5`).
- *Pourquoi `ShouldBroadcastNow` ?* L'événement part tout de suite, sans file d'attente ni worker à lancer.
- *Limite connue ?* En équipe, un joueur parti n'est pas remplacé par une IA : ses tours passent au chrono.

## Les fichiers clés à montrer
| Fichier | Pour expliquer |
|---|---|
| `docs/MCD.drawio`, `docs/MCD.md` | MCD, cardinalités, MLD |
| `database/migrations/` | le MLD en code (clés étrangères, nullable) |
| `app/Jeu/MoteurDeJeu.php` | `tirer()` / `jouerTour()` : transaction + `lockForUpdate`, règles du jeu ; `tempsEcoule()`, `placementExpire()` |
| `app/Jeu/EtatPartie.php` | ce que chaque joueur a le droit de voir (anti-triche, brouillage) |
| `app/Jeu/IntelligenceArtificielle.php` | chasse / cible, damier |
| `app/Http/Controllers/PartieController.php` | contrôleur fin : vérifie le membre, appelle le moteur, diffuse l'événement |
| `app/Events/TirEffectue.php` | un événement Reverb (`ShouldBroadcastNow`, canal privé) |
| `routes/channels.php` | qui a le droit d'écouter quel canal |
| `routes/console.php` | la commande planifiée `parties:verifier-chronos` |
| `resources/js/jeu/partie.js` | `Echo.private(...).listen('TirEffectue')`, chrono avec décalage d'horloge |
| `resources/js/jeu/Scene3D.js` | Three.js : scène, caméra, Raycaster, `InstancedMesh` |
| `tests/Feature/ChronoPlacementTest.php` ou `RobustesseTest.php` | un test lisible (temps figé, double appel, intrus → 403) |
| `.github/workflows/tests.yml` | l'intégration continue |

Voir aussi : [[Moteur de jeu et IA]] · [[Temps réel avec Reverb]] · [[Salon et multijoueur]] · [[Chrono et déconnexion]] · [[Three.js expliqué]] · [[Choix techniques]]
