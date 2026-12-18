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
- [ ] **Salon privé** : pas de colonne dans `salons` ; tous les salons ouverts sont listés. Ajouter `est_prive` ?
- [ ] **Abandon en équipe** : aujourd'hui toute l'équipe perd. Plutôt remplacer le joueur par une IA ?
- [ ] **Déconnexion en pleine partie** : rien ne remplace un joueur qui ferme l'onglet (la partie l'attend)
- [ ] `statut_presence` = `hors_ligne` à la déconnexion : pas encore codé (à voir avec le système d'amis)
- [ ] Monnaie de départ : 500 pièces, à valider
- [ ] **Chrono de réflexion** : pas encore codé (il faudra un temps limite par tour pour que la série « Pression » ait un effet en 1v1)
- [ ] **Brouillage contre un humain** : l'effet est enregistré (`effets.brouillage`) mais l'affichage « résultat masqué » reste à faire pour le 1v1
- [ ] Les **séries** ne profitent qu'aux joueurs humains (l'IA n'en déclenche pas) : OK ?
