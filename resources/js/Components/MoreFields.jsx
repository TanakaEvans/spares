import { useEffect, useState } from 'react';
import { ChevronDown } from 'lucide-react';

/**
 * Folds the fields people rarely fill in. Opens by itself when one of them
 * (`fields`) has a problem, so a mistake is never hidden. `open`: they are filled in already.
 */
export default function MoreFields({ label = 'More details', hint, errors = {}, fields = [], open: start = false, children }) {
    const wrong = fields.some((f) => errors[f]);
    const [open, setOpen] = useState(wrong || start);
    useEffect(() => { if (wrong) setOpen(true); }, [wrong]);

    return (
        <div className="rounded-xl border border-slate-200 bg-white">
            <button type="button" onClick={() => setOpen((o) => !o)} aria-expanded={open}
                className="flex min-h-12 w-full items-center gap-2 rounded-xl px-6 py-3 text-left hover:bg-slate-50">
                <span className="font-semibold text-slate-800">{label}</span>
                {hint && <span className="text-sm text-slate-600">{hint}</span>}
                <ChevronDown className={`ml-auto h-5 w-5 shrink-0 text-slate-600 transition-transform ${open ? 'rotate-180' : ''}`} />
            </button>
            {open && <div className="space-y-4 border-t border-slate-100 p-6">{children}</div>}
        </div>
    );
}
