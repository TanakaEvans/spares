import { place } from '@/lib/local';

/** Which numbers to show: the first, the last and those around where we are. */
const numbers = (page, pages) => {
    const near = [...new Set([1, page - 1, page, page + 1, pages])].filter((n) => n >= 1 && n <= pages).sort((a, b) => a - b);
    return near.flatMap((n, i) => (i && n - near[i - 1] > 1 ? [`gap-${n}`, n] : [n]));
};

/** Page buttons for a list that is in the browser as a whole. `page` counts from 1. */
export default function PageButtons({ page, size, total, onPage, className = '' }) {
    const pages = Math.ceil(total / size);
    if (pages <= 1) return null;
    const button = 'inline-flex min-h-10 min-w-10 items-center justify-center rounded-lg border px-3 text-sm disabled:cursor-not-allowed disabled:opacity-50';
    const plain = `${button} border-slate-300 bg-white text-slate-800 hover:bg-slate-100`;
    const say = (n) => n.toLocaleString(place());

    return (
        <nav aria-label="Pages" className={`flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 px-4 py-3 text-sm text-slate-700 ${className}`}>
            <span className="tabular-nums">Showing {say((page - 1) * size + 1)}–{say(Math.min(page * size, total))} of {say(total)}</span>
            <span className="flex flex-wrap items-center gap-1">
                <button type="button" disabled={page === 1} onClick={() => onPage(page - 1)} className={plain}>Previous</button>
                {numbers(page, pages).map((n) => (typeof n === 'string'
                    ? <span key={n} className="px-1">…</span>
                    : <button key={n} type="button" aria-label={`Page ${n}`} aria-current={n === page ? 'page' : undefined} onClick={() => onPage(n)} className={n === page ? `${button} border-orange-700 bg-orange-700 font-medium text-white` : plain}>{say(n)}</button>))}
                <button type="button" disabled={page === pages} onClick={() => onPage(page + 1)} className={plain}>Next</button>
            </span>
        </nav>
    );
}
