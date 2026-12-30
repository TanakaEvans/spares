// The trade portal: a page of its own, so a customer downloads nothing of the shop's own screens.
import './bootstrap';
import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { route as ziggyRoute } from 'ziggy-js';

window.route = (name, params) => ziggyRoute(`portal.${name}`, params, true, window.Ziggy);

createInertiaApp({
    title: (title) => title,
    resolve: (name) => import.meta.glob('./Portal/**/*.jsx', { eager: true })[`./Portal/${name}.jsx`],
    setup({ el, App, props }) { createRoot(el).render(<App {...props} />); },
    progress: { color: '#c2410c' },
});
