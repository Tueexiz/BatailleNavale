---
tags: [bataille-navale, multijoueur, chrono, oral]
---
# Chrono et déconnexion

Retour : [[00 - Accueil]] · [[Salon et multijoueur]] · [[Moteur de jeu et IA]] · [[Temps réel avec Reverb]]

## L'idée principale (à dire en premier à l'oral)
**L'horloge du navigateur ne compte pas : c'est le SERVEUR qui décide si le temps est écoulé.**
Un joueur peut changer l'heure de son PC, mettre l'onglet en pause, ou trafiquer le JavaScript. Le navigateur ne fait qu'**afficher** un compte à rebours et **prévenir** le serveur quand il arrive à 0. Le serveur revérifie avec SA propre heure.

## Règles choisies
| Règle | Valeur | Où la changer |
|---|---|---|
| Durée d'un tour en ligne | **30 s** | `config/jeu.php` → `chrono.duree_tour` (`JEU_DUREE_TOUR`) |
| Tour sous « Pression » (série de 9) | **10 s** pendant **3 tours** de l'adversaire | `chrono.duree_tour_reduite` |
| Marge pour un tir en retard (trajet réseau) | 2 s | `MoteurDeJeu::MARGE_CHRONO` |
| Heartbeat (signe de vie) | toutes les **15 s** | `deconnexion.intervalle_presence` |
| Joueur déconnecté | **3 tours manqués d'affilée** OU **plus de 60 s** sans signe de vie | `deconnexion.tours_manques_max`, `deconnexion.delai_inactivite` |
| Ami « en ligne » | activité il y a moins de **2 min** | `deconnexion.delai_en_ligne` |
| Contre l'IA | **pas de chrono** | — |

**Pourquoi pas de chrono contre l'IA ?** Personne n'attend après le joueur : l'IA répond dans la même requête. Un chrono n'apporterait que du stress. La série « Pression » garde donc son effet actuel contre l'IA : elle « aveugle » l'IA (tirs au hasard pendant 3 tours). Testé : `test_pas_de_chrono_contre_l_ia`.

## Le schéma de l'échéance
Le serveur enregistre **l'heure limite** du tour, pas un compte à rebours : `parties.fin_tour_at`.
```
  tir de l'Amiral (10:00:00)         MoteurDeJeu::debutDeTour()
        │                             fin_tour_at = maintenant + 30 s = 10:00:30
        ▼
  ┌─────────── tour du Moussaillon ───────────┐
  10:00:00                                 10:00:30
        navigateurs : barre qui se vide      │  chrono à 0 → POST /parties/1/temps-ecoule
        (rouge sous 5 s)                     │  serveur : maintenant >= fin_tour_at ? oui → tour passé
```
`debutDeTour()` est appelé à **chaque** changement de joueur actif : premier tour, tir normal, **tir bonus**, tour passé. À ce moment, les IA ont déjà joué : le joueur actif est un humain.

### Décalage d'horloge
Le serveur envoie l'échéance **et son heure** (`finTourAt`, `maintenant`, en millisecondes) dans `EtatPartie` et dans les événements `TirEffectue`, `TourPasse`, `PartieDemarree`.
```js
decalage = maintenant_serveur − Date.now()          // calculé à chaque réception
secondesRestantes = (finTourAt − (Date.now() + decalage)) / 1000
```
Si l'horloge du PC avance de 5 min, le décalage vaut −5 min et le chrono reste juste.

## Temps écoulé : idempotence avec le verrou
`POST /parties/{id}/temps-ecoule` (n'importe quel participant) → `MoteurDeJeu::tempsEcoule()` :
1. `DB::transaction` + `Partie::lockForUpdate()` : une seule requête à la fois sur cette partie ;
2. `now() < fin_tour_at` ? → **422**, rien ne change ;
3. sinon : `tours_manques + 1`, série remise à 0, tirs bonus perdus, `numero_tour + 1`, les IA jouent si c'est leur tour, nouveau chrono ;
4. le contrôleur diffuse **`TourPasse`** (« X n'a pas joué à temps » + tirs des IA + nouvelle échéance).

**Deux navigateurs appellent en même temps** : le 2e attend la fin de la transaction du 1er, puis relit la partie : l'échéance a changé (+30 s) → 422. Un seul tour passé. Testé : `test_un_double_appel_ne_passe_qu_un_seul_tour`.

Le serveur refuse aussi un **tir arrivé après l'échéance** (+ 2 s de marge) : « Temps écoulé : ton tour est passé. »

### Filet de sécurité : `php artisan parties:verifier-chronos`
Si plus personne n'a la page ouverte, aucun navigateur n'appelle `temps-ecoule`. La commande (dans `routes/console.php`) fait passer les tours expirés ; elle est **planifiée chaque minute**. En dev on n'en a pas besoin ; en prod : `php artisan schedule:work` ou un cron.

## Heartbeat (signe de vie)
| Page | Requête (toutes les 15 s) | Ce qu'elle met à jour |
|---|---|---|
| toutes les pages (`invitations.js`) | `POST /presence` | `users.derniere_activite_at` |
| salon (`salon.js`) | `POST /salons/{id}/presence` | idem + retire les membres muets depuis plus de 60 s |
| bataille (`partie.js`) | `POST /parties/{id}/presence` `{actif}` | `participants.derniere_activite_at` (+ users) |

**`actif`** = le joueur a bougé la souris ou tapé au clavier depuis le dernier battement. Seulement dans ce cas, `tours_manques` repart à 0. Pourquoi : un onglet ouvert mais abandonné envoie quand même des heartbeats ; sans ce drapeau, son compteur serait remis à 0 toutes les 15 s et la règle des « 3 tours manqués » ne servirait jamais. Un **tir** remet aussi le compteur à 0.

La réponse du heartbeat donne la présence de chacun et le forfait possible (pas tout l'état : léger).

### Canal de présence (affichage instantané)
`partie.{id}` sert aussi en **présence** (`Echo.join`) : `here / joining / leaving` → la liste « Ordre des tours » marque tout de suite « déconnecté ». Mais la **décision** (forfait) ne dépend que de `derniere_activite_at` et `tours_manques`, vérifiés par le serveur.

### Le site : `users.statut_presence`
- `hors_ligne` à la **déconnexion** (logout) ;
- un middleware léger (`NoterActivite`) note `users.derniere_activite_at` à chaque page, **au plus une fois par minute** ; s'il était `hors_ligne`, il repasse `en_ligne` ;
- affichage : `$joueur->presence` (accesseur) = `statut_presence`, sauf si aucune activité depuis 2 min → `hors_ligne` (onglet fermé sans se déconnecter). Utilisé dans la liste d'amis (profil et accueil).

## Règles de forfait
`Participant::estDeconnecte()` : humain ET (`tours_manques >= 3` OU dernier signe de vie il y a plus de 60 s). Une IA n'est jamais déconnectée.

- **1v1** : quand l'adversaire semble parti (canal de présence, ou plus de heartbeat), un bandeau « **Adversaire déconnecté** » affiche un **compte à rebours** jusqu'au moment où le serveur le considérera déconnecté (`forfait.possibleA`). À 0 : bouton **« Réclamer la victoire »** → `POST /parties/{id}/forfait`.
- **Équipe** : le joueur déconnecté voit ses tours **passés au chrono** (aucun cas particulier : c'est le chrono normal). Si **toute** l'équipe adverse est déconnectée (et sans IA), l'autre équipe peut réclamer la victoire.
- **Le serveur vérifie tout** (`MoteurDeJeu::reclamerForfait`, avec verrou) : sinon 422 « Ton adversaire est encore là ». Puis fin normale (`terminer`) : récompenses de victoire / défaite, salon rouvert. Écrans : « Victoire par forfait » / « Défaite par forfait ».
- **Retour du joueur** : un heartbeat actif remet `tours_manques` à 0 et met à jour sa dernière activité → il n'est plus déconnecté et reprend normalement.

## Salon
À chaque chargement de l'état du salon (page, `GET etat`, heartbeat), `Salon::retirerLesInactifs()` retire les membres sans signe de vie depuis plus de 60 s, avec **transfert d'hôte** si besoin (`retirerMembre`), et diffuse `SalonMisAJour`. Seulement quand le salon est `ouvert` (pas pendant une partie).

## Brouillage radar contre un humain (série de 5)
Effet sur chaque adversaire humain : `effets.brouillage = 2` → **ses 2 prochains tirs** ont un résultat caché.
- Dans `tirer()`, un tir brouillé ajoute l'id du tir dans `effets.tirs_brouilles` et décrémente `brouillage`.
- **Masqué côté serveur** dans `EtatPartie` : résultat `brouille` au lieu de touché/raté, navire coulé et caisse ramassée cachés, et `serie`, `touches`, `monnaie`, `xp` à `null` (sinon ils trahiraient une touche). Même en lisant le JSON, la victime ne sait rien.
- La réponse HTTP du tir est filtrée par `MoteurDeJeu::masquerTirsBrouilles()` (les séries débloquées ne sont pas annoncées).
- En 3D : un **« ? »** violet sur la case ; bandeau « Radar brouillé ».
- **Révélation** : au début du tour suivant de la victime, une fois `brouillage` à 0, `tirs_brouilles` est vidé → les vrais résultats s'affichent (« Brouillage terminé » dans le journal).
- Les autres joueurs (dont la cible) voient les vrais résultats : seule la victime est brouillée.

## Nouvelles colonnes → [[MCD]]
| Table | Colonne | Type | Défaut |
|---|---|---|---|
| `parties` | `fin_tour_at` | timestamp, nullable | `null` (pas de chrono) |
| `participants` | `tours_manques` | unsignedTinyInteger | `0` |
| `participants` | `derniere_activite_at` | timestamp, nullable | `null` |
| `users` | `derniere_activite_at` | timestamp, nullable | `null` |

## Tests (`tests/Feature/ChronoDeconnexionTest.php`, 19 tests)
Le temps est **gelé** (`freezeSecond`) puis avancé avec `$this->travel(31)->seconds()` : pas d'attente réelle.
Chrono qui démarre et repart, `temps-ecoule` trop tôt (422), après l'échéance, double appel, tir en retard refusé, Pression (10 s), pas de chrono contre l'IA, commande artisan, heartbeat, forfait refusé / accepté (3 tours manqués, 60 s), compte à rebours, équipe, canal de présence, logout → `hors_ligne`, ami inactif, membre retiré du salon, brouillage masqué puis révélé.

E2E (Playwright, 2 navigateurs, délais raccourcis par le `.env`) : chrono qui décroît chez les deux, tour qui passe tout seul, onglet fermé → « Adversaire déconnecté » → victoire par forfait ; et le « ? » du brouillage.

## Limites connues
- Les navigateurs ralentissent les `setInterval` des onglets en arrière-plan (jusqu'à 1 fois par minute au bout de 5 min) : un joueur qui laisse l'onglet caché longtemps peut être vu déconnecté.
- Pendant le **placement**, pas de chrono : un joueur qui ne valide jamais bloque la partie.
- Brouillage : le nombre de tirs bonus reste visible (Barrage débloqué pendant le brouillage).
- Si tout le monde quitte une partie, seule la commande planifiée la fait avancer (un tour par minute), sans jamais la terminer.
