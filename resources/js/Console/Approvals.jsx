import { Action, Badge, Card, Layout } from './kit';

export default function Approvals({ approvals }) {
    return (
        <Layout title="Two-person work"><div className="space-y-3">
            {approvals.length === 0 && <Card>Nothing is waiting.</Card>}
            {approvals.map((a) => (
                <Card key={a.id} title={`${a.kind === 'erase' ? 'Delete' : 'Put back a backup of'} ${a.details?.name ?? a.business}`} actions={<Badge status={a.status} />}>
                    <p>{a.reason}</p>{a.details?.file && <p className="break-all">Backup: {a.details.file}</p>}<p className="text-sm text-slate-600">Asked by {a.by}, {a.when}</p>{a.result && <p className="mt-2">{a.result}</p>}
                    {a.status === 'waiting' && (a.mine ? <p className="mt-2 text-slate-600">Somebody else must agree.</p> : <div className="mt-3 flex gap-2"><Action danger label="Agree and do it" reason={false} url={route('approvals.decide', a.id)} fixed={{ agree: true }} text="This happens at once." /><Action label="Refuse" reason={false} url={route('approvals.decide', a.id)} fixed={{ agree: false }} /></div>)}
                </Card>
            ))}
        </div></Layout>
    );
}
