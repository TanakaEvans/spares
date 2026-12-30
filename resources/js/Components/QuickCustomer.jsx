import { useState } from 'react';
import FormField from '@/Components/FormField';

/** Name and phone is enough to add a customer from the till or a job. Calls onAdded(customer). */
export default function QuickCustomer({ initial = '', onAdded, onCancel }) {
    const isPhone = /^[\d+\s]+$/.test(initial.trim());
    const [name, setName] = useState(isPhone ? '' : initial);
    const [phone, setPhone] = useState(isPhone ? initial.trim() : '');
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const input = 'w-full rounded-lg border border-slate-300 px-3 py-2 text-sm';

    async function save() {
        if (!name.trim() || saving) return;
        setSaving(true); setErrors({});
        try {
            const res = await window.axios.post(route('customers.store'), {
                type: 'individual', name: name.trim(), phone: phone.trim() || null, payment_terms_days: 0, credit_limit: 0,
            });
            onAdded(res.data.customer);
        } catch (e) {
            const list = e.response?.data?.errors ?? {};
            setErrors(Object.keys(list).length ? Object.fromEntries(Object.entries(list).map(([k, v]) => [k, v[0]])) : { name: 'Could not save. Try again.' });
        } finally { setSaving(false); }
    }

    // A <div>, not a <form>: this sits inside other forms.
    const onKey = (e) => {
        if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); save(); }
        if (e.key === 'Escape') { e.stopPropagation(); onCancel(); }
    };

    return (
        <div className="space-y-3 p-2" onKeyDown={onKey}>
            <p className="font-semibold text-slate-800">New customer</p>
            <FormField label="Name" htmlFor="qc-name" required error={errors.name}>
                <input id="qc-name" autoFocus value={name} onChange={(e) => setName(e.target.value)} className={input} />
            </FormField>
            <FormField label="Phone" htmlFor="qc-phone" error={errors.phone}>
                <input id="qc-phone" type="tel" value={phone} onChange={(e) => setPhone(e.target.value)} className={input} />
            </FormField>
            <div className="flex justify-end gap-2">
                <button type="button" onClick={onCancel} className="rounded-lg px-3 py-2 text-sm font-medium text-slate-600 hover:bg-slate-100">Back</button>
                <button type="button" onClick={save} disabled={!name.trim() || saving}
                    className="rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40">
                    {saving ? 'Saving…' : 'Save customer'}
                </button>
            </div>
        </div>
    );
}
