import { Boxes, Pencil, Trash2 } from 'lucide-react';
import { fmt, qtyFmt } from '@/Components/Pos/posMath';
import { kitTotal } from './kits';

/** One kit on a sale, a quote or an order: its name and price, with its parts under it. */
export default function KitBlock({ kit, onEdit, onRemove, onOldUnit }) {
    const { work } = kit;
    return (
        <li className="border-l-4 border-l-sky-600 bg-white px-2.5 py-1.5">
            <div className="flex items-center gap-2">
                <Boxes className="h-4 w-4 shrink-0 text-sky-700" />
                <span className="min-w-0 flex-1 truncate font-semibold text-slate-900">{Number(work.qty) !== 1 && `${qtyFmt(work.qty)} × `}{work.called}</span>
                <span className="shrink-0 text-sm font-bold tabular-nums text-slate-900">{fmt(kitTotal(kit))}</span>
                <button type="button" onClick={onEdit} aria-label={`Change ${work.name}`} title="Change" className="flex h-9 w-8 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100"><Pencil className="h-4 w-4" /></button>
                <button type="button" onClick={onRemove} aria-label={`Remove ${work.name}`} title="Remove" className="flex h-9 w-8 items-center justify-center rounded-lg text-slate-600 hover:bg-red-50 hover:text-red-700"><Trash2 className="h-4 w-4" /></button>
            </div>
            <ul className="ml-6 text-xs text-slate-700">
                {work.lines.filter((l) => !l.off && l.part_id).map((l) => (
                    <li key={l.line_id} className={`truncate ${l.available < l.qty ? 'font-medium text-red-700' : ''}`}>
                        {qtyFmt(l.qty)} × <span className="font-mono">{l.part_number}</span> {l.description}{l.available < l.qty && ` · only ${qtyFmt(l.available)} here`}
                    </li>
                ))}
            </ul>
            {work.problem && <p className="ml-6 text-xs font-medium text-red-700">{work.problem}</p>}
            {onOldUnit && work.deposit > 0 && <OldUnit amount={work.deposit} checked={!!kit.old_unit_in} onChange={onOldUnit} />}
        </li>
    );
}

/** Exchange deposit: held until the customer brings the old battery, starter… */
export function OldUnit({ amount, checked, onChange }) {
    return (
        <label className="mt-1 flex items-center gap-2 text-xs text-slate-800" onClick={(e) => e.stopPropagation()}>
            <input type="checkbox" checked={checked} onChange={(e) => onChange(e.target.checked)} />
            <span>{checked ? 'Old unit is here: no deposit' : <>Deposit {fmt(amount)} until the old unit comes in. Tick when it is here.</>}</span>
        </label>
    );
}
