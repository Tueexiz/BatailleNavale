---
tags: [bataille-navale, todo]
---
# Questions ouvertes

Retour : [[00 - Accueil]]

- [x] **Caisses** : tranché le 2026-12-17, voir [[Règle des caisses]].
- [ ] **Combien de caisses** par joueur ? (3 pour l'instant, constante `NB_CAISSES`)
- [ ] **Une seule arme par bateau** ? (supposé oui, contrainte UNIQUE dans `exemplaires_armes`)
- [ ] **Équilibrage** des armes et séries (prix, niveaux, recharges) : valeurs provisoires dans `CatalogueSeeder`
- [x] **Mode équipe** : tour par tour **joueur par joueur**, en alternant les équipes (E1 j1, E2 j1, E1 j2…) → [[Salon et multijoueur]]
- [x] **Joueur dont la flotte est coulée** (équipe) : il continue de tirer à son tour (choix testé)
- [x] **Taille de grille** : `ceil(10 × √joueurs par équipe)` → 16v16 = 40×40 (et pas 57×57 avec le total des joueurs)
- [x] **Salon privé** : colonne `salons.est_prive` ajoutée le 2026-12-18. Un salon privé n'est pas listé ; on y entre par code ou invitation → [[Salon et multijoueur]]
- [ ] **Abandon en équipe** : aujourd'hui toute l'équipe perd. Plutôt remplacer le joueur par une IA ?
- [x] **Déconnexion en pleine partie** : ses tours passent au chrono ; après 3 tours manqués ou 60 s sans signe de vie, victoire par forfait → [[Chrono et déconnexion]]
- [x] `statut_presence` = `hors_ligne` à la déconnexion (logout) ; « en ligne » calculé sur l'activité des 2 dernières minutes → [[Chrono et déconnexion]]
- [ ] Monnaie de départ : 500 pièces, à valider
- [x] **Chrono de réflexion** : 30 s par tour en ligne, 10 s sous « Pression » ; pas de chrono contre l'IA → [[Chrono et déconnexion]]
- [x] **Brouillage contre un humain** : résultats de ses 2 prochains tirs masqués par le serveur (« ? »), révélés au tour suivant → [[Chrono et déconnexion]]
- [ ] Les **séries** ne profitent qu'aux joueurs humains (l'IA n'en déclenche pas) : OK ?
- [x] **Placement sans fin** : chrono de placement (90 s, `parties.fin_placement_at`) ; à 0, le serveur place au hasard les flottes non validées → [[Chrono et déconnexion]]
- [x] **Partie abandonnée par tout le monde** : après 5 min sans aucun humain, la commande planifiée la termine **sans vainqueur** (`equipe_gagnante = NULL`) → [[Chrono et déconnexion]]
- [x] **Onglet mis en veille / fermé** : au retour, le navigateur renvoie tout de suite un signe de vie et recharge l'état ; à la fermeture, il prévient le serveur (`pagehide`) → [[Chrono et déconnexion]]
- [x] **Équipe** : les révélations (sonar, détection) d'un joueur sont partagées avec ses coéquipiers
- [x] **Brouillage** : il masque aussi les tirs bonus, les révélations et le trésor (niveau, pièces) pendant le brouillage
- [x] **Inviter un ami** depuis sa liste d'amis en ligne, directement dans le salon → [[Salon et multijoueur]]
