/**
 * KPI strip for list screens: a row of compact stat chips above the table.
 * items: [{ label, value, hint?, tone?: 'slate'|'amber'|'emerald'|'red', icon? }]
 */
const TONES = {
    slate: 'border-slate-200 bg-white text-slate-900',
    amber: 'border-amber-200 bg-amber-50 text-amber-900',
    emerald: 'border-emerald-200 bg-emerald-50 text-emerald-900',
    red: 'border-red-200 bg-red-50 text-red-900',
    orange: 'border-orange-200 bg-orange-50 text-orange-900',
};

export default function StatChips({ items }) {
    return (
        <div className="flex flex-wrap gap-3">
            {items.map((item, i) => (
                <div key={i} className={`flex items-center gap-3 rounded-xl border px-4 py-3 shadow-sm ${TONES[item.tone ?? 'slate']}`}>
                    {item.icon && <item.icon className="h-5 w-5" />}
                    <div>
                        <div className="text-sm font-medium">{item.label}</div>
                        <div className="font-heading text-xl font-semibold tabular-nums leading-tight">{item.value}</div>
                    </div>
                    {item.hint && <div className="max-w-[11rem] text-xs">{item.hint}</div>}
                </div>
            ))}
        </div>
    );
}
