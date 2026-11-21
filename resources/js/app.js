import './bootstrap';

import Alpine from 'alpinejs';
import lessonVideo from './youtube-duration';

window.Alpine = Alpine;
Alpine.data('lessonVideo', lessonVideo);

Alpine.start();
