import { Link } from '@inertiajs/react';
import { Action, Badge, Card, Layout, STATUS, Table, price, useMay } from '../kit';

const DAYS = [['', 'Any day'], ['1', 'Monday'], ['2', 'Tuesday'], ['3', 'Wednesday'], ['4', 'Thursday'], ['5', 'Friday'], ['6', 'Saturday'], ['7', 'Sunday']];
const PERIOD = [['month', 'Every month'], ['year', 'Every year']];

export default function Show({ business: b, subscription: s, limits, exceptions, invoices, payments, notes, help, visit, history, backups, large: l, waiting, plans, addons, features, ruleNames, limitNames }) {
    const may = useMay();
    const url = (page) => route(`businesses.${page}`, b.id);
    const act = (page, props) => may(`businesses.${page}`) && <Action key={`${page} ${props.label}`} url={url(page)} {...props} />;
    const keys = { feature: features, limit: limitNames, rule: ruleNames };
    const planFields = [{ name: 'plan_id', label: 'Plan', type: 'select', options: plans.map((p) => [p.id, `${p.name} (${price(p.price_month)})`]), value: s?.plan_id ?? '', required: true }, { name: 'period', label: 'Pays', type: 'select', options: PERIOD, value: s?.period ?? 'month', required: true }];
    return (
        <Layout title={b.name} back={{ href: route('businesses.index'), label: 'Businesses' }} actions={<Badge status={s?.status ?? 'private'} />}>
            {waiting > 0 && <p className="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3">Work on this business waits for a second person.</p>}
            <div className="grid gap-4 xl:grid-cols-2">
                <Card title="Who">
                    <dl className="grid grid-cols-[10rem_1fr] gap-y-1.5 text-base">{[['Address', <a href={b.url} className="break-all text-orange-800 underline">{b.url}</a>], ['Owner', b.contact_name], ['Email', b.contact_email], ['Phone', b.contact_phone], ['Payment reference', b.reference], ['With us since', b.since], ['Last worked', b.last_active ?? 'Not yet'], ['System check', <Badge status={b.health} />], ['Last backup', b.last_backup ?? 'None'], ['Version', `${b.release} (wave ${b.wave})`]].map(([k, v]) => <div key={k} className="contents"><dt className="text-slate-600">{k}</dt><dd>{v ?? ''}</dd></div>)}</dl>
                    <div className="mt-4 flex flex-wrap gap-2">
                        {act('login-link', { label: 'Mail a sign-in link', text: 'The owner gets a one-time link to choose a new password. We never see it.' })}
                        {act('backup', { label: 'Back up now' })}
                        {may('businesses.settings') && <Link href={url('settings')} className="inline-flex min-h-10 items-center rounded-lg border border-slate-400 bg-white px-4 font-medium text-slate-800 hover:bg-slate-50">Check settings</Link>}
                        {visit?.open ? act('enter', { label: 'Go in to help', text: `The owner let us in until ${visit.until}. Everything you do is written in their list of changes.`, reason: false, primary: true }) : act('ask-access', { label: 'Ask to come in', text: 'The owner must say yes first.' })}
                    </div>
                    {visit && !visit.open && <p className="mt-2 text-sm text-slate-600">Last request to come in: {visit.status}</p>}
                </Card>
                <Card title="Plan">
                    {!s ? <><p className="mb-3">This business has no plan: it may use everything and is never invoiced.</p>{act('plan', { label: 'Start a plan', fields: planFields, text: 'Starts with a trial.' })}</> : (
                        <>
                            <p className="text-lg"><strong>{s.plan}</strong> · {price(s.price)} {s.period === 'year' ? 'a year' : 'a month'} <span className="text-sm text-slate-600">before VAT, version {s.version}{s.newest > s.version && `; the newest is ${s.newest}`}</span></p>
                            <ul className="my-2 text-slate-700">{s.lines.map((l) => <li key={l.label} className="flex justify-between"><span>{l.label}</span><span className="tabular-nums">{price(l.amount)}</span></li>)}</ul>
                            <p>{s.trial ? `Trial until ${s.trial_ends_on}` : `Period until ${s.paid_until}`}{s.next_plan && `. Then ${s.next_plan}`}{s.partner && `. Partner: ${s.partner}`}</p>
                            {s.discount_pct > 0 && <p>Discount {s.discount_pct}% until {s.discount_until}</p>}{s.credit > 0 && <p>Credit {price(s.credit)}</p>}
                            {s.cancel_on && <p className="font-medium text-red-700">Closes after {s.cancel_on}: {s.cancel_reason}</p>}{s.by_us && <p className="font-medium text-red-700">Paused by us: {s.pause_reason}</p>}
                            {s.items.map((i) => <p key={i.id}>Add-on: {i.name}{i.free_until && ` (free until ${i.free_until})`}{i.ends_on && ` (until ${i.ends_on})`}</p>)}
                            <div className="mt-4 flex flex-wrap gap-2">
                                {act('plan', { label: 'Change plan', fields: planFields, text: 'A bigger plan starts now and is charged for the days left. A smaller one starts next period. The business moves to the newest version of the plan.' })}
                                {s.trial && act('extend-trial', { label: 'Longer trial', fields: [{ name: 'days', label: 'Extra days', type: 'number', required: true }] })}
                                {act('addon', { label: 'Give an add-on', fields: [{ name: 'addon_id', label: 'Add-on', type: 'select', options: addons.map((a) => [a.id, a.name]), required: true }, { name: 'free_until', label: 'Free until (empty: charged)', type: 'date' }] })}
                                {act('discount', { label: 'Discount', fields: [{ name: 'percent', label: 'Percent', type: 'number', required: true }, { name: 'months', label: 'Months', type: 'number', required: true }] })}
                                {act('exception', { label: 'Exception', text: 'A feature, limit or rule only for this business. For a feature: 1 = on, 0 = off. An empty limit means no limit.', fields: [{ name: 'kind', label: 'Kind', type: 'select', options: [['feature', 'Feature'], ['limit', 'Limit'], ['rule', 'Rule']], required: true }, { name: 'key', label: 'Which', type: 'select', options: Object.entries(keys).flatMap(([k, list]) => Object.entries(list).map(([key, l]) => [key, `${k}: ${l}`])), required: true }, { name: 'value', label: 'Value' }, { name: 'until', label: 'Until (empty: always)', type: 'date' }, { name: 'remove', label: 'Remove this exception', type: 'checkbox' }] })}
                                {s.by_us ? act('resume', { label: 'Open again' }) : act('pause', { label: 'Pause', danger: true, text: 'They can read and download, nothing else.' })}
                                {s.cancel_on ? act('keep', { label: 'Do not close' }) : act('close', { label: 'Close', danger: true, text: 'Closes at the end of what is paid. The data is kept for the time in Rules.' })}
                            </div>
                        </>
                    )}
                </Card>
                {s && <Card title="Use and limits"><Table head={['', 'Used', 'Allowed']} rows={limits.map((l) => [l.label, l.used, l.limit ?? 'No limit'])} />
                    {exceptions.length > 0 && <ul className="mt-3 text-slate-700">{exceptions.map((e) => <li key={e.id}>{keys[e.kind]?.[e.key] ?? e.key}: {e.value || 'no limit'}{e.until && ` until ${e.until.slice(0, 10)}`} ({e.reason})</li>)}</ul>}</Card>}
                <Card title="Invoices and payments"><Table head={['Number', 'Due', 'Total', 'Status']} rows={invoices.map((i) => [may('money.pdf') ? <a className="text-orange-800 underline" href={route('money.pdf', i.id)} target="_blank" rel="noreferrer">{i.number}</a> : i.number, i.due_on, price(i.total), <Badge status={i.status} />])} />
                    {payments.length > 0 && <ul className="mt-3 text-slate-700">{payments.map((p) => <li key={p.id}>{p.received_on.slice(0, 10)}: {price(p.amount)} by {p.method} {p.reference}</li>)}</ul>}</Card>
                <Card title="Notes" actions={act('note', { label: 'Add a note', reason: false, fields: [{ name: 'note', label: 'Note', type: 'textarea', required: true }] })}>
                    {notes.length === 0 ? <p className="text-slate-600">No notes.</p> : notes.map((n) => <p key={n.id} className="mb-2 whitespace-pre-line">{n.note}<span className="block text-sm text-slate-600">{n.by}, {n.when}</span></p>)}
                    {help.length > 0 && <><h3 className="mt-4 font-semibold">Asked for help</h3>{help.map((h) => <p key={h.id}><Badge status={h.status} /> {h.message}</p>)}</>}
                </Card>
                <Card title="Large customer">
                    <dl className="grid grid-cols-[10rem_1fr] gap-y-1.5 text-base">
                        <dt className="text-slate-600">Database server</dt><dd>{l.server}{l.moved_from && `. The old database on ${l.moved_from} is still there`}</dd>
                        <dt className="text-slate-600">Web addresses</dt><dd>{l.addresses.map((a) => <p key={a.id} className="flex flex-wrap items-center gap-2 break-all">{a.domain}{a.main && <strong>main</strong>}{!a.main && act('address-change', { label: 'Make it the main one', fixed: { id: a.id, what: 'main' }, text: 'Links and emails use it from now on. Tills that sell without internet must be set up again at the new address: first send what they still hold.' })}{!a.ours && act('address-change', { label: 'Remove', danger: true, fixed: { id: a.id, what: 'remove' }, text: `${a.domain} stops working at once.` })}</p>)}</dd>
                        <dt className="text-slate-600">Test copy</dt><dd>{l.copy ? <><a href={l.copy.url} className="break-all text-orange-800 underline">{l.copy.url}</a> of {l.copy.at}, version {l.copy.release}</> : 'None'}</dd>
                        <dt className="text-slate-600">Updates</dt><dd>{l.update_hour === null ? 'With the others' : `${DAYS[l.update_day ?? 0][1]} from ${l.update_hour}:00`}</dd>
                        <dt className="text-slate-600">Agreed service</dt><dd>{l.percent ? <>{l.percent}% since {l.since}{l.answer_hours && `, an answer within ${l.answer_hours} hours`} {may('businesses.service-report') && <a href={url('service-report')} target="_blank" rel="noreferrer" className="text-orange-800 underline">This month</a>}</> : 'Nothing agreed'}</dd>
                    </dl>
                    <div className="mt-4 flex flex-wrap gap-2">
                        {act('address', { label: 'Add their own address', text: 'First the customer makes a CNAME record from it to our address of this shop.', fields: [{ name: 'domain', label: 'Address, for example shop.example.co.za', required: true }] })}
                        {act('test-copy', { label: l.copy ? 'Make the test copy anew' : 'Make a test copy', text: 'A copy with their real data at its own address, for example to try an update. It sends nothing. What was done in an older copy is lost. This can take some minutes.' })}
                        {l.copy && act('test-copy', { label: 'Remove the test copy', danger: true, fixed: { remove: true } })}
                        {act('service', { label: 'Updates and service', text: 'What we agreed in writing. Empty: nothing agreed.', fields: [{ name: 'update_day', label: 'Update on', type: 'select', options: DAYS, value: String(l.update_day ?? '') }, { name: 'update_hour', label: 'From this hour (0 to 23)', type: 'number', value: l.update_hour ?? '' }, { name: 'service_percent', label: 'Available (%)', type: 'number', value: l.percent ?? '' }, { name: 'service_answer_hours', label: 'Answer within (hours)', type: 'number', value: l.answer_hours ?? '' }] })}
                    </div>
                </Card>
                <Card title="What we did"><ul className="space-y-1">{history.map((h) => <li key={h.id}><span className="text-sm text-slate-600">{h.created_at.slice(0, 16).replace('T', ' ')}</span> {h.event} {h.reason && `(${h.reason})`}</li>)}</ul></Card>
                {may('approvals.ask') && (
                    <Card title="Dangerous work" className="xl:col-span-2"><p className="mb-3 text-slate-700">A second person must agree before anything happens.</p><div className="flex flex-wrap gap-2">
                        <Action danger label="Put back a backup" url={route('approvals.ask', b.id)} fixed={{ kind: 'restore' }} text="Everything after the backup is lost for this business only. The state just before is kept." fields={[{ name: 'file', label: 'Backup', type: 'select', options: backups.map((f) => [f, f]), required: true }]} />
                        {s?.status === 'closed' && <Action danger label="Delete the business" url={route('approvals.ask', b.id)} fixed={{ kind: 'erase' }} text="Deletes the database and all files. Only after the keeping time." />}
                    </div></Card>
                )}
            </div>
        </Layout>
    );
}
