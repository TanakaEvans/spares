import { router } from '@inertiajs/react';
import { Action, Badge, Card, Layout, Table, useMay } from './kit';

export default function Countries({ countries, waiting }) {
    const may = useMay();
    const names = Object.fromEntries(countries.map((c) => [c.code, c.name]));
    const button = 'min-h-10 rounded-lg px-4 text-base font-medium';
    const decide = (id, agree) => router.post(route('countries.decide', id), { agree }, { preserveScroll: true });
    return (
        <Layout title="Countries">
            <p className="mb-4 max-w-3xl text-slate-700">Every shop follows its country. A change has a first day, a source and a second person who checks it. Old invoices keep the old rate.</p>
            <div className="space-y-4">
                {waiting.length > 0 && (
                    <Card title="Changes to come">
                        <Table head={['Country', 'What', 'From', 'Source', 'Why', '']} rows={waiting.map((w) => [
                            names[w.country], <strong>{w.label}: {w.value}</strong>, w.starts_on, w.source, <>{w.reason}<span className="block text-sm text-slate-600">{w.by}</span></>,
                            w.status === 'agreed'
                                ? <div className="flex flex-wrap items-center gap-2"><Badge status="done" />{may('countries.take-back') && <Action danger label="Take back" url={route('countries.take-back', w.id)} text="Nothing changes on that day, and the note to the shops goes away." />}</div>
                                : <div className="flex flex-wrap items-center gap-2"><Badge status="waiting" />{may('countries.decide') && <>
                                    {!w.mine && <button type="button" onClick={() => decide(w.id, true)} className={`${button} bg-orange-700 text-white`}>Checked, agree</button>}
                                    <button type="button" onClick={() => decide(w.id, false)} className={`${button} border border-slate-400 bg-white text-slate-800`}>Refuse</button></>}
                                    {w.mine && <span className="text-sm text-slate-600">Another person must agree</span>}</div>,
                        ])} />
                    </Card>
                )}
                {countries.map((c) => (
                    <Card key={c.code} title={c.name} actions={may('countries.propose') && (
                        <Action primary label="Write a change" title={`A change for ${c.name}`} url={route('countries.propose')} fixed={{ country: c.code }} text="It counts from its first day, after a second person has checked it." fields={[
                            { name: 'key', label: 'What changes', type: 'select', options: c.values.map((v) => [v.key, v.label]), required: true },
                            { name: 'value', label: 'New value', required: true },
                            { name: 'starts_on', label: 'First day', type: 'date', required: true },
                            { name: 'source', label: 'Source (law, notice, web address)', required: true },
                        ]} />
                    )}>
                        <dl className="mb-4 grid grid-cols-[10rem_1fr] gap-y-1 text-base">{Object.entries(c.facts).map(([k, v]) => <div key={k} className="contents"><dt className="text-slate-600">{k}</dt><dd>{v}</dd></div>)}</dl>
                        <Table head={['', 'Today', 'Shops may change it', 'All values']} rows={c.values.map((v) => [
                            <strong>{v.label}</strong>, v.now ?? 'Not set', v.locked ? 'No' : 'Yes',
                            <ul>{v.changes.map((x) => <li key={x.from} className={x.future ? 'font-semibold text-orange-800' : ''}>{x.value} from {x.from}<span className="block text-sm font-normal text-slate-600">{x.source}</span></li>)}</ul>,
                        ])} />
                    </Card>
                ))}
            </div>
        </Layout>
    );
}
