import { Link } from '@inertiajs/react';
import { Action, Badge, Card, Layout } from './kit';

export default function Help({ requests }) {
    return (
        <Layout title="Help requests"><div className="space-y-3">
            {requests.length === 0 && <Card>Nobody needs help.</Card>}
            {requests.map((r) => (
                <Card key={r.id} title={<Link href={route('businesses.show', r.business_id)} className="text-orange-800 underline">{r.business}</Link>} actions={<><Badge status={r.status} />{r.status === 'open' && <Action primary label="Answer" url={route('help.answer', r.id)} reason={false} text={r.message} fields={[{ name: 'answer', label: 'Your answer (mailed, and shown in the shop)', type: 'textarea', required: true }]} />}</>}>
                    <p className="whitespace-pre-line">{r.message}</p><p className="mt-2 text-sm text-slate-600">{r.person}, {r.contact} · {r.when} · screen {r.screen || 'not given'} · version {r.release} · check {r.health ?? 'unknown'}</p>
                    {r.answer && <p className="mt-3 whitespace-pre-line rounded-lg bg-slate-50 p-3">{r.answer}</p>}
                </Card>
            ))}
        </div></Layout>
    );
}
