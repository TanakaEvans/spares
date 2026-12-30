import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';

/**
 * "What to do next" on a saved document: one sentence and one big button, with
 * quieter choices beside it. `main` and each of `others` take
 * {label, href | onClick, icon?, external?, disabled?}. Pass null for steps the user may not do.
 */
export default function NextStep({ children, main, others = [], done = false }) {
    const rest = others.filter(Boolean);
    if (!children && !main && rest.length === 0) return null;

    return (
        <section aria-label="What to do next"
            className={`flex flex-wrap items-center gap-x-4 gap-y-3 rounded-xl border px-5 py-4 ${done ? 'border-green-200 bg-green-50' : 'border-orange-200 bg-orange-50'}`}>
            <p className="min-w-0 flex-1 basis-60 text-base text-slate-800">
                {!done && <strong className="font-semibold">Next: </strong>}{children}
            </p>
            <div className="flex flex-wrap gap-2">
                {rest.map((a) => <Action key={a.label} {...a} />)}
                {main && <Action {...main} primary />}
            </div>
        </section>
    );
}

function Action({ label, href, onClick, icon: Icon, external, disabled, primary }) {
    const cls = `inline-flex min-h-11 items-center gap-2 rounded-lg px-4 py-2 text-base font-semibold disabled:opacity-40 ${primary
        ? 'bg-orange-700 text-white hover:bg-orange-800'
        : 'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50'}`;
    const body = <>{Icon && <Icon className="h-5 w-5" />}{label}{primary && !Icon && <ArrowRight className="h-5 w-5" />}</>;

    if (!href) return <button type="button" onClick={onClick} disabled={disabled} className={cls}>{body}</button>;
    if (external) return <a href={href} target="_blank" rel="noreferrer" className={cls}>{body}</a>;
    return <Link href={href} className={cls}>{body}</Link>;
}
