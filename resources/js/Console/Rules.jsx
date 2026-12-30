import { useForm } from '@inertiajs/react';
import { Card, Fields, Layout } from './kit';

export default function Rules({ rules, server, details }) {
    const start = (list) => Object.fromEntries(list.map((r) => [r.key, r.type === 'bool' ? r.value === '1' : r.value ?? '']));
    const { data, setData, post, processing, errors } = useForm({ rules: start(rules), server: start(server), details: start(details), reason: '' });
    const field = (r) => ({ name: r.key, label: r.label, type: { int: 'number', bool: 'checkbox', text: 'textarea', money: 'number', percent: 'number', decimal: 'number' }[r.type] ?? 'text', rows: 8 });
    const set = (group) => (k, v) => setData(group, { ...data[group], [k]: v });
    return (
        <Layout title="Rules">
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); post(route('rules.save'), { preserveScroll: true, onSuccess: () => setData('reason', '') }); }}>
                <Card title="Rules for all shops"><p className="mb-3 text-slate-600">A plan or one business can have its own value (Exception on the business page).</p><div className="grid gap-3 md:grid-cols-2"><Fields fields={rules.map(field)} data={data.rules} setData={set('rules')} errors={errors} /></div></Card>
                <Card title="Settings of the shops that are ours"><p className="mb-3 text-slate-600">Shops on our server do not see the first group and cannot change it. The others are limits: a shop may be stricter, never looser. A change shows in the shops within a minute.</p><div className="grid gap-3 md:grid-cols-2"><Fields fields={server.map(field)} data={data.server} setData={set('server')} errors={errors} /></div></Card>
                <Card title="Our own details"><p className="mb-3 text-slate-600">Printed on our invoices and shown on the public site. Have a lawyer write the terms and the privacy notice before opening sign-up.</p><div className="space-y-3"><Fields fields={details.map(field)} data={data.details} setData={set('details')} errors={errors} /></div></Card>
                <Card><Fields fields={[{ name: 'reason', label: 'Why this change?', required: true }]} data={data} setData={setData} errors={errors} />{errors.v && <p role="alert" className="text-red-700">{errors.v}</p>}<button disabled={processing} className="mt-3 min-h-11 rounded-lg bg-orange-700 px-6 font-medium text-white">Save</button></Card>
            </form>
        </Layout>
    );
}
