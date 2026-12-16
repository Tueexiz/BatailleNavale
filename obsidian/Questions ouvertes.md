---
tags: [bataille-navale, todo]
---
# Questions ouvertes

Retour : [[00 - Accueil]]

- [ ] **Caisses** : le cahier des charges dit qu'on pose ses caisses sur la grille adverse et que « celui qui tire dessus » gagne le bonus. Mais celui qui tire sur la grille adverse, c'est soi-même → on récupère ses propres caisses ? À clarifier avec le prof. Le MCD gère les deux cas (`poseur` / `recupere_par`).
- [ ] **Combien de caisses** par joueur ? (3 pour l'instant, constante `NB_CAISSES`)
- [ ] **Une seule arme par bateau** ? (supposé oui, contrainte UNIQUE dans `exemplaires_armes`)
- [ ] **Équilibrage** des armes et séries (prix, niveaux, recharges) : valeurs provisoires dans `CatalogueSeeder`
- [ ] **Mode équipe** : tour par tour joueur par joueur, ou toute l'équipe en même temps ?
- [ ] Monnaie de départ : 500 pièces, à valider
