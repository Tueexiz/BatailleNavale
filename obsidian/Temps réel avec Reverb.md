---
tags: [bataille-navale, reverb, websocket]
---
# Temps réel avec Reverb

Retour : [[00 - Accueil]]

## Le principe (exemple du cahier des charges)
1. Le joueur 1 tire → requête HTTP `POST` vers Laravel
2. Laravel **valide** le tir (c'est son tour ? case déjà visée ?), l'enregistre dans `tirs`, puis déclenche l'événement **`TirEffectue`**
3. L'événement implémente `ShouldBroadcast` → Laravel l'envoie à **Reverb** (serveur WebSocket)
4. Reverb le pousse au navigateur du joueur 2, abonné via **Echo** au canal privé `partie.{id}`
5. Le JS du joueur 2 met à jour sa grille **sans recharger la page**

## Déjà en place
- `laravel/reverb` installé, `config/reverb.php`, variables `REVERB_*` dans `.env`
- `resources/js/echo.js` : connexion Echo
- `routes/channels.php` : on y déclarera qui a le droit d'écouter le canal d'une partie

## Lancer en local
`php artisan reverb:start` (port 8080), en plus de `php artisan serve` et `npm run dev`

## Contre l'IA : pas besoin de WebSocket
L'IA joue **dans la même requête HTTP** que le joueur, et la réponse contient déjà son tir. Reverb servira pour le **1v1 en ligne**, où l'adversaire est dans un autre navigateur.

## À faire
- [ ] Événement `TirEffectue` + canal privé `partie.{id}`, déclenché dans `MoteurDeJeu::jouerTour` (le moteur renvoie déjà la liste des événements à diffuser)
- [ ] Autorisation du canal : seuls les participants de la partie
