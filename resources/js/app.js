import './bootstrap';

import Alpine from 'alpinejs';
import { placement } from './jeu/placement';
import { partie } from './jeu/partie';
import { attente } from './jeu/attente';
import { salon } from './multijoueur/salon';
import { invitations } from './multijoueur/invitations';

// Composants Alpine utilisables dans les vues Blade avec x-data="..."
Alpine.data('placement', placement);
Alpine.data('partie', partie);
Alpine.data('attente', attente);
Alpine.data('salon', salon);
Alpine.data('invitations', invitations);

window.Alpine = Alpine;

Alpine.start();
