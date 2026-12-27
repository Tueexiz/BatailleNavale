import './bootstrap';

import Alpine from 'alpinejs';
import { placement } from './jeu/placement';
import { partie } from './jeu/partie';
import { attente } from './jeu/attente';
import { salon } from './multijoueur/salon';
import { recherche } from './multijoueur/recherche';
import { invitations } from './multijoueur/invitations';
import { accueil, fondMer, vitrine } from './interface/fondMer';
import { animerPage } from './interface/animations';

// Composants Alpine utilisables dans les vues Blade avec x-data="..."
Alpine.data('placement', placement);
Alpine.data('partie', partie);
Alpine.data('attente', attente);
Alpine.data('salon', salon);
Alpine.data('recherche', recherche);
Alpine.data('invitations', invitations);
Alpine.data('accueil', accueil);
Alpine.data('fondMer', fondMer);
Alpine.data('vitrine', vitrine);

window.Alpine = Alpine;

Alpine.start();
animerPage();
