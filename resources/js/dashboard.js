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

// Filament passes the active-filter count to the trigger as a string, so "0" still renders a badge. Hide zero badges.
const hideZeroBadges = () => document.querySelectorAll('.fi-btn-badge-ctn, .fi-icon-btn-badge-ctn').forEach((b) => {
    b.toggleAttribute('data-zero-badge', b.textContent.trim() === '0');
});
let zeroQueued = false;
new MutationObserver(() => {
    if (zeroQueued) return;
    zeroQueued = true;
    requestAnimationFrame(() => { zeroQueued = false; hideZeroBadges(); });
}).observe(document.documentElement, { childList: true, subtree: true });
document.addEventListener('DOMContentLoaded', hideZeroBadges);
