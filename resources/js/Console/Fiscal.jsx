import { Link } from '@inertiajs/react';
import { Badge, Card, Layout, Table } from './kit';

export default function Fiscal({ shops }) {
    return (
        <Layout title="Fiscal receipts"><div className="space-y-4">
            <Card><p>Shops that are connected with their tax office. A shop goes from test to live with <strong>Exception › Rule</strong> on its own page, after the tax office has approved it. The owner then connects each branch once more.</p></Card>
            <Card title="Every shop, worst first"><Table empty="No shop is connected yet." head={['Business', 'State', 'Branches', 'Goes to', 'Last heard']} rows={shops.map((s) => [
                <Link href={route('businesses.show', s.id)} className="text-orange-800 underline">{s.name}</Link>,
                <Badge status={s.status} />,
                <ul className="space-y-1">{s.branches.map((b) => <li key={b.device}><strong>{b.branch}</strong>, device {b.device}, {b.live ? 'live' : 'test'}{b.starts_on ? `, from ${b.starts_on}` : ', not started'}{b.words && <span className="block text-red-800">{b.words}</span>}</li>)}</ul>,
                s.live ? <strong>Live</strong> : 'Test',
                <span className={s.late ? 'font-medium text-red-700' : ''}>{s.at ?? 'Never'}</span>,
            ])} /></Card>
        </div></Layout>
    );
}
