import { Link } from '@inertiajs/react';
import { CheckCircle2, ChevronRight } from 'lucide-react';

/** Work that waits for this person, each line with the screen where it is done. */
export default function WaitingList({ items }) {
    return (
        <ul className="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">
            {items.map((w) => (
                <li key={w.route}>
                    {w.count > 0 ? (
                        <Link href={route(w.route, w.params ?? {})} className="flex min-h-14 items-center gap-4 px-5 py-3 text-base text-slate-900 hover:bg-orange-50">
                            <span className="min-w-10 rounded-lg bg-orange-100 px-2 py-1 text-center text-lg font-bold tabular-nums text-orange-800">{w.count}</span>
                            <span className="flex-1">{w.label}</span><ChevronRight className="h-5 w-5 text-slate-500" />
                        </Link>
                    ) : (
                        <span className="flex min-h-14 items-center gap-4 px-5 py-3 text-base text-slate-600">
                            <span className="flex min-w-10 justify-center"><CheckCircle2 className="h-6 w-6 text-green-700" /></span>{w.done}
                        </span>
                    )}
                </li>
            ))}
        </ul>
    );
}
