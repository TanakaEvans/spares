import { place } from '@/lib/local';
import navConfig from '@/nav/workshop';

/** Shared looks of the Workshop pages. */
export { navConfig };
export { input, primary, quiet, card, Card, useErrors } from '@/Components/MyBusiness';
export { Field, Pills, day } from '@/Components/MoneyPages';
export const crumbs = (...rest) => [{ label: 'Workshop', href: '/modules/workshop' }, ...rest];
export const km = (n) => (n === null || n === undefined ? '—' : `${Number(n).toLocaleString(place())} km`);
export const link = 'font-medium text-orange-800 underline underline-offset-2';

/** A coloured line of words above the work: something to know or to answer. */
export function Notice({ tone = 'amber', children, actions }) {
    const look = { amber: 'border-amber-300 bg-amber-50 text-amber-950', red: 'border-red-300 bg-red-50 text-red-900', green: 'border-green-300 bg-green-50 text-green-900', sky: 'border-sky-300 bg-sky-50 text-sky-950' }[tone];
    return (
        <div className={`flex flex-wrap items-center gap-x-4 gap-y-3 rounded-xl border px-5 py-3 text-base ${look}`}>
            <div className="min-w-0 flex-1 basis-60">{children}</div>
            {actions && <div className="flex flex-wrap gap-2">{actions}</div>}
        </div>
    );
}
