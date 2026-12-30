import { Link, router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { crumbs, navConfig, primary, quiet } from '@/Components/MyBusiness';
import { useCan } from '@/lib/can';

export default function Setup({ steps }) {
    const { can } = useCan();
    const next = steps.find((s) => !s.done && !s.later);
    const later = (s, on) => router.post(route('my-business.setup.later'), { key: s.key, later: on }, { preserveScroll: true });
    return (
        <ModuleLayout navConfig={navConfig} title="First steps" breadcrumbs={crumbs({ label: 'First steps' })}>
            <div className="max-w-3xl space-y-5">
                {!next && <p className="rounded-xl border border-green-200 bg-green-50 p-5 text-lg font-semibold text-green-900">You are ready to trade.{can('sales.pos') && <> <Link href={route('sales.pos')} className="underline">Open the till</Link></>}</p>}
                <ol className="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">{steps.map((s, i) => (
                    <li key={s.key} className={`flex flex-wrap items-center gap-4 p-5 ${s === next ? 'bg-orange-50' : ''}`}>
                        <span className={`flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-base font-bold ${s.done ? 'bg-green-700 text-white' : 'bg-slate-200 text-slate-800'}`}>{s.done ? <Check className="h-5 w-5" aria-label="Done" /> : i + 1}</span>
                        <span className="min-w-0 flex-1 basis-60"><strong className="block text-lg">{s.label}</strong><span className="text-base text-slate-600">{s.later ? 'Left for later.' : s.why}</span></span>
                        {!s.done && <button type="button" onClick={() => later(s, !s.later)} className={quiet}>{s.later ? 'Do it now' : 'Later'}</button>}
                        {can(s.route) && !s.later && <Link href={route(s.route)} className={s === next ? primary : quiet}>{s.done ? 'Look again' : 'Start'}</Link>}
                    </li>
                ))}</ol>
            </div>
        </ModuleLayout>
    );
}
