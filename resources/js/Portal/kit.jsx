import { useEffect, useState } from 'react';
import { Head, Link, router, usePage } from '@inertiajs/react';
import { ClipboardList, LogOut, Phone, Search, ShoppingBasket, Wallet } from 'lucide-react';
import { place } from '@/lib/local';

export { input, primary, quiet, Card, useErrors } from '@/Components/MyBusiness';
export const day = (d) => new Date(`${String(d).slice(0, 10)}T00:00:00`).toLocaleDateString(place(), { day: 'numeric', month: 'short', year: 'numeric' });
export const STOCK = { in: ['In stock', 'bg-green-100 text-green-900'], low: ['Low', 'bg-amber-100 text-amber-900'], order: ['We order it for you', 'bg-slate-200 text-slate-900'] };
export const STATUS = { to_confirm: ['We are looking at it', 'bg-amber-100 text-amber-900'], confirmed: ['Accepted, kept for you', 'bg-green-100 text-green-900'], coming: ['Accepted, some parts still to come', 'bg-blue-100 text-blue-900'], invoiced: ['Done', 'bg-slate-200 text-slate-900'], cancelled: ['Not going ahead', 'bg-red-100 text-red-900'] };
export const Tag = ({ of, is }) => { const [text, look] = of[is] ?? [is, 'bg-slate-200 text-slate-900']; return <span className={`inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-sm font-medium ${look}`}>{text}</span>; };

/** The basket stays on this computer, one for each person who logs in here: { part id: how many }. */
export function useBasket() {
    const { me } = usePage().props;
    const name = `portal.basket.${me?.id}`;
    const read = () => { try { return JSON.parse(localStorage.getItem(name)) ?? {}; } catch { return {}; } };
    const [basket, setBasket] = useState(read);
    useEffect(() => {
        const again = () => setBasket(read());
        window.addEventListener('basket', again); window.addEventListener('storage', again);
        return () => { window.removeEventListener('basket', again); window.removeEventListener('storage', again); };
    }, [name]);
    const save = (next) => { try { localStorage.setItem(name, JSON.stringify(next)); } catch { /* full or forbidden: it works while the page is open */ } setBasket(next); window.dispatchEvent(new Event('basket')); };
    return {
        basket, count: Object.keys(basket).length,
        put: (id, qty) => { const next = { ...basket }; if (qty > 0) next[id] = qty; else delete next[id]; save(next); },
        clear: () => save({}),
    };
}

const MENU = [['Parts', 'parts', Search], ['Basket', 'basket', ShoppingBasket], ['Orders', 'orders', ClipboardList], ['Account', 'account', Wallet]];

export function Layout({ title, page, children }) {
    const { shop, me, flash } = usePage().props;
    const { count } = useBasket();
    return (
        <div className="min-h-screen bg-slate-100 text-slate-900">
            <Head title={`${title} · ${shop.name}`} />
            <header className="bg-slate-900 text-white">
                <div className="mx-auto flex max-w-5xl flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3">
                    {shop.logo && <img src={shop.logo} alt="" className="h-10 w-10 rounded-lg object-cover" />}
                    <p className="min-w-0 flex-1 text-lg font-semibold">{shop.name}<span className="block text-sm font-normal text-slate-300">{me.customer} · {me.name}</span></p>
                    {shop.phone && <a href={`tel:${shop.phone.replace(/[^\d+]/g, '')}`} className="inline-flex min-h-11 items-center gap-2 text-base underline"><Phone className="h-5 w-5" />{shop.phone}</a>}
                    <button type="button" onClick={() => router.post(route('logout'))} className="inline-flex min-h-11 items-center gap-2 text-base underline"><LogOut className="h-5 w-5" />Log out</button>
                </div>
                <nav aria-label="Menu" className="mx-auto grid max-w-5xl grid-cols-4 px-2 sm:flex sm:px-4">
                    {MENU.map(([label, to, Icon]) => (
                        <Link key={to} href={route(to)} aria-current={page === to ? 'page' : undefined} className="flex min-h-12 flex-col items-center justify-center gap-x-2 rounded-t-lg px-2 py-1 text-base text-slate-200 hover:bg-slate-800 aria-[current=page]:bg-slate-100 aria-[current=page]:font-semibold aria-[current=page]:text-slate-900 sm:flex-row sm:px-5">
                            <Icon className="h-5 w-5" aria-hidden="true" /><span>{label}{to === 'basket' && count > 0 && ` (${count})`}</span>
                        </Link>
                    ))}
                </nav>
            </header>
            <main className="mx-auto max-w-5xl space-y-4 p-4">
                <h1 className="text-2xl font-semibold">{title}</h1>
                {flash?.success && <p role="status" className="rounded-xl border border-green-300 bg-green-50 p-4 text-base text-green-950">{flash.success}</p>}
                {flash?.error && <p role="alert" className="rounded-xl border border-red-300 bg-red-50 p-4 text-base text-red-900">{flash.error}</p>}
                {children}
            </main>
        </div>
    );
}

/** Pages before the login. */
export function Front({ title, children }) {
    const { shop } = usePage().props;
    return (
        <main className="min-h-screen bg-slate-100 p-4 text-slate-900 sm:pt-16">
            <Head title={`${title} · ${shop.name}`} />
            <div className="mx-auto max-w-md rounded-xl border border-slate-300 bg-white p-6">
                {shop.logo && <img src={shop.logo} alt="" className="mb-4 h-16 w-16 rounded-xl object-cover" />}
                <p className="text-base text-slate-800">{shop.name}</p>
                <h1 className="text-2xl font-semibold">{title}</h1>
                <div className="mt-4 space-y-4 text-base">{children}</div>
                {shop.phone && <p className="mt-6 border-t border-slate-200 pt-4 text-base text-slate-800">Need help? Call <a className="font-medium underline" href={`tel:${shop.phone.replace(/[^\d+]/g, '')}`}>{shop.phone}</a></p>}
            </div>
        </main>
    );
}

export function Pages({ of }) {
    if (of.last_page < 2) return null;
    return <div className="mt-3 flex items-center justify-between gap-3 text-base">{of.prev_page_url ? <Link href={of.prev_page_url} preserveScroll className="underline">Newer</Link> : <span />}<span>Page {of.current_page} of {of.last_page}</span>{of.next_page_url ? <Link href={of.next_page_url} preserveScroll className="underline">Older</Link> : <span />}</div>;
}
