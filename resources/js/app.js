import './bootstrap';

import Alpine from 'alpinejs';
import { placement } from './jeu/placement';

// Composants Alpine utilisables dans les vues Blade avec x-data="..."
Alpine.data('placement', placement);

window.Alpine = Alpine;

Alpine.start();
