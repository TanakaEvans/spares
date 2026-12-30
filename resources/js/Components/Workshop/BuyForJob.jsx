import { useEffect, useState } from 'react';
import { useForm } from '@inertiajs/react';
import FormField from '@/Components/FormField';
import RecordDialog from '@/Components/RecordDialog';
import { VatOnly } from '@/lib/can';
import { money } from '@/Components/Pos/posMath';
import { input } from '@/Components/Workshop/kit';
import Select from '@/Components/Select';

/**
 * A part bought at a shop nearby for one job. `line` is a part that was asked
 * for already; without it, say what was bought: it need not be on any list.
 */
export default function BuyForJob({ open, job, line = null, onClose }) {
    const [help, setHelp] = useState(null);
    const { data, setData, post, processing, errors, clearErrors, transform } = useForm({});
    const set = (k) => (e) => setData((d) => ({ ...d, [k]: e.target.type === 'checkbox' ? e.target.checked : e.target.value }));

    useEffect(() => {
        if (!open) return;
        clearErrors();
        setData({ description: '', qty: line ? line.qty - line.kept : 1, supplier: '', total: '', with_vat: false, slip: '', paid_from: 'till', unit_price: line?.unit_price > 0 ? String(line.unit_price) : '' });
        window.axios.get(route('workshop.parts.buying', job.id)).then((r) => setHelp(r.data)).catch(() => setHelp({ suppliers: [], vat_rate: 0, markup: 0 }));
    }, [open]);

    const qty = Number(data.qty) || 0;
    const each = qty > 0 ? Number(data.total || 0) / (data.with_vat ? 1 + (help?.vat_rate ?? 0) / 100 : 1) / qty : 0;
    const offer = Math.round(each * (1 + (help?.markup ?? 0) / 100) * 100) / 100;
    const price = data.unit_price === '' ? offer : Number(data.unit_price);

    function save() {
        const known = help?.suppliers.find((s) => s.name.toLowerCase() === (data.supplier ?? '').trim().toLowerCase());
        transform((d) => ({ ...d, line_id: line?.id ?? null, supplier_id: known?.id ?? null, unit_price: d.unit_price === '' ? null : d.unit_price }));
        post(route('workshop.parts.bought', job.id), { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <RecordDialog open={open} onClose={onClose} title="Bought for this job" processing={processing} dirty={!!data.total} submitLabel="Save and put on the job" onSubmit={save}
            description="Stock, the supplier and the payment are written down for you.">
            {line ? <p className="text-base text-slate-900"><b className="font-semibold">{line.description}</b> for {job.job_number}</p> : (
                <FormField label="What did you buy?" htmlFor="b-what" required error={errors.description}>
                    <input id="b-what" autoFocus value={data.description ?? ''} onChange={set('description')} placeholder="For example: water pump, Polo 1.4" className={input} />
                </FormField>
            )}
            <div className="grid gap-4 sm:grid-cols-2">
                <FormField label="How many?" htmlFor="b-qty" required error={errors.qty}><input id="b-qty" type="number" min="0.01" step="0.01" value={data.qty ?? ''} onChange={set('qty')} className={input} /></FormField>
                <FormField label="Total on the slip" htmlFor="b-total" required error={errors.total}><input id="b-total" type="number" min="0.01" step="0.01" value={data.total ?? ''} onChange={set('total')} className={input} /></FormField>
                <FormField label="Where did you buy it?" htmlFor="b-from" required error={errors.supplier || errors.supplier_id}>
                    <input id="b-from" list="b-suppliers" value={data.supplier ?? ''} onChange={set('supplier')} autoComplete="off" className={input} />
                    <datalist id="b-suppliers">{help?.suppliers.map((s) => <option key={s.id} value={s.name} />)}</datalist>
                </FormField>
                <FormField label="Slip number" htmlFor="b-slip" error={errors.slip}><input id="b-slip" value={data.slip ?? ''} onChange={set('slip')} className={input} /></FormField>
            </div>
            <VatOnly><label className="flex items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={!!data.with_vat} onChange={set('with_vat')} className="h-5 w-5 rounded border-slate-400 text-orange-700" /> The slip shows VAT, so we can claim it back</label></VatOnly>
            <FormField label="How was it paid?" htmlFor="b-paid" required error={errors.paid_from}>
                <Select id="b-paid" value={data.paid_from ?? 'till'} onChange={set('paid_from')} className={input}>
                    <option value="till">Cash from the till</option>
                    <option value="bank">Bank card or transfer</option>
                    <option value="later">Not yet: we pay the supplier later</option>
                </Select>
            </FormField>
            <FormField label={<>The customer pays for one<VatOnly>, before VAT</VatOnly></>} htmlFor="b-price" error={errors.unit_price}>
                <input id="b-price" type="number" min="0" step="0.01" value={data.unit_price ?? ''} onChange={set('unit_price')} placeholder={offer > 0 && !help.by_rule ? offer.toFixed(2) : ''} className={input} />
                {offer > 0 && data.unit_price === '' && help.by_rule && <p className="mt-1 text-sm text-slate-700">Empty means: your price rules decide.</p>}
                {offer > 0 && data.unit_price === '' && !help.by_rule && <p className="mt-1 text-sm text-slate-700">Empty means {money(offer)}: what it cost plus {help.markup}%.</p>}
                {each > 0 && price < each && <p className="mt-1 text-sm font-medium text-red-800">This is less than it cost you ({money(each)}).</p>}
            </FormField>
        </RecordDialog>
    );
}
