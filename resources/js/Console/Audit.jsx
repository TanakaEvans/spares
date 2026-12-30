import { Link } from '@inertiajs/react';
import { Card, Layout, Table } from './kit';

export default function Audit({ logs }) {
    return (
        <Layout title="What we did"><Card>
            <Table head={['When', 'Who', 'What', 'Business', 'Why', 'New value']} rows={logs.data.map((l) => [l.when, l.by, l.event, l.business, l.reason, l.after && <code className="break-all text-sm">{JSON.stringify(l.after)}</code>])} />
            <div className="mt-4 flex gap-3">{logs.prev_page_url && <Link href={logs.prev_page_url} className="underline">Newer</Link>}{logs.next_page_url && <Link href={logs.next_page_url} className="underline">Older</Link>}</div>
        </Card></Layout>
    );
}
