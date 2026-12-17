import './bootstrap';

import Alpine from 'alpinejs';
import { placement } from './jeu/placement';
import { partie } from './jeu/partie';

// Composants Alpine utilisables dans les vues Blade avec x-data="..."
Alpine.data('placement', placement);
Alpine.data('partie', partie);

window.Alpine = Alpine;

Alpine.start();
