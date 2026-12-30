import { Badge, Card, Layout, Table, price } from './kit';

export default function PartnerHome({ partner, shops, months }) {
    return (
        <Layout title={partner.name}><div className="space-y-4">
            <Card title="Your sign-up link"><p className="break-all text-lg">{partner.link}</p><p className="text-slate-600">Shops that start with this link are yours. You earn {partner.commission_pct}% of what they pay, before VAT.</p></Card>
            <Card title="Your shops"><Table head={['Shop', 'Plan', 'Status', 'Since']} rows={shops.map((s) => [s.name, s.plan, <Badge status={s.status} />, s.since])} /></Card>
            <Card title="What you earned"><Table head={['Month', 'Paid by your shops', 'Your part']} rows={Object.entries(months).map(([m, v]) => [m, price(v.paid), price(v.commission)])} /></Card>
        </div></Layout>
    );
}
