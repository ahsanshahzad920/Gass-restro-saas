import './modules/theme';
import './modules/dialog';
import './modules/menu';
import './modules/tabs';
import './modules/toast';
import './modules/palette';
import './modules/density';
import './modules/optimistic';
import './modules/order-cue';
import './modules/focal';
import './modules/upload';

// Charts are only fetched on pages that have one.
if (document.querySelector('[data-chart]')) import('./modules/chart');
