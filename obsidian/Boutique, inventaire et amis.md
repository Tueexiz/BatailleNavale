---
tags: [bataille-navale, boutique, inventaire, amis]
---
# Boutique, inventaire et amis

Retour : [[00 - Accueil]] · Données : [[MCD]] · Code : [[Architecture du code]]

Maquettes 04 (boutique) et 05 (profil / inventaire / amis). Branche `feature/boutique-inventaire` → [[Branches Git]].

## Règles du cahier des charges
- Une arme est **débloquée par le niveau** (`armes.niveau_requis`) et **achetée avec la monnaie** (`armes.prix`).
- Une arme est **universelle** (`type_bateau_id` vide) ou **spécifique** à un type de bateau.
- On peut acheter **plusieurs exemplaires** d'une même arme (pour équiper plusieurs bateaux).
- Un exemplaire est équipé sur **un seul** type de bateau à la fois.
- Un joueur n'a **qu'un exemplaire équipé par type de bateau** : contrainte unique `(user_id, type_bateau_equipe_id)`.
- Une arme spécifique ne s'équipe que sur **son** type de bateau.

## L'économie : plus tu joues, plus tu es fort
- Chaque niveau passé rapporte **50 × le nouveau niveau** en pièces (`User::primeDeNiveaux`). Aucun argent réel.
- Cinq bateaux à acheter une seule fois. Ils remplacent d'office le navire du même type, avec la **même taille**.

| Bateau | Remplace | Niveau | Prix | Bonus |
|---|---|---|---|---|
| Mistral | Torpilleur | 5 | 800 | arme : 1 tir de recharge en moins |
| Tempête | Croiseur | 5 | 800 | 1 tir en moins |
| Abysse | Sous-marin | 8 | 1500 | 2 tirs en moins |
| Colosse | Cuirassé | 11 | 2500 | 2 tirs en moins, chargée à 50 % au départ |
| Titan | Porte-avions | 15 | 4000 | 2 tirs en moins, prête au départ |

- Le bonus porte sur l'arme : sans arme équipée, le bateau n'apporte rien (la boutique le dit).
- `Navire::rechargeTirs()` fait le calcul, toujours côté serveur. Pour changer les prix : `database/seeders/BateauSeeder.php`.
- Armes et bateaux passent par la même méthode `BoutiqueController::vendre()`.

## Tables touchées
| Table | Rôle |
|---|---|
| `armes` | catalogue (lecture seule) |
| `types_bateaux` | les 5 emplacements d'équipement |
| `users` | `niveau`, `monnaie` (débitée à l'achat), `statut_presence` |
| `exemplaires_armes` | une ligne par arme achetée ; `type_bateau_equipe_id` = emplacement (ou vide) |
| `amities` | demandeur → receveur, `statut` = `en_attente` ou `acceptee` |
| `participants`, `parties`, `caisses` | lues pour les statistiques du profil |

## Déroulé d'un achat (`BoutiqueController::acheter`)
1. Le formulaire envoie un **POST** (l'achat modifie la base, donc pas de GET).
2. On ouvre une **transaction** (`DB::transaction`) : tout réussit ou rien n'est enregistré.
3. On relit le joueur avec **`lockForUpdate()`** : la ligne est verrouillée. Si deux achats arrivent en même temps, le deuxième attend le premier et voit la monnaie déjà débitée → impossible de dépenser deux fois les mêmes pièces.
4. Vérifications : `niveau >= niveau_requis`, puis `monnaie >= prix`. Sinon message d'erreur et rien n'est modifié.
5. On débite la monnaie et on crée l'`ExemplaireArme` **non équipé**.
6. Redirection avec un message flash (`succes` ou `erreur`).

Côté affichage, chaque carte est : **verrouillée** (cadenas + « Niveau X requis »), **trop chère**, ou **achetable**. Les filtres (Toutes / Universelles / un bateau) sont en Alpine : une variable `filtre` et un `x-show` par carte, sans appel serveur.

## Déroulé d'un équipement (`InventaireController::equiper`)
1. **Sécurité** : l'exemplaire doit appartenir au joueur connecté, sinon **403**.
2. Validation : `type_bateau_id` doit exister.
3. Compatibilité : `Arme::estCompatibleAvec($type)` (universelle, ou même type de bateau). Sinon erreur.
4. Dans une transaction : on **libère l'emplacement** (l'éventuel autre exemplaire passe à `null`), puis on place l'exemplaire. L'ordre compte à cause de la contrainte unique.
5. Équiper un exemplaire déjà équipé ailleurs le **déplace** (il n'est jamais sur deux bateaux).
6. `desequiper` remet simplement `type_bateau_equipe_id` à `null`.

Le moteur ([[Moteur de jeu et IA]]) lit l'exemplaire équipé sur chaque type de bateau au placement : rien à changer côté jeu.

## Statistiques du profil (`ProfilController`)
Calculées depuis `participants`, uniquement pour les parties `terminee` :
- **victoire** si `participants.equipe = parties.equipe_gagnante` ;
- précision = touches / tirs ; meilleure série = maximum ; caisses = `caisses.recupere_par_id` parmi mes participations ;
- historique : les 10 dernières, adversaire = « IA » (`est_ia`) ou les pseudos, lien vers `parties.fin`.

## Système d'amis (`AmiController`)
La table `amities` a pour clé primaire `(demandeur_id, receveur_id)`. Les relations `demandesEnvoyees()` et `demandesRecues()` du modèle `User` pointent dessus ; `amis()` réunit les deux sens avec le statut `acceptee`.

| Action | Effet |
|---|---|
| Rechercher | GET `/profil?recherche=…` (recherche partielle sur le pseudo) |
| Demander | crée une ligne `en_attente` |
| Accepter | passe la ligne à `acceptee` (seulement une demande **reçue**) |
| Refuser | supprime la ligne |
| Annuler | supprime une demande **envoyée** en attente |
| Retirer | supprime la ligne acceptée, quel que soit le sens |

Interdits : s'ajouter soi-même, les doublons. **Demande croisée** : si A→B existe et que B demande A, on accepte directement (une seule ligne, pas deux).
Chaque ami affiche son `statut_presence` et son niveau ; la présence en temps réel viendra avec [[Temps réel avec Reverb]].

## Tests
`BoutiqueTest`, `InventaireTest`, `AmisTest`, `ProfilTest` (19 tests) : achat OK / niveau / monnaie, équiper (universelle, mauvais bateau, remplacement, exemplaire d'autrui), amis, statistiques.
