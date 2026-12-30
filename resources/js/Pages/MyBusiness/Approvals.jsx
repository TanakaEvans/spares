import { router, useForm } from '@inertiajs/react';
import { BadgeCheck } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ApprovalList, { Amount } from '@/Components/ApprovalList';
import EmptyState from '@/Components/EmptyState';
import FormField from '@/Components/FormField';
import Pagination from '@/Components/Pagination';
import { Pills } from '@/Components/MoneyPages';
import { Link } from '@inertiajs/react';
import { Card, card, crumbs, input, navConfig, quiet } from '@/Components/MyBusiness';
import Select from '@/Components/Select';
import { useCan } from '@/lib/can';
import { day, today } from '@/lib/local';

const SAY = { waiting: 'waiting', approved: 'approved', declined: 'not approved' };

function Row({ item }) {
    return (
        <li className={`${card} text-base`}>
            <p className="font-semibold text-slate-900">{item.url ? <Link href={item.url} className="text-orange-800 underline">{item.label}</Link> : item.label}<Amount item={item} /> <span className={`font-normal ${item.status === 'declined' ? 'text-red-700' : item.status === 'approved' ? 'text-green-800' : 'text-amber-900'}`}>· {SAY[item.status]}</span></p>
            <p className="text-slate-600">{item.by ?? 'Somebody'} asked {item.when}{item.branch && ` at ${item.branch}`}{item.on_the_spot && ', answered with a login on the spot'}.{item.next && ` Now waiting for ${item.next}.`}</p>
            {item.answers.map((a, i) => <p key={i} className="text-slate-700">{a.yes ? 'Yes' : 'No'} from {a.who ?? 'somebody'}{a.for && ` for ${a.for}`}, {day(a.at)}{a.why && `: “${a.why}”`}</p>)}
        </li>
    );
}

function Away({ away, people, me, forOthers }) {
    const { can } = useCan();
    const form = useForm({ user_id: me, stand_in_id: '', from_day: today(), to_day: '' });
    const { data, setData, errors } = form;
    const save = (e) => { e.preventDefault(); form.post(route('my-business.approvals.away'), { preserveScroll: true, onSuccess: () => form.reset() }); };
    return (
        <Card title="Away for some days?">
            <p className="mb-4 text-base text-slate-600">Choose who says yes instead. Both names are written down.</p>
            {away.length > 0 && <ul className="mb-4 divide-y divide-slate-200 text-base">{away.map((a) => (
                <li key={a.id} className="flex flex-wrap items-center gap-3 py-2"><span className="min-w-0 flex-1">{a.instead} says yes for {a.who}, {day(a.from)} to {day(a.to)}</span>
                    {a.mine && <button type="button" onClick={() => router.delete(route('my-business.approvals.back', a.id), { preserveScroll: true })} className={quiet}>Stop</button>}</li>
            ))}</ul>}
            {can('my-business.approvals.away') && <form onSubmit={save} className="grid items-end gap-4 sm:grid-cols-2">
                {forOthers && <FormField label="Who is away" htmlFor="a-who" error={errors.user_id}><Select id="a-who" value={data.user_id} onChange={(e) => setData('user_id', Number(e.target.value))} className={input}>{people.map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</Select></FormField>}
                <FormField label="Who says yes instead" htmlFor="a-instead" error={errors.stand_in_id}><Select id="a-instead" required value={data.stand_in_id} onChange={(e) => setData('stand_in_id', e.target.value)} className={input}><option value="">Choose</option>{people.filter((p) => p.id !== Number(data.user_id)).map((p) => <option key={p.id} value={p.id}>{p.name}</option>)}</Select></FormField>
                <FormField label="First day" htmlFor="a-from" error={errors.from_day}><input id="a-from" type="date" required value={data.from_day} onChange={(e) => setData('from_day', e.target.value)} className={input} /></FormField>
                <FormField label="Last day" htmlFor="a-to" error={errors.to_day}><input id="a-to" type="date" required min={data.from_day} value={data.to_day} onChange={(e) => setData('to_day', e.target.value)} className={input} /></FormField>
                <div><button type="submit" disabled={form.processing} className={quiet}>Save</button></div>
            </form>}
        </Card>
    );
}

export default function Approvals({ show, waiting, rows, away, people, me, for_others: forOthers }) {
    const look = (to) => router.get(route('my-business.approvals.index'), to ? { show: to } : {}, { preserveScroll: true });
    return (
        <ModuleLayout navConfig={navConfig} title="Approvals" breadcrumbs={crumbs({ label: 'Approvals' })}>
            <div className="max-w-4xl space-y-5">
                <Pills label="Which" value={show} onPick={look} items={[['', 'Waiting for me'], ['asked', 'Asked by me'], ['answered', 'Answered']]} />
                {show === '' ? (waiting.length === 0 ? <EmptyState icon={BadgeCheck} title="Nothing waits for you" message="When something needs your yes, it stands here and on Home." /> : <section className={card}><ApprovalList items={waiting} /></section>)
                    : rows.data.length === 0 ? <EmptyState icon={BadgeCheck} title="Nothing here yet" message="Every question and answer is kept here." /> : <><ul className="space-y-2">{rows.data.map((r) => <Row key={r.id} item={r} />)}</ul><Pagination data={rows} /></>}
                {show === '' && <Away away={away} people={people} me={me} forOthers={forOthers} />}
            </div>
        </ModuleLayout>
    );
}
