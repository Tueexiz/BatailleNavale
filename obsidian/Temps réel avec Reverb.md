---
tags: [bataille-navale, reverb, websocket]
---
# Temps réel avec Reverb

Retour : [[00 - Accueil]]

## Le principe (exemple du cahier des charges)
1. Le joueur 1 tire → requête HTTP `POST` vers Laravel
2. Laravel **valide** le tir (c'est son tour ? case déjà visée ?), l'enregistre dans `tirs`, puis déclenche l'événement **`TirEffectue`**
3. L'événement implémente `ShouldBroadcastNow` → Laravel l'envoie **tout de suite** à **Reverb** (serveur WebSocket), sans file d'attente
4. Reverb le pousse au navigateur du joueur 2, abonné via **Echo** au canal privé `partie.{id}`
5. Le JS du joueur 2 met à jour sa grille **sans recharger la page**

## Déjà en place
- `laravel/reverb` installé, `config/reverb.php`, variables `REVERB_*` dans `.env`
- `resources/js/echo.js` : connexion Echo
- `routes/channels.php` : qui a le droit d'écouter quel canal (salon, partie, invitations)
- Tous les événements, canaux et le déroulé d'un tir : → [[Salon et multijoueur]]

## Lancer en local (4 terminaux)
```bash
php artisan serve          # le site, http://localhost:8000
npm run dev                # Vite : JS/CSS
php artisan reverb:start   # le serveur WebSocket (port 8080 par défaut)
php artisan schedule:work  # chronos et parties abandonnées (filet de sécurité) → [[Chrono et déconnexion]]
```
- Ajouter `--debug` à `reverb:start` pour voir passer les messages.
- **Pas de worker** (`queue:work`) à lancer : nos événements sont `ShouldBroadcastNow`.
- Si Reverb n'est pas lancé, le jeu marche quand même (le tir est enregistré), mais l'autre joueur ne voit rien avant de recharger. L'erreur est notée dans `storage/logs/laravel.log`.
- Changer de port : `REVERB_PORT` (client) et `REVERB_SERVER_PORT` (serveur) dans `.env`, puis relancer `npm run dev` (Vite lit `VITE_REVERB_PORT` au démarrage).

## Contre l'IA : pas besoin de WebSocket
L'IA joue **dans la même requête HTTP** que le joueur, et la réponse contient déjà son tir. Reverb servira pour le **1v1 en ligne**, où l'adversaire est dans un autre navigateur.

## À faire
- [x] Événement `TirEffectue` + canal privé `partie.{id}`, diffusé par `PartieController::tirer` avec les événements renvoyés par `MoteurDeJeu::jouerTour` (filtrés : rien de secret)
- [x] Autorisation du canal : seuls les participants de la partie (testé)
- [x] Canal de présence `salon.{id}` : `SalonMisAJour`, `PartieLancee`
- [x] `PlacementValide`, `PartieDemarree` (écran d'attente), `PartieTerminee` (abandon), `InvitationSalon`
- [x] Pas de double animation : `toOthers` + en-tête `X-Socket-ID`
- [ ] Reconnexion : un joueur qui ferme l'onglet n'est pas remplacé (la partie l'attend)
- [x] Chrono de tour (pour la série « Pression » en ligne) → [[Chrono et déconnexion]]
