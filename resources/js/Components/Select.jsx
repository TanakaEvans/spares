import { Children, Fragment, isValidElement, useEffect, useId, useLayoutEffect, useMemo, useRef, useState } from 'react';
import { Check, Search } from 'lucide-react';
import { matcher } from '@/lib/find';

const SHOWN = 200;
const canFloat = typeof HTMLElement !== 'undefined' && 'showPopover' in HTMLElement.prototype;

const words = (node) => Children.toArray(node).map((n) => (isValidElement(n) ? words(n.props.children) : String(n))).join('');

/** The <option>s inside, also those in an <optgroup>, a list or a fragment. */
function read(children, group = null) {
    return Children.toArray(children).flatMap((o) => {
        if (!isValidElement(o)) return [];
        if (o.type === Fragment) return read(o.props.children, group);
        if (o.type === 'optgroup') return read(o.props.children, o.props.label);
        const label = words(o.props.children);
        return [{ value: String(o.props.value ?? label), label, disabled: !!o.props.disabled, group }];
    });
}

/**
 * Every drop-down of the program. Written like a plain <select> with <option>s, and it answers the same:
 * onChange gets { target: { value } }. It opens with a box to type in, however long the list is.
 * Only a very old browser gets its own simple list.
 */
export default function Select({ children, ...props }) {
    const options = useMemo(() => read(children), [children]);
    if (!canFloat || props.multiple || props.size) return <select {...props}>{children}</select>;
    return <SearchSelect {...props} options={options} />;
}

function SearchSelect({ options, value, onChange, disabled, required, name, id, className, style, title, autoFocus, 'aria-label': label, 'aria-invalid': invalid }) {
    const own = useId();
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [at, setAt] = useState(0);
    const button = useRef(null);
    const panel = useRef(null);
    const box = useRef(null);

    const now = String(value ?? '');
    const chosen = options.find((o) => o.value === now) ?? options.find((o) => !o.disabled);
    const found = useMemo(() => {
        if (!query.trim()) return options;
        const fits = matcher(query);
        const start = query.trim().toLowerCase();
        const hits = options.filter((o) => o.value !== '' && fits(`${o.label} ${o.group ?? ''}`));
        return [...hits.filter((o) => o.label.trim().toLowerCase().startsWith(start)), ...hits.filter((o) => !o.label.trim().toLowerCase().startsWith(start))];
    }, [options, query]);
    const shown = found.slice(0, SHOWN);

    function show(first = '') {
        if (disabled) return;
        setQuery(first);
        setAt(first ? 0 : Math.max(0, options.findIndex((o) => o.value === now)));
        setOpen(true);
    }
    function close(back = true) {
        setOpen(false);
        if (back) button.current?.focus();
    }
    function choose(o) {
        if (!o || o.disabled) return;
        close();
        if (o.value !== now) {
            const target = { value: o.value, name, id };
            onChange?.({ target, currentTarget: target });
        }
    }

    // The list floats above everything (a dialog or a table would cut it off) and stays at its box.
    useLayoutEffect(() => {
        if (!open) return undefined;
        const p = panel.current;
        const place = () => {
            const r = button.current.getBoundingClientRect();
            const high = window.visualViewport?.height ?? window.innerHeight;
            const width = Math.min(Math.max(r.width, 288), window.innerWidth - 16);
            const below = high - r.bottom - 12;
            const up = below < 260 && r.top > below;
            p.style.width = `${width}px`;
            p.style.left = `${Math.max(8, Math.min(r.left, window.innerWidth - width - 8))}px`;
            p.style.maxHeight = `${Math.max(180, Math.min(400, up ? r.top - 12 : below))}px`;
            p.style.top = up ? 'auto' : `${r.bottom + 4}px`;
            p.style.bottom = up ? `${window.innerHeight - r.top + 4}px` : 'auto';
        };
        p.showPopover();
        place();
        box.current.focus({ preventScroll: true });
        const moved = (e) => { if (!p.contains(e.target)) place(); };
        const outside = (e) => {
            if (p.contains(e.target) || button.current.contains(e.target)) return;
            setOpen(false);
            const dialog = button.current.closest('[role="dialog"]');
            if (dialog && !dialog.contains(e.target)) e.stopPropagation(); // the first click closes the list, not the window behind it
        };
        const escape = (e) => { if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); close(); } };
        window.addEventListener('scroll', moved, true);
        window.addEventListener('resize', place);
        window.visualViewport?.addEventListener('resize', place);
        window.addEventListener('pointerdown', outside, true);
        window.addEventListener('keydown', escape, true);
        return () => {
            window.removeEventListener('scroll', moved, true);
            window.removeEventListener('resize', place);
            window.visualViewport?.removeEventListener('resize', place);
            window.removeEventListener('pointerdown', outside, true);
            window.removeEventListener('keydown', escape, true);
        };
    }, [open]);

    useEffect(() => { if (open) panel.current?.querySelector('[data-at]')?.scrollIntoView({ block: 'nearest' }); }, [open, at, query]);

    function keys(e) {
        e.stopPropagation(); // the keys of the page behind are not meant
        const go = { ArrowDown: at + 1, ArrowUp: at - 1, PageDown: at + 8, PageUp: at - 8 }[e.key];
        if (go !== undefined) { e.preventDefault(); setAt(Math.max(0, Math.min(shown.length - 1, go))); }
        if (e.key === 'Enter') { e.preventDefault(); choose(shown[at]); }
        if (e.key === 'Tab') close();
    }

    return (
        <>
            <button ref={button} type="button" id={id} role="combobox" data-select="" aria-haspopup="listbox" aria-expanded={open} aria-controls={open ? `${own}-list` : undefined}
                aria-label={label ? `${label}: ${chosen?.label ?? ''}` : undefined} aria-invalid={invalid} disabled={disabled} className={className} style={style} title={title} autoFocus={autoFocus}
                onClick={(e) => { e.stopPropagation(); if (open) close(); else show(); }}
                onKeyDown={(e) => {
                    if (['ArrowDown', 'ArrowUp'].includes(e.key)) { e.preventDefault(); show(); }
                    else if (e.key.length === 1 && e.key !== ' ' && !e.ctrlKey && !e.metaKey && !e.altKey) { e.preventDefault(); e.stopPropagation(); show(e.key); }
                }}>
                {chosen?.label.trim() || '\u00a0'}
            </button>
            {required && !disabled && (
                <span className="absolute">
                    <select required tabIndex={-1} aria-hidden="true" value={now} onChange={() => {}} onFocus={() => button.current?.focus()} className="pointer-events-none !h-px !min-h-0 !w-px !border-0 !p-0 opacity-0">
                        <option value="" />{now !== '' && <option value={now} />}
                    </select>
                </span>
            )}
            {open && (
                <div ref={panel} popover="manual" onClick={(e) => { e.preventDefault(); e.stopPropagation(); }} style={{ position: 'fixed', margin: 0, inset: 'auto' }}
                    className="flex-col overflow-hidden whitespace-normal rounded-xl border border-slate-300 bg-white p-0 text-left text-base font-normal normal-case text-slate-900 shadow-xl [&:popover-open]:flex">
                    <div className="relative shrink-0 border-b border-slate-200 p-2">
                        <Search className="pointer-events-none absolute left-5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-600" />
                        <input ref={box} type="text" value={query} onChange={(e) => { setQuery(e.target.value); setAt(0); }} onKeyDown={keys} placeholder="Type to search" autoComplete="off"
                            role="searchbox" aria-label="Search this list" aria-controls={`${own}-list`} aria-activedescendant={shown[at] ? `${own}-${at}` : undefined}
                            className="w-full rounded-lg border border-slate-300 pl-9 pr-3 text-base" />
                    </div>
                    <ul id={`${own}-list`} role="listbox" className="min-h-0 flex-1 overflow-y-auto overscroll-contain py-1">
                        {shown.map((o, i) => (
                            <Fragment key={`${o.value}-${i}`}>
                                {o.group && !query && o.group !== shown[i - 1]?.group && <li role="presentation" className="px-3 pb-1 pt-2 text-sm font-semibold text-slate-600">{o.group}</li>}
                                <li id={`${own}-${i}`} role="option" aria-selected={o.value === now} aria-disabled={o.disabled || undefined} data-at={i === at ? '' : undefined}
                                    onMouseMove={() => i !== at && setAt(i)} onClick={() => choose(o)}
                                    className={`flex min-h-10 items-center justify-between gap-2 whitespace-pre-wrap px-3 py-2 ${o.disabled ? 'cursor-not-allowed text-slate-500' : 'cursor-pointer'} ${i === at ? 'bg-orange-100' : ''} ${o.value === now ? 'font-medium' : ''}`}>
                                    <span className="min-w-0 break-words">{o.label || '\u00a0'}</span>{o.value === now && <Check className="h-4 w-4 shrink-0 text-orange-700" />}
                                </li>
                            </Fragment>
                        ))}
                        {found.length === 0 && <li className="px-3 py-3 text-slate-600">Nothing here with “{query}”.</li>}
                        {found.length > SHOWN && <li className="px-3 py-2 text-sm text-slate-600">{found.length - SHOWN} more. Type to find them.</li>}
                    </ul>
                </div>
            )}
        </>
    );
}
