# Modèle de données — Bataille Navale

Le diagramme modifiable est dans [`MCD.drawio`](MCD.drawio). Ouvre-le sur https://app.diagrams.net ou avec l'extension VS Code « Draw.io Integration ».

Légende (Merise) :
- **Rectangle bleu** = entité. Le premier attribut, souligné, est l'identifiant.
- **Ellipse jaune** = association, avec ses éventuels attributs.
- **Cardinalités** `min,max` : combien de fois une occurrence de l'entité participe à l'association.

---

## 1. Dictionnaire des entités

| Entité | Rôle | Attributs |
|---|---|---|
| **JOUEUR** | Un compte | pseudo, email, mot_de_passe, niveau, xp, monnaie, statut_presence (hors_ligne / en_ligne / en_salon / en_partie), derniere_activite |
| **TYPE_BATEAU** | Les 5 classes de navires (catalogue fixe) | nom, taille (5, 4, 3, 3, 2) |
| **ARME** | Arme spéciale vendue en boutique (catalogue) | nom, description, niveau_requis, prix, recharge_tirs (nb de tirs normaux avant activation), effet |
| **EXEMPLAIRE_ARME** | Une arme **achetée** : une ligne par exemplaire | date_achat |
| **SERIE** | Bonus de série de tirs (scorestreak, catalogue) | nom, description, tirs_requis, effet, cible (soi / adversaire) |
| **SALON** | Lobby d'avant-partie | code, taille_equipe (1 à 16), statut, est_prive (privé = absent de la liste publique, accessible par code ou invitation) |
| **PARTIE** | Un match | mode (ia / 1v1 / equipe), taille_grille, statut (placement / en_cours / terminee), numero_tour, fin_placement (échéance du placement), fin_tour (échéance du chrono), equipe_gagnante (vide = partie abandonnée, sans vainqueur) |
| **PARTICIPANT** | Un joueur **dans une partie** donnée (ou l'IA) | equipe (1 ou 2), est_ia, placement_valide, ordre_tour, serie_en_cours, meilleure_serie, nb_tirs, nb_touches, xp_gagne, monnaie_gagnee, tours_manques, derniere_activite, effets (JSON : tirs bonus, brouillage, cases révélées…) |
| **NAVIRE** | Un bateau posé sur une grille pendant une partie | x, y, orientation (H/V), est_coule, compteur_recharge |
| **CAISSE** | Caisse bonus posée sur la grille adverse | equipe_cible, x, y, gain_monnaie, gain_xp |
| **TIR** | Un tir effectué | equipe_cible, x, y, resultat (rate / touche / coule / caisse), type_tir (normal / arme / serie), numero_tour |

## 2. Associations et cardinalités (comment les lire)

| Association | Lecture |
|---|---|
| ETRE_AMI (JOUEUR ↔ JOUEUR) | Association **réflexive** : un joueur peut demander 0..n amis et en recevoir 0..n. Attributs : statut (en_attente / acceptee), date_demande |
| HEBERGER | Un salon a **1 seul** hôte ; un joueur peut héberger 0..n salons |
| REJOINDRE | Un salon contient 1..n joueurs ; attributs equipe, est_pret (statut *Prêt / En attente*) |
| LANCER | Un salon peut lancer 0..n parties ; une partie vient de 0 ou 1 salon (une partie contre l'IA n'a pas de salon) |
| PARTICIPER | Une partie a **au moins 2** participants (jusqu'à 32 en 16v16) ; un participant appartient à 1 seule partie |
| JOUER | Un participant est joué par **0 ou 1** joueur : **0 = c'est l'IA** |
| POSSEDER | Un exemplaire appartient à 1 seul joueur |
| CORRESPONDRE | Un exemplaire est une copie d'1 seule arme du catalogue |
| COMPATIBLE | Une arme est liée à **0 ou 1** type de bateau : **0 = arme universelle** |
| EQUIPER | Un exemplaire est équipé sur **0 ou 1** bateau : c'est la règle « une arme = un seul bateau à la fois » |
| DEPLOYER | Un participant déploie ses navires (5 par joueur) |
| ETRE_DE_TYPE | Chaque navire posé est d'un type (porte-avions…) |
| EMBARQUER | Le navire garde l'exemplaire d'arme qui était équipé au lancement de la partie |
| POSER / RECUPERER | Un participant pose des caisses ; une caisse est récupérée par 0 ou 1 participant |
| EFFECTUER | Un tir est effectué par 1 participant |
| TOUCHER | Un tir touche 0 ou 1 navire (0 = raté ou caisse) |
| UTILISER | Un tir utilise 0 ou 1 arme spéciale (0 = tir normal) |
| DECLENCHER | Un participant déclenche des séries pendant la partie (attribut numero_tour) |

### Règles de gestion qui ne se voient pas sur le schéma
1. Un joueur n'équipe qu'**un exemplaire par type de bateau** (contrainte d'unicité dans le MLD).
2. Un exemplaire ne s'équipe que sur un type de bateau **compatible** : celui de l'arme, ou n'importe lequel si l'arme est universelle. C'est vérifié en PHP.
3. **Grille d'équipe** : en mode équipe, chaque équipe partage une grande grille. C'est pour ça que TIR et CAISSE visent une `equipe_cible` et pas un joueur. En 1v1, une équipe = un joueur, donc le même modèle marche partout.
4. **Courbe d'XP** : pas de table, c'est une formule : XP pour passer du niveau *n* à *n+1* = `100 × n^1,5` (arrondi).
5. **Caisses** : on les pose sur la grille adverse et c'est le poseur (ou son équipe) qui les ramasse en tirant dessus, car on ne tire que sur la grille adverse. `recupere_par_id` reste null tant que la caisse n'est pas ramassée.
6. **effets (JSON)** : les effets temporaires d'une partie (tirs bonus, tours de brouillage, cases révélées). Ils changent souvent de forme et ne sont jamais recherchés en SQL, donc une colonne JSON suffit au lieu de créer une table par effet.
7. **Taille de grille** : 10×10 en 1v1, puis elle grandit avec le nombre de joueurs par équipe : `ceil(10 × √n)`, soit 15×15 en 2v2 et 40×40 en 16v16. Elle est stockée dans `parties.taille_grille`.
8. **Chrono et présence** : `fin_tour` est l'heure limite du tour en cours, fixée par le serveur. `derniere_activite` est mise à jour par le signal de présence envoyé toutes les 15 s. `tours_manques` compte les tours perdus au chrono d'affilée. Un joueur qui a manqué 3 tours, ou qui n'a donné aucun signal depuis 60 s, est déconnecté, et l'adversaire peut réclamer le forfait.
9. **Chrono de placement** : `fin_placement` est l'heure limite pour placer sa flotte en ligne. Passé ce délai, le serveur place au hasard les flottes non validées et la bataille commence. Une partie dont **tous** les humains sont partis depuis 5 min est terminée **sans vainqueur** (`equipe_gagnante` reste vide).
10. **Salon privé** : `est_prive` (booléen, faux par défaut). Un salon privé n'apparaît pas dans la liste publique ; on le rejoint avec son code ou par invitation.

---

## 3. MLD (passage aux tables)

Règles de passage :
- une association **1,1 ↔ 0,n** devient une **clé étrangère** du côté 1,1 ;
- une association **0,1** devient une clé étrangère **nullable** ;
- une association **n,n** devient une **table de liaison**.

> `#` = clé étrangère, souligné = clé primaire. On garde `users` pour JOUEUR parce que c'est la table attendue par l'authentification de Laravel.

- **users** (<u>id</u>, pseudo, email, password, niveau, xp, monnaie, statut_presence, derniere_activite_at, created_at, updated_at)
- **amities** (<u>#demandeur_id, #receveur_id</u>, statut, created_at) — *table de liaison n,n*
- **types_bateaux** (<u>id</u>, nom, taille)
- **armes** (<u>id</u>, nom, description, niveau_requis, prix, recharge_tirs, effet, #type_bateau_id NULL)
- **exemplaires_armes** (<u>id</u>, #user_id, #arme_id, #type_bateau_equipe_id NULL, created_at) — UNIQUE(user_id, type_bateau_equipe_id)
- **series** (<u>id</u>, nom, description, tirs_requis, effet, cible)
- **salons** (<u>id</u>, code, #hote_id, taille_equipe, statut, est_prive, created_at)
- **membres_salon** (<u>#salon_id, #user_id</u>, equipe, est_pret) — *table de liaison n,n*
- **parties** (<u>id</u>, #salon_id NULL, mode, taille_grille, statut, numero_tour, fin_placement_at, fin_tour_at, equipe_gagnante NULL, debut_at, fin_at)
- **participants** (<u>id</u>, #partie_id, #user_id NULL, equipe, est_ia, placement_valide, ordre_tour, serie_en_cours, meilleure_serie, nb_tirs, nb_touches, xp_gagne, monnaie_gagnee, tours_manques, derniere_activite_at, effets JSON)
- **navires** (<u>id</u>, #participant_id, #type_bateau_id, #exemplaire_arme_id NULL, x, y, orientation, est_coule, compteur_recharge)
- **caisses** (<u>id</u>, #participant_id, #recupere_par_id NULL, equipe_cible, x, y, gain_monnaie, gain_xp)
- **tirs** (<u>id</u>, #participant_id, #navire_touche_id NULL, #arme_id NULL, equipe_cible, x, y, resultat, type_tir, numero_tour, created_at)
- **series_declenchees** (<u>id</u>, #participant_id, #serie_id, numero_tour) — *n,n avec un id technique, car la même série peut être déclenchée plusieurs fois*

## Les bateaux de la boutique (2026-12-20)
- Entité **BATEAU** (`bateaux`) : `nom`, `niveau_requis`, `prix`, `bonus_recharge` (tirs en moins), `charge_depart` (%). Elle est liée à TYPE_BATEAU : le navire qu'elle remplace.
- **ACQUERIR** (JOUEUR 0,n ↔ BATEAU 0,n) : table de liaison `bateau_user`, clé primaire `(user_id, bateau_id)`, donc un seul achat possible.
- NAVIRE a `bateau_id`, nullable : le bateau engagé, noté au placement. Un achat en pleine partie ne change pas la partie.

Migration : `2026_12_20_000001_ajouter_bateaux.php`. Le diagramme `docs/MCD.drawio` n'a pas encore cette entité.
