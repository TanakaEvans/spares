// Our own console: a separate page, so shops never download any of this.
import './bootstrap';
import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import { route as ziggyRoute } from 'ziggy-js';

window.route = (name, params) => ziggyRoute(name.startsWith('platform.') ? name : `platform.console.${name}`, params, true, window.Ziggy);

createInertiaApp({
    title: (title) => `${title} · SparesPro console`,
    resolve: (name) => import.meta.glob('./Console/**/*.jsx', { eager: true })[`./Console/${name}.jsx`],
    setup({ el, App, props }) { createRoot(el).render(<App {...props} />); },
    progress: { color: '#c2410c' },
});
