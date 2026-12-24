import Echo from 'laravel-echo';

import Pusher from 'pusher-js';
window.Pusher = Pusher;

// En ligne, VITE_REVERB_HOST est vide : le temps réel passe par l'adresse du site, quel que soit son nom de domaine.
const portDuSite = window.location.port || (window.location.protocol === 'https:' ? 443 : 80);

window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY,
    wsHost: import.meta.env.VITE_REVERB_HOST || window.location.hostname,
    wsPort: import.meta.env.VITE_REVERB_PORT || portDuSite,
    wssPort: import.meta.env.VITE_REVERB_PORT || portDuSite,
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
    enabledTransports: ['ws', 'wss'],
});
