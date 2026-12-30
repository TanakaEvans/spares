import { usePage } from '@inertiajs/react';
import navConfig from '@/nav/system-admin';

/** Shared looks of the "My business" pages, so they read as one. */
export { navConfig };
export const crumbs = (...rest) => [{ label: 'My business', href: '/modules/system-admin' }, ...rest];
export const input = 'w-full min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-base outline-none focus-visible:border-orange-600 focus-visible:ring-2 focus-visible:ring-orange-200';
export const primary = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg bg-orange-700 px-5 text-base font-medium text-white hover:bg-orange-800 disabled:opacity-40';
export const quiet = 'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-base font-medium text-slate-800 hover:bg-slate-50 disabled:opacity-40';
export const card = 'rounded-xl border border-slate-200 bg-white p-5';
export const useErrors = () => usePage().props.errors ?? {};

export function Card({ title, children, className = '' }) {
    return <section className={`${card} ${className}`}>{title && <h2 className="mb-3 text-lg font-semibold text-slate-900">{title}</h2>}{children}</section>;
}
