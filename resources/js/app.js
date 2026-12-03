import Alpine from 'alpinejs';
import pos from './pos';

window.Alpine = Alpine;
Alpine.data('pos', pos);
Alpine.start();