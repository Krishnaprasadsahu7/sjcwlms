import './bootstrap';

import Alpine from 'alpinejs';
import lessonVideo from './youtube-duration';
import watchTracker from './watch-tracker';
import questionForm from './question-form';
import quizAttempt from './quiz-attempt';
import certificateDesigner from './certificate-designer';
import { initCertificateFit } from './certificate-fit';

window.Alpine = Alpine;
Alpine.data('lessonVideo', lessonVideo);
Alpine.data('watchTracker', watchTracker);
Alpine.data('questionForm', questionForm);
Alpine.data('quizAttempt', quizAttempt);
Alpine.data('certificateDesigner', certificateDesigner);

Alpine.start();

initCertificateFit();
