import { useEffect, useRef } from 'react';
import { Minus, Plus, Trash2, MapPin, ShoppingCart, PlayCircle } from 'lucide-react';
import KitBlock, { OldUnit } from '@/Components/Kits/KitBlock';
import { fmt, inclPrice, rateOf } from './posMath';

function LineRow({ line, calc, index, selected, onSelect, onQty, onDiscount, onRemove, onPrice, onOldUnit, maxDiscount, allowNegative, vatRate }) {
    const ref = useRef(null);
    const short = !allowNegative && line.qty > Number(line.available ?? line.on_hand ?? 0);
    const overDiscount = (line.discount_pct || 0) > maxDiscount;
    const costIncl = Number(line.cost || 0) > 0 ? inclPrice(line.cost, rateOf(line, vatRate)) : 0;
    const manualSet = !line.priced && line.unit_price > 0;
    const belowCost = manualSet && costIncl > 0 && inclPrice(line.unit_price, rateOf(line, vatRate)) < costIncl - 0.004;
    const needsAttention = short || (!line.priced && (!manualSet || belowCost));

    useEffect(() => { if (selected) ref.current?.scrollIntoView({ block: 'nearest' }); }, [selected]);

    return (
        <li ref={ref} onClick={() => onSelect(index)}
            className={`border-l-4 px-2.5 py-1.5 ${selected ? 'border-l-orange-500 bg-orange-50/60' : 'cursor-pointer border-l-transparent hover:bg-slate-50'} ${needsAttention ? 'bg-red-50/70' : (!line.priced ? 'bg-amber-50/70' : '')}`}>
            {/* One short row for every item, so a long sale stays in view. */}
            <div className="flex items-center gap-2">
                <div className="min-w-0 flex-1 leading-tight">
                    <div className="flex items-center gap-2">
                        <a href={route('inventory.parts.show', line.part_id)} target="_blank" rel="noreferrer"
                            className="truncate font-mono text-sm font-bold text-slate-900 hover:text-orange-600">{line.part_number}</a>
                        {!line.priced && <span className="shrink-0 rounded bg-amber-100 px-1.5 text-xs font-semibold text-amber-700">No list price</span>}
                    </div>
                    <div className="truncate text-xs text-slate-600" title={line.description}>{line.description}</div>
                </div>
                <div className="inline-flex shrink-0 items-center rounded-lg border border-slate-300 bg-white">
                    <button type="button" aria-label={`One less ${line.part_number}`} onClick={(e) => { e.stopPropagation(); onQty(index, Math.max(0.01, line.qty - 1)); }}
                        disabled={line.qty <= (line.by_measure ? 0.01 : 1)} className="flex h-9 w-8 items-center justify-center text-slate-600 hover:text-slate-900 disabled:opacity-30"><Minus className="h-4 w-4" /></button>
                    <input type="number" min="0.01" step={line.by_measure ? '0.01' : '1'} value={line.qty} aria-label={`Qty ${line.part_number}`}
                        onClick={(e) => e.stopPropagation()}
                        onChange={(e) => onQty(index, Number(e.target.value) || 0)}
                        className="h-9 min-h-0 w-10 border-0 bg-transparent px-0 text-center text-sm font-semibold tabular-nums [appearance:textfield] focus:bg-orange-50 [&::-webkit-inner-spin-button]:appearance-none" />
                    <button type="button" aria-label={`One more ${line.part_number}`} onClick={(e) => { e.stopPropagation(); onQty(index, line.qty + 1); }}
                        className="flex h-9 w-8 items-center justify-center text-slate-600 hover:text-slate-900"><Plus className="h-4 w-4" /></button>
                </div>
                <div className="w-20 shrink-0 text-right leading-tight">
                    <div className="text-sm font-bold tabular-nums text-slate-900">{fmt(calc.incl)}</div>
                    {calc.discount > 0 && <div className="text-xs tabular-nums text-emerald-700">−{fmt(inclPrice(calc.discount, rateOf(line, vatRate)))}</div>}
                </div>
                <button type="button" onClick={(e) => { e.stopPropagation(); onRemove(index); }} aria-label={`Remove ${line.part_number}`} title="Remove"
                    className="flex h-9 w-8 shrink-0 items-center justify-center rounded-lg text-slate-600 hover:bg-red-50 hover:text-red-600"><Trash2 className="h-4 w-4" /></button>
            </div>

            {/* Things to put right are always shown. */}
            {!line.priced && (
                <label className="mt-1 flex flex-wrap items-center gap-1.5 text-xs text-slate-600" onClick={(e) => e.stopPropagation()}>
                    <span className="font-medium">Selling price (incl.)</span>
                    <span className="text-slate-600">R</span>
                    <input type="number" min="0" step="0.01" autoFocus={manualSet ? undefined : true}
                        value={manualSet ? inclPrice(line.unit_price, rateOf(line, vatRate)) : ''} placeholder="0.00"
                        aria-label={`Selling price for ${line.part_number}`}
                        onChange={(e) => onPrice(index, e.target.value)}
                        className={`h-9 min-h-0 w-24 rounded border px-2 text-right text-sm tabular-nums ${belowCost ? 'border-red-400 bg-red-50' : 'border-amber-400 bg-white'}`} />
                    {costIncl > 0 && <span className="text-xs text-slate-600">cost {fmt(costIncl)}</span>}
                </label>
            )}
            {!line.priced && belowCost && <div className="text-xs font-medium text-red-600">Below cost — must be at least {fmt(costIncl)} incl.</div>}
            {!line.priced && !manualSet && <div className="text-xs font-medium text-amber-700">Enter a price to sell this part.</div>}
            {short && <div className="text-xs font-medium text-red-600">Only {fmt(line.available ?? line.on_hand).replace('.00', '')} available here.</div>}
            {line.deposit > 0 && <OldUnit amount={line.deposit * line.qty} checked={!!line.old_unit_in} onChange={(v) => onOldUnit(index, v)} />}
            {line.special && <div className="text-xs font-semibold text-green-800">{line.special}: was {fmt(inclPrice(line.was, rateOf(line, vatRate)))} each</div>}
            {line.priceChanged && <div className="text-xs font-medium text-amber-600">Price updated for this customer.</div>}

            {/* Details and discount: only for the item being worked on. */}
            {selected && (
                <div className="mt-1 flex items-center gap-x-3 text-xs text-slate-600">
                    <span className="shrink-0 tabular-nums">{fmt(inclPrice(line.unit_price, rateOf(line, vatRate)))} each</span>
                    {['auto', 'rule'].includes(line.price_source) && line.cost > 0 && <span className="truncate text-sky-700" title="Price worked out from the cost">Auto price from cost {fmt(inclPrice(line.cost, rateOf(line, vatRate)))}</span>}
                    {line.bin && <span className="inline-flex shrink-0 items-center gap-0.5"><MapPin className="h-3 w-3" />{line.bin}</span>}
                    <label className="ml-auto flex shrink-0 items-center gap-1 font-medium text-slate-700" onClick={(e) => e.stopPropagation()}>
                        Discount
                        <input type="number" min="0" max="100" step="0.5" value={line.discount_pct} aria-label={`Discount % ${line.part_number}`}
                            title={overDiscount ? `Above ${maxDiscount}% — a supervisor will approve at payment` : `Up to ${maxDiscount}% without approval`}
                            onChange={(e) => onDiscount(index, Math.min(100, Math.max(0, Number(e.target.value) || 0)))}
                            className={`h-8 min-h-0 w-16 rounded border px-1.5 text-right text-sm tabular-nums ${overDiscount ? 'border-amber-400 bg-amber-50' : 'border-slate-300'}`} />%
                    </label>
                </div>
            )}
        </li>
    );
}

export default function CartPanel({ kits = [], onEditKit, onRemoveKit, onKitOldUnit, onOldUnit, lines, calc, selected, onSelect, onQty, onDiscount, onRemove, onPrice, maxDiscount, allowNegative, vatRate, suspendedCount, onRecall }) {
    if (lines.length === 0 && kits.length === 0) {
        return (
            <div className="flex h-full flex-col items-center justify-center p-4 text-center text-slate-600">
                <ShoppingCart className="mb-3 h-10 w-10" />
                <p className="text-sm font-medium text-slate-600">No items yet</p>
                <p className="mt-1 text-xs">Scan a barcode, type a part number, or pick from the left.</p>
                {suspendedCount > 0 && (
                    <button onClick={onRecall} className="mt-4 inline-flex items-center gap-1.5 text-sm font-medium text-orange-600 hover:text-orange-700">
                        <PlayCircle className="h-4 w-4" /> Open a held sale ({suspendedCount}) <kbd className="ml-1 rounded border border-orange-200 px-1 font-mono text-xs">F9</kbd>
                    </button>
                )}
            </div>
        );
    }

    return (
        <ul className="h-full divide-y divide-slate-200 overflow-y-auto overscroll-contain" aria-label="Sale lines">
            {kits.map((k) => <KitBlock key={k.ref} kit={k} onEdit={() => onEditKit(k)} onRemove={() => onRemoveKit(k.ref)} onOldUnit={(v) => onKitOldUnit(k.ref, v)} />)}
            {lines.map((l, i) => (
                <LineRow key={l.part_id} line={l} calc={calc[i]} index={i} selected={selected === i} onSelect={onSelect}
                    onQty={onQty} onDiscount={onDiscount} onRemove={onRemove} onPrice={onPrice} onOldUnit={onOldUnit} maxDiscount={maxDiscount} allowNegative={allowNegative} vatRate={vatRate} />
            ))}
        </ul>
    );
}
