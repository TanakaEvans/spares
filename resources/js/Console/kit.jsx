import { place } from '@/lib/local';
import { useState } from 'react';
import { Banknote, Briefcase, Flag, HeartPulse, History, House, LifeBuoy, Megaphone, Package, ReceiptText, Scale, Store, UserCheck, Users, Handshake } from 'lucide-react';
import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from '@/Components/ui/dialog';
import Select from '@/Components/Select';

/** Our own prices, with the sign from Rules and details. */
export const price = (n) => `${document.documentElement.dataset.price ?? ''} ${Number(n ?? 0).toLocaleString(place(), { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
export const input = 'mt-1 block w-full rounded-lg border border-slate-400 bg-white px-3 py-2 text-base text-slate-900';
export const STATUS = { trial: 'Trial', active: 'Active', late: 'Payment late', limited: 'Limited', paused: 'Paused', closed: 'Closed', private: 'No plan', open: 'Open', paid: 'Paid', overdue: 'Overdue', credited: 'Credited', ok: 'Green', warn: 'Amber', fail: 'Red', answered: 'Answered', waiting: 'Waiting', done: 'Done', refused: 'Refused', failed: 'Failed', working: 'Busy' };
const TONE = { active: 'g', paid: 'g', ok: 'g', done: 'g', answered: 'g', late: 'a', overdue: 'r', limited: 'r', paused: 'r', fail: 'r', failed: 'r', warn: 'a', trial: 'b', open: 'b', waiting: 'a' };
const COLOUR = { g: 'bg-green-100 text-green-900', a: 'bg-amber-100 text-amber-900', r: 'bg-red-100 text-red-900', b: 'bg-blue-100 text-blue-900' };

export function Badge({ status }) {
    return <span className={`inline-block whitespace-nowrap rounded-full px-2.5 py-0.5 text-sm font-medium ${COLOUR[TONE[status]] ?? 'bg-slate-200 text-slate-800'}`}>{STATUS[status] ?? status ?? 'Unknown'}</span>;
}

export const useMay = () => {
    const { me } = usePage().props;
    return (page) => me?.pages.includes(page) ?? false;
};

const MENU = [
    ['Today', 'today', House], ['Businesses', 'businesses.index', Store], ['Money', 'money.index', Banknote], ['Plans and add-ons', 'plans.index', Package], ['Rules', 'rules.index', Scale], ['Countries', 'countries.index', Flag], ['Help requests', 'help.index', LifeBuoy], ['Fiscal receipts', 'fiscal.index', ReceiptText], ['Health', 'health.index', HeartPulse],
];
const MORE = [['Two-person work', 'approvals.index', UserCheck], ['Announcements', 'announcements.index', Megaphone], ['Partners', 'partners.index', Handshake], ['Our staff', 'staff.index', Users], ['What we did', 'audit.index', History], ['My shops', 'partner.home', Briefcase]];

export function Layout({ title, back, actions, children }) {
    const { me, flash } = usePage().props;
    const may = useMay();
    const here = (window.location.pathname.split('/')[1] || 'today');
    const item = ([label, page, Icon]) => may(page) && (page !== 'partner.home' || me.role === 'partner') && (
        <Link key={page} href={route(page)} aria-current={here === page.split('.')[0] ? 'page' : undefined}
            className="flex min-h-10 items-center gap-3 rounded-lg px-3 text-base text-slate-200 hover:bg-slate-800 aria-[current=page]:bg-white aria-[current=page]:font-semibold aria-[current=page]:text-slate-900">
            <Icon className="h-5 w-5 shrink-0" aria-hidden="true" />{label}
        </Link>
    );
    return (
        <div className="min-h-screen bg-slate-100 md:flex">
            <Head title={title} />
            <aside className="shrink-0 bg-slate-900 p-3 md:sticky md:top-0 md:h-screen md:w-60 md:overflow-y-auto">
                <p className="px-3 py-2 text-lg font-bold text-white">SparesPro console</p>
                <nav aria-label="Menu" className="flex flex-wrap gap-0.5 md:block md:space-y-0.5">
                    {MENU.map(item)}
                    <div className="hidden border-t border-slate-700 md:my-2 md:block" />
                    {MORE.map(item)}
                </nav>
                <div className="mt-4 px-3 text-sm text-slate-300">{me?.name}<button type="button" onClick={() => router.post(route('logout'))} className="ml-3 underline">Sign out</button></div>
            </aside>
            <main className="min-w-0 flex-1 p-4 md:p-8">
                {back && <Link href={back.href} className="text-sm text-orange-800 underline">{back.label}</Link>}
                <div className="mb-5 flex flex-wrap items-center gap-3"><h1 className="mr-auto text-2xl font-semibold text-slate-900">{title}</h1>{actions}</div>
                {flash.success && <p role="status" className="mb-4 rounded-lg border border-green-300 bg-green-50 px-4 py-3 text-green-900">{flash.success}</p>}
                {flash.error && <p role="alert" className="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-red-900">{flash.error}</p>}
                {flash.link && <p role="status" className="mb-4 break-all rounded-lg border border-blue-300 bg-blue-50 px-4 py-3 text-blue-900">Send this one-time link to the person. It is shown only now:<br /><strong>{flash.link}</strong></p>}
                {flash.recovery_codes && <div role="status" className="mb-4 rounded-lg border border-amber-400 bg-amber-50 px-4 py-3 text-amber-950">Write these codes down and keep them safe. Each one signs you in once if you lose your phone. They are shown only now:<pre className="mt-2 text-base">{flash.recovery_codes.join('\n')}</pre></div>}
                {children}
            </main>
        </div>
    );
}

export function Card({ title, actions, children, className = '' }) {
    return (
        <section className={`rounded-xl border border-slate-200 bg-white p-5 ${className}`}>
            {(title || actions) && <div className="mb-3 flex flex-wrap items-center gap-2"><h2 className="mr-auto text-lg font-semibold text-slate-900">{title}</h2>{actions}</div>}
            {children}
        </section>
    );
}

export function Table({ head, rows, empty = 'Nothing here.' }) {
    if (!rows.length) return <p className="text-slate-600">{empty}</p>;
    return (
        <div className="overflow-x-auto">
            <table className="w-full text-left text-base">
                <thead><tr className="border-b border-slate-300 text-sm text-slate-600">{head.map((h, i) => <th key={i} className="px-2 py-2 font-medium">{h}</th>)}</tr></thead>
                <tbody>{rows.map((r, i) => <tr key={i} className="border-b border-slate-100 align-top">{r.map((c, j) => <td key={j} className="px-2 py-2">{c}</td>)}</tr>)}</tbody>
            </table>
        </div>
    );
}

export function Fields({ fields, data, setData, errors }) {
    return fields.map((f) => (
        <label key={f.name} className={f.type === 'checkbox' ? 'flex items-center gap-2 text-base text-slate-800' : 'block text-sm font-medium text-slate-800'}>
            {f.type === 'checkbox' && <input type="checkbox" checked={!!data[f.name]} onChange={(e) => setData(f.name, e.target.checked)} className="h-5 w-5 rounded border-slate-400 text-orange-700" />}
            {f.label}
            {f.type === 'select' ? (
                <Select value={data[f.name] ?? ''} required={f.required} onChange={(e) => setData(f.name, e.target.value)} className={input}>
                    <option value="">Choose…</option>{f.options.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                </Select>
            ) : f.type === 'textarea' ? <textarea rows={f.rows ?? 4} value={data[f.name] ?? ''} required={f.required} onChange={(e) => setData(f.name, e.target.value)} className={input} />
                : f.type !== 'checkbox' && <input type={f.type ?? 'text'} step={f.type === 'number' ? 'any' : undefined} value={data[f.name] ?? ''} required={f.required} onChange={(e) => setData(f.name, e.target.value)} className={input} />}
            {errors[f.name] && <span role="alert" className="block text-sm text-red-700">{errors[f.name]}</span>}
        </label>
    ));
}

/** A button that opens a small form. Everything that changes a customer asks why. */
export function Action({ label, title, text, url, fields = [], reason = true, danger = false, primary = false, fixed = {} }) {
    const [open, setOpen] = useState(false);
    const all = reason ? [...fields, { name: 'reason', label: 'Why?', required: true }] : fields;
    const start = Object.fromEntries(all.map((f) => [f.name, f.value ?? (f.type === 'checkbox' ? false : '')]));
    const { data, setData, post, processing, errors, reset, transform, clearErrors } = useForm(start);
    transform((d) => ({ ...d, ...fixed }));
    const other = Object.entries(errors).filter(([k]) => !all.some((f) => f.name === k));
    return (
        <>
            <button type="button" onClick={() => { reset(); clearErrors(); setOpen(true); }}
                className={`min-h-10 rounded-lg px-4 text-base font-medium ${primary ? 'bg-orange-700 text-white hover:bg-orange-800' : `border bg-white hover:bg-slate-50 ${danger ? 'border-red-300 text-red-800' : 'border-slate-300 text-slate-800'}`}`}>{label}</button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto">
                    <DialogHeader><DialogTitle>{title ?? label}</DialogTitle><DialogDescription className="text-base text-slate-700">{text}</DialogDescription></DialogHeader>
                    <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); post(url, { preserveScroll: true, onSuccess: () => setOpen(false) }); }}>
                        <Fields fields={all} data={data} setData={setData} errors={errors} />
                        {other.map(([k, m]) => <p key={k} role="alert" className="text-sm text-red-700">{m}</p>)}
                        <div className="flex justify-end gap-2 pt-2">
                            <button type="button" onClick={() => setOpen(false)} className="min-h-10 rounded-lg px-4 text-slate-700 hover:bg-slate-100">Cancel</button>
                            <button type="submit" disabled={processing} className={`min-h-10 rounded-lg px-4 font-semibold text-white disabled:opacity-50 ${danger ? 'bg-red-700' : 'bg-orange-700'}`}>{processing ? 'Busy…' : label}</button>
                        </div>
                    </form>
                </DialogContent>
            </Dialog>
        </>
    );
}

export function Front({ title, children }) {
    return <main className="grid min-h-screen place-items-center bg-slate-100 p-4"><Head title={title} /><div className="w-full max-w-md rounded-xl bg-white p-8"><p className="text-sm font-semibold text-slate-600">SparesPro console</p><h1 className="mb-4 mt-1 text-2xl font-semibold text-slate-900">{title}</h1>{children}</div></main>;
}
export const Submit = ({ processing, children }) => <button type="submit" disabled={processing} className="mt-5 min-h-11 w-full rounded-lg bg-orange-700 text-base font-semibold text-white hover:bg-orange-800 disabled:opacity-50">{children}</button>;
