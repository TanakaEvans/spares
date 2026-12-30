import { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import RecordDialog from '@/Components/RecordDialog';
import MoneyDisplay from '@/Components/MoneyDisplay';

/** The old unit came in. `deposit` is {id, amount, part_number, on_account} or null. */
export default function GiveDepositBack({ deposit, onClose }) {
    const { data, setData, post, processing, errors } = useForm({ mode: 'refund_cash' });
    useEffect(() => { if (deposit) setData('mode', deposit.on_account ? 'account' : 'refund_cash'); }, [deposit?.id]);
    if (!deposit) return null;
    return (
        <RecordDialog open onClose={onClose} title="The old unit is here" submitLabel="Give the deposit back" processing={processing}
            onSubmit={() => post(route('sales.exchange-deposits.give-back', deposit.id), { preserveScroll: true, onSuccess: onClose })}>
            <p className="text-slate-800">Give back <strong><MoneyDisplay amount={deposit.amount} /></strong> for <span className="font-mono">{deposit.part_number}</span>.</p>
            {deposit.on_account && ['account', 'refund_cash'].map((m) => (
                <label key={m} className="flex min-h-10 items-center gap-3 text-slate-800"><input type="radio" name="deposit-mode" checked={data.mode === m} onChange={() => setData('mode', m)} />{m === 'account' ? 'Take it off the customer’s account' : 'Give cash from the till'}</label>
            ))}
            {errors.deposit && <p role="alert" className="text-red-700">{errors.deposit}</p>}
        </RecordDialog>
    );
}
