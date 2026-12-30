import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import PageButtons from '@/Components/PageButtons';
import SearchInput from '@/Components/SearchInput';
import { matcher } from '@/lib/find';

/** From this many rows on, the box to search in them appears. */
const LONG = 11;
const PAGE = 25;

/**
 * Search as you type, and pages, for a list that is on the page as a whole (a list that comes from the
 * server in pages uses ListToolbar). Put it around a <table> or <ul>. The search looks at all rows, not
 * only this page. Other rows are only hidden: what was typed or ticked in them stays and is still sent.
 * `pages={false}` for a statement that is read as one piece. `rows` says what a row is when it is not
 * a table row or <li>.
 */
export default function FindRows({ children, placeholder = 'Search in this list', rows = 'tbody > tr, ul > li', pages = true, className = 'p-3' }) {
    const place = useRef(null);
    const [query, setQuery] = useState('');
    const [page, setPage] = useState(1);
    const [count, setCount] = useState({ all: 0, fit: 0 });

    const all = () => [...place.current.querySelectorAll(rows)].filter((r) => {
        const around = r.parentElement.closest('tbody > tr, li');
        return !(around && place.current.contains(around)) && !r.closest('[popover]');
    });

    // After every drawing: the rows can have changed.
    useLayoutEffect(() => {
        const found = all();
        const fits = query.trim() ? matcher(query) : () => true;
        const fit = found.filter((r) => fits(r.textContent));
        const last = Math.max(1, Math.ceil(fit.length / PAGE));
        const at = Math.min(page, last);
        const now = new Set(pages ? fit.slice((at - 1) * PAGE, at * PAGE) : fit);
        found.forEach((r) => r.toggleAttribute('data-away', !now.has(r)));
        if (at !== page) setPage(at);
        if (found.length !== count.all || fit.length !== count.fit) setCount({ all: found.length, fit: fit.length });
    });

    // A box that must be filled in on another page: go there, or the form would refuse without a word.
    useEffect(() => {
        const root = place.current;
        const missing = (e) => {
            const i = all().findIndex((r) => r.contains(e.target));
            if (i < 0 || !e.target.closest('[data-away]')) return;
            setQuery('');
            setPage(Math.floor(i / PAGE) + 1);
            setTimeout(() => e.target.reportValidity?.(), 50);
        };
        root.addEventListener('invalid', missing, true);
        return () => root.removeEventListener('invalid', missing, true);
    }, []);

    function turn(n) {
        setPage(n);
        const top = place.current.getBoundingClientRect().top;
        if (top < 0) place.current.parentElement.scrollIntoView({ block: 'start' });
    }

    return (
        <div className="scroll-mt-16">
            {(count.all >= LONG || query) && (
                <div className={`flex flex-wrap items-center gap-3 ${className}`}>
                    <SearchInput value={query} onSearch={(q) => { setQuery(q); setPage(1); }} delay={80} placeholder={placeholder} className="w-80 max-w-full" />
                    {query && <span role="status" className="text-sm text-slate-700">{count.fit === 0 ? 'Nothing found.' : `${count.fit} of ${count.all} found.`}</span>}
                </div>
            )}
            <div ref={place}>{children}</div>
            {pages && <PageButtons page={page} size={PAGE} total={count.fit} onPage={turn} />}
        </div>
    );
}
