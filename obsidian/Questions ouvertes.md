---
tags: [bataille-navale, todo]
---
# Questions ouvertes

Retour : [[00 - Accueil]]

- [x] **Caisses** : tranché le 2026-12-17, voir [[Règle des caisses]].
- [ ] **Combien de caisses** par joueur ? (3 pour l'instant, constante `NB_CAISSES`)
- [ ] **Une seule arme par bateau** ? (supposé oui, contrainte UNIQUE dans `exemplaires_armes`)
- [ ] **Équilibrage** des armes et séries (prix, niveaux, recharges) : valeurs provisoires dans `CatalogueSeeder`
- [ ] **Mode équipe** : tour par tour joueur par joueur, ou toute l'équipe en même temps ?
- [ ] Monnaie de départ : 500 pièces, à valider
- [ ] **Chrono de réflexion** : pas encore codé (il faudra un temps limite par tour pour que la série « Pression » ait un effet en 1v1)
- [ ] **Brouillage contre un humain** : l'effet est enregistré (`effets.brouillage`) mais l'affichage « résultat masqué » reste à faire pour le 1v1
- [ ] Les **séries** ne profitent qu'aux joueurs humains (l'IA n'en déclenche pas) : OK ?
