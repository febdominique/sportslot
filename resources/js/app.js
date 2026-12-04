import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

document.addEventListener('DOMContentLoaded', () => {
    const revenueCanvas = document.getElementById('revenue-chart');
    if (revenueCanvas) {
        import('./charts/revenue-chart').then(({ initRevenueChart }) => {
            initRevenueChart(revenueCanvas);
        });
    }
});
