import './bootstrap';

import Alpine from 'alpinejs';
import lessonVideo from './youtube-duration';
import watchTracker from './watch-tracker';

window.Alpine = Alpine;
Alpine.data('lessonVideo', lessonVideo);
Alpine.data('watchTracker', watchTracker);

Alpine.start();
