---
tags: [bataille-navale, bdd, merise]
---
# MCD : base de données

Retour : [[00 - Accueil]]

- Diagramme draw.io : `docs/MCD.drawio` (à ouvrir sur app.diagrams.net)
- Version détaillée avec le MLD : `docs/MCD.md`

## Les 12 entités
- **Catalogue** (données fixes, remplies par les seeders) : `TYPE_BATEAU`, `BATEAU`, `ARME`, `SERIE`
- **Joueur et possessions** : `JOUEUR`, `EXEMPLAIRE_ARME`
- **Social** : `SALON` (+ amitié = association réflexive sur JOUEUR)
- **Partie** : `PARTIE`, `PARTICIPANT`, `NAVIRE`, `CAISSE`, `TIR`

## Les idées clés à savoir expliquer
1. **PARTICIPANT ≠ JOUEUR** : un joueur fait plein de parties. PARTICIPANT = « ce joueur dans cette partie » (son équipe, ses stats du match). JOUER est en **0,1** : un participant sans joueur, **c'est l'IA**.
2. **EXEMPLAIRE_ARME** : une ligne par achat. EQUIPER en **0,1** = un exemplaire sur un seul bateau à la fois. Pour 2 bateaux, il faut 2 exemplaires, donc 2 lignes.
3. **COMPATIBLE en 0,1** : une arme sans type de bateau = **arme universelle**.
4. **ETRE_AMI** : association **réflexive** (JOUEUR ↔ JOUEUR) avec demandeur / receveur et un statut (en_attente / acceptee).
5. **equipe_cible** sur TIR et CAISSE : en équipe, chaque équipe a **une grande grille commune**. En 1v1, une équipe = un joueur, donc le même modèle marche partout.
6. **Pas de table NIVEAU** : la courbe d'XP est une formule, `XP pour passer au niveau suivant = 100 × niveau^1,5`.

## Attributs ajoutés pour le chrono et la déconnexion → [[Chrono et déconnexion]]
| Entité (table) | Attribut | Type | Défaut | Rôle |
|---|---|---|---|---|
| PARTIE (`parties`) | `fin_tour_at` | DATETIME (timestamp), nullable | NULL | échéance du tour en cours (NULL = pas de chrono, ex. contre l'IA) |
| PARTICIPANT (`participants`) | `tours_manques` | TINYINT non signé | 0 | tours laissés passer d'affilée (3 = déconnecté) |
| PARTICIPANT (`participants`) | `derniere_activite_at` | DATETIME (timestamp), nullable | NULL | dernier heartbeat pendant la partie |
| JOUEUR (`users`) | `derniere_activite_at` | DATETIME (timestamp), nullable | NULL | dernière activité sur le site (« en ligne », salon) |

Migration : `database/migrations/2026_12_17_000001_ajouter_chrono_et_presence.php`.

## Attributs ajoutés pendant les finitions (2026-12-18)
| Entité (table) | Attribut | Type | Défaut | Rôle |
|---|---|---|---|---|
| PARTIE (`parties`) | `fin_placement_at` | DATETIME (timestamp), nullable | NULL | échéance du placement en ligne ; à 0, placement automatique des flottes non validées |
| SALON (`salons`) | `est_prive` | BOOLEAN | faux | salon absent de la liste publique (on entre par code ou invitation) |

Migrations : `2026_12_18_000001_ajouter_chrono_placement.php` et `2026_12_18_000002_ajouter_salon_prive.php`.
`parties.equipe_gagnante` était déjà nullable : une partie **abandonnée par tous** se termine avec `equipe_gagnante = NULL` (sans vainqueur).

Le diagramme `docs/MCD.drawio` contient tous ces attributs (chrono, présence, placement, salon privé).

## Les bateaux de la boutique (2026-12-20)
- Entité **BATEAU** (`bateaux`) : `nom`, `niveau_requis`, `prix`, `bonus_recharge` (tirs en moins), `charge_depart` (%). Elle est liée à TYPE_BATEAU : le navire qu'elle remplace.
- **ACQUERIR** (JOUEUR 0,n ↔ BATEAU 0,n) : table de liaison `bateau_user`, clé primaire `(user_id, bateau_id)`, donc un seul achat possible.
- NAVIRE a `bateau_id`, nullable : le bateau engagé, noté au placement. Un achat en pleine partie ne change pas la partie.

Migration : `2026_12_20_000001_ajouter_bateaux.php`. Le diagramme `docs/MCD.drawio` n'a pas encore cette entité.

## Passage MCD → MLD
- 1,1 ↔ 0,n → **clé étrangère** côté 1,1
- 0,1 → clé étrangère **nullable**
- n,n → **table de liaison** (`amities`, `membres_salon`, `series_declenchees`)
- JOUEUR → table `users` (celle qu'attend l'auth Laravel)

## Où c'est dans le code
- Migrations : `database/migrations/2026_12_16_*`
- Modèles : `app/Models/` (chaque relation Eloquent = une association du MCD, commentée)
- Données : `database/seeders/CatalogueSeeder.php`
