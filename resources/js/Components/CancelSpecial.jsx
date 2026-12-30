import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import RecordDialog from '@/Components/RecordDialog';
import MoneyDisplay from '@/Components/MoneyDisplay';

/** The customer does not want the ordered part any more. `special` is {id, deposit, deposit_state} or null. */
export default function CancelSpecial({ special, onClose }) {
    const [back, setBack] = useState(true);
    const form = useForm({});
    if (!special) return null;
    const held = special.deposit_state === 'held';
    form.transform(() => ({ give_back: back }));
    return (
        <RecordDialog open onClose={onClose} title="Cancel this order?" submitLabel="Cancel the order" processing={form.processing}
            onSubmit={() => form.post(route('sales.special-orders.cancel', special.id), { preserveScroll: true, onSuccess: onClose })}>
            <p className="text-slate-800">The parts become ordinary stock. What is already ordered from the supplier still comes.</p>
            {held && [[true, 'Give the deposit back'], [false, 'Keep the deposit']].map(([v, text]) => (
                <label key={text} className="flex min-h-10 items-center gap-3 text-slate-800"><input type="radio" name="give-back" checked={back === v} onChange={() => setBack(v)} />{text} (<MoneyDisplay amount={special.deposit} />)</label>
            ))}
            {form.errors.special && <p role="alert" className="text-red-700">{form.errors.special}</p>}
        </RecordDialog>
    );
}
