import './bootstrap';
import '../css/app.css';

import { createInertiaApp } from '@inertiajs/react'
import { createRoot } from 'react-dom/client'
import { route as ziggyRoute } from 'ziggy-js';

// Make route function available globally
window.route = (name, params, absolute) => {
  return ziggyRoute(name, params, absolute, window.Ziggy);
};

// The window title carries the business name captured under System Admin › Company.
const brand = () => {
  try {
    const el = document.getElementById('app');
    const company = el ? JSON.parse(el.dataset.page).props.company : null;
    return company?.trading_name || company?.name || 'SparesPro';
  } catch { return 'SparesPro'; }
};

const pages = import.meta.glob('./Pages/**/*.jsx');

// After an update the files of the old version are gone: open the page anew, once.
window.addEventListener('vite:preloadError', (e) => {
  const last = Number(sessionStorage.getItem('fresh-page') ?? 0);
  if (Date.now() - last < 10000) return;
  e.preventDefault();
  sessionStorage.setItem('fresh-page', String(Date.now()));
  window.location.reload();
});

createInertiaApp({
  title: (title) => `${title} - ${brand()}`,
  // Every page is a file of its own: a slow line fetches only what is opened.
  resolve: (name) => pages[`./Pages/${name}.jsx`](),
  setup({ el, App, props }) {
    createRoot(el).render(<App {...props} />)
  },
  progress: {
    color: '#c2410c',
    delay: 250,
    includeCSS: true,
    showSpinner: true,
  },
})
