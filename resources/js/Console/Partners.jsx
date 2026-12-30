import { Action, Card, Layout, Table } from './kit';

const fields = (p) => [{ name: 'name', label: 'Name', value: p?.name, required: true }, { name: 'code', label: 'Code in their link', value: p?.code, required: true }, { name: 'email', label: 'Email', type: 'email', value: p?.email }, { name: 'commission_pct', label: 'Commission (%)', type: 'number', value: p?.commission_pct ?? 20, required: true }, { name: 'active', label: 'Active', type: 'checkbox', value: p?.active ?? true }];
export default function Partners({ partners }) {
    return (
        <Layout title="Partners" actions={<Action primary label="New partner" url={route('partners.save')} fields={fields()} />}>
            <Card><Table head={['Name', 'Sign-up link', 'Commission', 'Shops', '']} rows={partners.map((p) => [p.name, <span className="break-all">{p.link}</span>, `${p.commission_pct}%`, p.shops, <Action label="Change" url={route('partners.save', p.id)} fields={fields(p)} />])} /></Card>
        </Layout>
    );
}
