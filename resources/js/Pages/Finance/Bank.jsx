import { useEffect, useRef, useState } from 'react';
import { Head, router, useForm } from '@inertiajs/react';
import { Check, FileUp } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import ConfirmDialog from '@/Components/ConfirmDialog';
import CustomerSearch from '@/Components/CustomerSearch';
import EntityLink from '@/Components/EntityLink';
import EmptyState from '@/Components/EmptyState';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import Pagination from '@/Components/Pagination';
import RecordDialog from '@/Components/RecordDialog';
import { card, crumbs, day, Field, input, navConfig, Pills, primary, quiet, useErrors } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import { useCan } from '@/lib/can';
import { useListFilter } from '@/lib/listFilters';
import { today } from '@/lib/local';

const keep = { preserveScroll: true, preserveState: true };

/** The statement of the bank beside our books. */
export default function Bank(props) {
    const { accounts, accountId, tab, filters, lines, waiting, agreement, lastLoad, file, mayImport } = props;
    const { can } = useCan();
    const errors = useErrors();
    const go = useListFilter('finance.bank.index', filters);
    const account = accounts.find((a) => a.id === accountId);
    const [open, setOpen] = useState(null); // { what: 'account'|'line'|'balance'|'find'|'write', row? }
    const [takeBack, setTakeBack] = useState(false);
    const [busy, setBusy] = useState(false);
    const picker = useRef(null);
    const close = () => setOpen(null);
    const post = (name, params, data = {}) => router.post(route(name, params), data, { ...keep, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    const load = (e) => {
        const chosen = e.target.files[0];
        e.target.value = '';
        if (chosen) router.post(route('finance.bank.import.store', accountId), { file: chosen }, { ...keep, forceFormData: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) });
    };
    const loads = account && mayImport && can('finance.bank.import.store');
    const said = errors.file || errors.bank || errors.match || errors.finish;

    return (
        <ModuleLayout navConfig={navConfig} title="Bank" breadcrumbs={crumbs({ label: 'Bank' })}
            actions={account && <div className="flex flex-wrap gap-2">
                <button type="button" className={quiet} onClick={() => setOpen({ what: 'line' })}>Type a line</button>
                {loads && <button type="button" disabled={busy} className={primary} onClick={() => picker.current.click()}><FileUp className="h-4 w-4" />{busy ? 'Working…' : 'Load a statement'}</button>}
            </div>}>
            <Head title="Bank" />
            <input ref={picker} type="file" hidden accept=".ofx,.qfx,.csv,.txt,.xlsx,.xls" onChange={load} aria-label="Statement of the bank" />
            {accounts.length === 0
                ? <EmptyState title="No bank account yet" message="Add your bank account to put its statement beside your books." action={<button type="button" className={primary} onClick={() => setOpen({ what: 'account' })}>Add a bank account</button>} />
                : <div className="space-y-4">
                    <div className="flex flex-wrap items-center gap-2">
                        {accounts.length > 1 && <Pills label="Bank account" value={accountId} onPick={(id) => router.get(route('finance.bank.index'), { account_id: id })} items={accounts.map((a) => [a.id, a.todo ? `${a.name} (${a.todo})` : a.name])} />}
                        {accounts.length === 1 && <h2 className="text-lg font-semibold text-slate-900">{account.name}</h2>}
                        <button type="button" className={quiet} onClick={() => setOpen({ what: 'account', row: account })}>Change this account</button>
                        <button type="button" className={quiet} onClick={() => setOpen({ what: 'account' })}>Add an account</button>
                    </div>
                    {said && <p role="alert" className="rounded-lg border border-red-300 bg-red-50 p-4 text-base text-red-900">{said}</p>}
                    {!account.gl_account_id && <p className="rounded-lg border border-amber-300 bg-amber-50 p-4 text-base text-amber-950">Say first which account in the books this is. Press <b>Change this account</b>.</p>}
                    {file && <Columns key={file.name} account={account} {...props} />}
                    {agreement && !file && <Agreement account={account} now={agreement} busy={busy} onBalance={() => setOpen({ what: 'balance' })} onFinish={() => post('finance.bank.finish', account.id)} onSee={(t) => go({ tab: t })} />}
                    {lastLoad && !file && <p className="flex flex-wrap items-center gap-x-3 text-base text-slate-700">
                        <span>Last file: {lastLoad.name}, {day(lastLoad.when)}. {lastLoad.lines} lines, {lastLoad.found} found by the system{lastLoad.known > 0 && `, ${lastLoad.known} were here already`}{lastLoad.left_out > 0 && `, ${lastLoad.left_out} left out`}.</span>
                        {can('finance.bank.import.take-back') && mayImport && <button type="button" className="min-h-11 font-medium text-orange-800 underline underline-offset-2" onClick={() => setTakeBack(true)}>Take it back</button>}</p>}
                    {!file && <>
                        <Pills label="Which lines" value={tab} onPick={(t) => go({ tab: t, search: undefined })} items={[['open', `To do${account.todo ? ` (${account.todo})` : ''}`], ['waiting', 'Not at the bank yet'], ['done', 'Done']]} />
                        {tab === 'waiting'
                            ? <Rows page={waiting} empty="Everything in your books is at the bank too." row={(w) => (
                                <Row key={w.id} date={w.date} amount={w.amount} symbol={account.symbol} words={w.says} below={can('finance.journals.show') && <EntityLink type="journal" id={w.journal_id} label={w.number} />} />)} />
                            : <>
                                <ListToolbar filters={filters} onFilter={go} searchPlaceholder="Words or amount" />
                                <Rows page={lines} empty={tab === 'done' ? 'Nothing is done yet.' : loads ? 'Nothing to do. Load the next statement when you have it.' : 'Nothing to do.'} row={(l) => (
                                    <Row key={l.id} date={l.date} amount={l.amount} symbol={account.symbol} words={l.words}
                                        below={tab === 'done' ? <Done line={l} link={can('finance.journals.show')} /> : l.offer && <>Is it this? <b className="font-medium text-slate-900">{l.offer.says}</b>, {day(l.offer.date)}{l.offer.short > 0 && <>. The bank kept <MoneyDisplay amount={l.offer.short} currency={account.symbol ?? undefined} /></>}</>}>
                                        {tab === 'done'
                                            ? !l.fixed && <button type="button" disabled={busy} className={quiet} onClick={() => post('finance.bank.unmatch', l.id)}>Open again</button>
                                            : <>
                                                {l.offer && <button type="button" disabled={busy} className={quiet} onClick={() => post('finance.bank.match', l.id, { ids: l.offer.ids, rest_is_cost: l.offer.short > 0 })}><Check className="h-4 w-4" />Yes</button>}
                                                <button type="button" className={quiet} onClick={() => setOpen({ what: 'find', row: l })}>Find it</button>
                                                {!account.symbol && <button type="button" className={quiet} onClick={() => setOpen({ what: 'write', row: l })}>Write it down</button>}
                                            </>}
                                    </Row>)} />
                            </>}
                    </>}
                </div>}
            {open?.what === 'account' && <Account row={open.row} choices={props.booksAccounts} onClose={close} />}
            {open?.what === 'line' && <TypeLine account={account} onClose={close} />}
            {open?.what === 'balance' && <Balance account={account} now={agreement} onClose={close} />}
            {open?.what === 'find' && <Find line={open.row} account={account} onClose={close} />}
            {open?.what === 'write' && <WriteDown line={open.row} {...props} onClose={close} />}
            <ConfirmDialog open={takeBack} title="Take this file back?" message={`The ${lastLoad?.lines} lines of ${lastLoad?.name} go away. Your books do not change.`} confirmLabel="Take it back" processing={busy}
                onCancel={() => setTakeBack(false)} onConfirm={() => router.delete(route('finance.bank.import.take-back', lastLoad.id), { ...keep, onFinish: () => setTakeBack(false) })} />
        </ModuleLayout>
    );
}

function Agreement({ account, now, busy, onBalance, onFinish, onSee }) {
    const amount = (n) => <MoneyDisplay amount={n} currency={account.symbol ?? undefined} />;
    if (now.bank === null) {
        return <section className={card}><p className="text-base text-slate-800">Your books say {amount(now.books)}. What does the bank say? {`Type it, or load a statement that has the balance in it.`}</p>
            <button type="button" className={`${quiet} mt-3`} onClick={onBalance}>Type the balance of the bank</button></section>;
    }
    const line = (label, n, to) => n !== 0 && <div className="flex justify-between gap-4 py-1"><dt>{to ? <button type="button" className="text-left underline decoration-slate-300 underline-offset-4 hover:decoration-slate-900" onClick={() => onSee(to)}>{label}</button> : label}</dt><dd>{amount(n)}</dd></div>;
    const finished = account.reconciled_to && account.reconciled_to >= now.on;
    return (
        <section className={card}>
            <div className="flex flex-wrap items-start justify-between gap-4">
                <div><h2 className="text-lg font-semibold text-slate-900">{finished ? `Finished up to ${day(account.reconciled_to)}` : now.can_finish ? 'Everything is found' : now.open_count > 0 ? `${now.open_count} ${now.open_count === 1 ? 'line' : 'lines'} to do` : 'Something is missing'}</h2>
                    {!finished && account.reconciled_to && <p className="text-base text-slate-700">Finished up to {day(account.reconciled_to)}.</p>}</div>
                <div className="flex flex-wrap gap-2"><button type="button" className={quiet} onClick={onBalance}>Change the balance</button>
                    {!finished && <button type="button" disabled={!now.can_finish || busy} title={now.can_finish ? undefined : now.open_count > 0 ? 'Do the lines below first' : 'The lines do not add up to the balance of the bank'} className={primary} onClick={onFinish}>Finish</button>}</div>
            </div>
            <dl className="mt-3 max-w-xl text-base text-slate-800">
                <div className="flex justify-between gap-4 py-1 font-semibold text-slate-900"><dt>The bank says, {day(now.on)}</dt><dd>{amount(now.bank)}</dd></div>
                <div className="flex justify-between gap-4 border-t border-slate-200 py-1"><dt>Our books say</dt><dd>{amount(now.books)}</dd></div>
                {line('On the bank, not in our books yet', now.open, 'open')}
                {line('In our books, not at the bank yet', -now.waiting, 'waiting')}
                {line('Written in our books after that day', now.later)}
                {line('Already different before the first statement', now.start)}
                {line('Missing: lines that are not on this page', now.missing)}
            </dl>
            {now.missing !== 0 && <p className="mt-2 text-base text-amber-900">The lines do not add up to the balance of the bank. Is there a statement in between that you did not load?</p>}
        </section>
    );
}

function Rows({ page, row, empty }) {
    if (!page.data.length) return <EmptyState title={empty} />;
    return <><ul className="divide-y divide-slate-200 rounded-xl border border-slate-200 bg-white">{page.data.map(row)}</ul><Pagination data={page} /></>;
}

function Row({ date, amount, symbol, words, below, children }) {
    return (
        <li className="grid gap-x-4 gap-y-2 p-4 sm:grid-cols-[7rem_1fr_auto] sm:items-center">
            <span className="text-base text-slate-700">{day(date)}</span>
            <div className="min-w-0"><p className="break-words text-base text-slate-900">{words}</p>{below && <p className="text-base text-slate-700">{below}</p>}</div>
            <span className="text-lg font-semibold sm:text-right"><MoneyDisplay amount={amount} currency={symbol ?? undefined} /></span>
            {children && <div className="flex flex-wrap gap-2 sm:col-span-3 sm:justify-end">{children}</div>}
        </li>
    );
}

function Done({ line, link }) {
    return <>{{ auto: 'Found by the system: ', written: 'Written down: ', hand: '' }[line.how] ?? ''}{line.with.length === 0 && 'Ticked off'}
        {line.with.slice(0, 3).map((w, i) => <span key={w.id}>{i > 0 && ', '}{w.says}{link && <> (<EntityLink type="journal" id={w.id} label={w.number} />)</>}</span>)}{line.with.length > 3 && ` and ${line.with.length - 3} more`}</>;
}

/** A sheet of this bank that we see for the first time: which column is what? */
function Columns({ account, file, columns, dates }) {
    const form = useForm({ columns: file.guess.columns.map((c) => c ?? ''), dates: file.guess.dates });
    const { data, setData, errors } = form;
    const many = (c) => c === 'words';
    const pick = (i, what) => setData('columns', data.columns.map((c, k) => (k === i ? what : what && !many(what) && c === what ? '' : c)));
    const save = (e) => { e.preventDefault(); form.post(route('finance.bank.import.columns', account.id), { preserveScroll: true }); };
    return (
        <form onSubmit={save} className={`${card} space-y-4`}>
            <div><h2 className="text-lg font-semibold text-slate-900">Which column is what?</h2>
                <p className="text-base text-slate-700">{file.name}. We filled in what we could see. You do this once: the next file of this bank goes by itself.</p></div>
            <div className="overflow-x-auto"><table className="w-full text-base"><thead><tr>{data.columns.map((c, i) => <th key={i} className="min-w-40 p-1 text-left align-bottom">
                <Select value={c} aria-label={`Column ${i + 1}`} onChange={(e) => pick(i, e.target.value)} className={`${input} font-normal`}><option value="">Not needed</option>{Object.entries(columns).map(([k, label]) => <option key={k} value={k}>{label}</option>)}</Select></th>)}</tr></thead>
                <tbody>{file.rows.map((r, n) => <tr key={n} className="border-t border-slate-200">{data.columns.map((c, i) => <td key={i} className={`max-w-64 truncate p-2 ${c ? 'text-slate-900' : 'text-slate-600'}`}>{r[i] ?? ''}</td>)}</tr>)}</tbody></table></div>
            <div className="max-w-xs"><Field label="How is the date written?" error={errors.dates}><Select value={data.dates} onChange={(e) => setData('dates', e.target.value)} className={input}>{Object.entries(dates).map(([k, label]) => <option key={k} value={k}>{label}</option>)}</Select></Field></div>
            {(errors.columns || errors.file) && <p role="alert" className="text-base text-red-700">{errors.columns || errors.file}</p>}
            <div className="flex flex-wrap gap-2"><button type="submit" disabled={form.processing} className={primary}>{form.processing ? 'Reading…' : 'Read the file'}</button>
                <button type="button" className={quiet} onClick={() => router.delete(route('finance.bank.import.cancel'), { preserveScroll: true })}>Cancel</button></div>
        </form>
    );
}

function Account({ row, choices, onClose }) {
    const free = choices.filter((c) => !c.taken || c.taken === row?.id);
    const form = useForm({ name: row?.name ?? '', bank_name: row?.bank_name ?? '', account_number: row?.account_number ?? '', gl_account_id: row?.gl_account_id ?? (free.length === 1 ? free[0].id : '') });
    const { data, setData, errors } = form;
    const done = { preserveScroll: true, onSuccess: onClose };
    return (
        <RecordDialog open onClose={onClose} title={row ? 'Change this bank account' : 'Add a bank account'} processing={form.processing} dirty={form.isDirty}
            onSubmit={() => (row ? form.patch(route('finance.bank.update', row.id), done) : form.post(route('finance.bank.store'), done))}>
            <Field label="What do you call it?" error={errors.name}><input required autoFocus maxLength={120} value={data.name} onChange={(e) => setData('name', e.target.value)} className={input} /></Field>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Bank" error={errors.bank_name}><input maxLength={120} value={data.bank_name} onChange={(e) => setData('bank_name', e.target.value)} className={input} /></Field>
                <Field label="Account number" error={errors.account_number} hint="A file of another account is refused."><input maxLength={40} value={data.account_number} onChange={(e) => setData('account_number', e.target.value)} className={input} /></Field>
            </div>
            <Field label="Which one is it in your books?" error={errors.gl_account_id} hint={free.length === 0 ? 'Every bank account in the books is used already. Add one under Accounts first.' : 'Card and EFT payments go to "Bank".'}>
                <Select required value={data.gl_account_id ?? ''} onChange={(e) => setData('gl_account_id', e.target.value)} className={input}><option value="">Choose</option>{free.map((c) => <option key={c.id} value={c.id}>{c.label}</option>)}</Select></Field>
        </RecordDialog>
    );
}

function TypeLine({ account, onClose }) {
    const form = useForm({ txn_date: today(), description: '', amount: '' });
    const { data, setData, errors } = form;
    const [out, setOut] = useState(true);
    return (
        <RecordDialog open onClose={onClose} title="Type a line of the statement" processing={form.processing} dirty={form.isDirty}
            onSubmit={() => { form.transform((d) => ({ ...d, amount: (out ? -1 : 1) * Math.abs(Number(d.amount)) })); form.post(route('finance.bank.lines.store', account.id), { preserveScroll: true, onSuccess: onClose }); }}>
            <Pills label="In or out" value={out ? 'out' : 'in'} onPick={(k) => setOut(k === 'out')} items={[['out', 'Money out'], ['in', 'Money in']]} />
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Amount" error={errors.amount}><input type="number" min="0.01" step="0.01" required autoFocus value={data.amount} onChange={(e) => setData('amount', e.target.value)} className={input} /></Field>
                <Field label="Day" error={errors.txn_date}><input type="date" required max={today()} value={data.txn_date} onChange={(e) => setData('txn_date', e.target.value)} className={input} /></Field>
            </div>
            <Field label="What the bank wrote" error={errors.description}><input required maxLength={200} value={data.description} onChange={(e) => setData('description', e.target.value)} className={input} /></Field>
        </RecordDialog>
    );
}

function Balance({ account, now, onClose }) {
    const form = useForm({ balance: now?.bank ?? '', on: now?.on ?? today() });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title="What does the bank say?" processing={form.processing} dirty={form.isDirty} onSubmit={() => form.post(route('finance.bank.balance', account.id), { preserveScroll: true, onSuccess: onClose })}>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Balance" hint="With a minus when you owe the bank." error={errors.balance}><input type="number" step="0.01" required autoFocus value={data.balance} onChange={(e) => setData('balance', e.target.value)} className={input} /></Field>
                <Field label="At the end of" error={errors.on}><input type="date" required max={today()} value={data.on} onChange={(e) => setData('on', e.target.value)} className={input} /></Field>
            </div>
        </RecordDialog>
    );
}

function Find({ line, account, onClose }) {
    const [q, setQ] = useState('');
    const [found, setFound] = useState(null);
    const [picked, setPicked] = useState([]);
    const form = useForm({ ids: [], rest_is_cost: false });
    const errors = useErrors();
    useEffect(() => {
        let live = true;
        const t = setTimeout(async () => { try { const { data } = await window.axios.get(route('finance.bank.lines.search', { line: line.id, q })); if (live) setFound(data.entries); } catch { if (live) setFound([]); } }, q ? 250 : 0);
        return () => { live = false; clearTimeout(t); };
    }, [q, line.id]);
    const sum = picked.reduce((s, e) => s + e.amount, 0);
    const gap = Math.round((sum - line.amount) * 100) / 100;
    const cost = !account.symbol && line.amount > 0 && gap > 0 && picked.length > 0;
    const shown = [...picked, ...(found ?? []).filter((e) => !picked.some((p) => p.id === e.id))];
    const toggle = (e) => setPicked(picked.some((p) => p.id === e.id) ? picked.filter((p) => p.id !== e.id) : [...picked, e]);
    const amount = (n) => <MoneyDisplay amount={n} currency={account.symbol ?? undefined} />;
    return (
        <RecordDialog open onClose={onClose} title="Find it in the books" size="lg" submitLabel="This is it" processing={form.processing} submitDisabled={!picked.length || (gap !== 0 && !(cost && form.data.rest_is_cost))}
            onSubmit={() => { form.transform((d) => ({ ids: picked.map((p) => p.id), rest_is_cost: cost && d.rest_is_cost })); form.post(route('finance.bank.match', line.id), { preserveScroll: true, onSuccess: onClose }); }}>
            <p className="text-base text-slate-900">{day(line.date)}, {line.words}: <b className="font-semibold">{amount(line.amount)}</b></p>
            <Field label="Look for" hint="A number, a name or an amount. Tick more than one when they are one line at the bank."><input autoFocus value={q} onChange={(e) => setQ(e.target.value)} onKeyDown={(e) => { if (e.key === 'Enter') e.preventDefault(); }} className={input} /></Field>
            <ul className="max-h-72 divide-y divide-slate-200 overflow-y-auto rounded-lg border border-slate-200">
                {found === null && <li className="p-3 text-base text-slate-700">Looking…</li>}
                {found !== null && shown.length === 0 && <li className="p-3 text-base text-slate-700">Nothing found. If it is not in your books yet, use <b>Write it down</b>.</li>}
                {shown.map((e) => <li key={e.id}><label className="flex min-h-11 cursor-pointer items-center gap-3 p-3 text-base hover:bg-slate-50"><input type="checkbox" checked={picked.some((p) => p.id === e.id)} onChange={() => toggle(e)} className="h-5 w-5" /><span className="min-w-0 flex-1 text-slate-900">{e.says}<span className="block text-slate-700">{day(e.date)}</span></span>{amount(e.amount)}</label></li>)}
            </ul>
            {picked.length > 0 && gap !== 0 && <p className="text-base text-amber-900">Together {amount(sum)}. That is {amount(Math.abs(gap))} {gap > 0 === line.amount > 0 ? 'more' : 'less'} than the bank says.</p>}
            {cost && <label className="flex min-h-11 items-center gap-3 text-base text-slate-900"><input type="checkbox" checked={form.data.rest_is_cost} onChange={(e) => form.setData('rest_is_cost', e.target.checked)} className="h-5 w-5" />The bank or the card machine kept {amount(gap)}. Write it down as bank charges.</label>}
            {['match', 'bank', 'total', 'slip', 'approver', 'paid_from'].map((k) => errors[k] && <p key={k} role="alert" className="text-base text-red-700">{errors[k]}</p>)}
        </RecordDialog>
    );
}

function WriteDown({ line, places, accountId, accounts, kinds, suppliers, vatRate, branch, onClose }) {
    const { can } = useCan();
    const into = line.amount > 0;
    const amount = Math.abs(line.amount);
    const anywhere = can('spend.anywhere');
    const vatOf = (k) => (vatRate > 0 && k?.vat ? (amount * vatRate / (100 + vatRate)).toFixed(2) : '');
    const before = line.last_time;
    const kindBefore = kinds.find((k) => k.id === before?.gl_account_id);
    const form = useForm({ what: !into && anywhere ? 'expense' : into ? 'customer' : '', customer_id: null, supplier_id: before?.supplier_id ?? '', place_id: '', gl_account_id: kindBefore?.id ?? '', payee: before?.payee ?? '',
        vat_amount: before && !before.vat ? '' : vatOf(kindBefore), note: '', slip: null, approver_username: '', approver_password: '' });
    const { data, setData, errors } = form;
    const [customer, setCustomer] = useState(null);
    const others = places.filter((p) => p.id !== accounts.find((a) => a.id === accountId)?.gl_account_id);
    const choices = (into
        ? [['customer', 'A customer paid'], ['takings', 'Takings from the till'], anywhere && others.length && ['own', 'From another account of ours'], anywhere && ['owner', 'The owner put money in'], ['other', 'Something else, like interest']]
        : [anywhere && ['expense', 'An expense'], anywhere && ['supplier', 'We paid a supplier'], anywhere && others.length && ['own', 'To another account of ours'], anywhere && ['owner', 'The owner took money']]).filter(Boolean);
    const ready = { customer: customer, supplier: data.supplier_id, expense: data.gl_account_id, own: data.place_id }[data.what] ?? (data.what !== '');
    const asks = Boolean(errors.approver) || data.approver_username !== '';
    return (
        <RecordDialog open onClose={onClose} title="What was it?" size="lg" submitLabel="Write it down" processing={form.processing} dirty={form.isDirty} submitDisabled={!ready}
            onSubmit={() => { form.transform((d) => ({ ...d, customer_id: customer?.id ?? null, supplier_id: ['supplier', 'expense'].includes(d.what) ? d.supplier_id || null : null })); form.post(route('finance.bank.write-down', line.id), { forceFormData: true, preserveScroll: true, onSuccess: onClose, onError: () => setData('approver_password', '') }); }}>
            <p className="text-base text-slate-900">{day(line.date)}, {line.words}: <b className="font-semibold"><MoneyDisplay amount={line.amount} /></b></p>
            {choices.length === 0 ? <p className="text-base text-slate-700">You may not write down money that went out of the bank. Ask the owner.</p> : <Pills label="What was it?" value={data.what} onPick={(k) => setData('what', k)} items={choices} />}
            {data.what === 'customer' && <Field label="Which customer?" hint="Their oldest invoices are paid first." error={errors.customer_id}><CustomerSearch value={customer} onChange={setCustomer} lookupRoute="finance.bank.customer-lookup" /></Field>}
            {data.what === 'supplier' && <Field label="Which supplier?" hint="Their oldest bills are paid first." error={errors.supplier_id}><Select value={data.supplier_id ?? ''} onChange={(e) => setData('supplier_id', e.target.value)} className={input}><option value="">Choose</option>{suppliers.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}</Select></Field>}
            {data.what === 'own' && <Field label={into ? 'Where did it come from?' : 'Where did it go?'} error={errors.place_id}><Select value={data.place_id} onChange={(e) => setData('place_id', e.target.value)} className={input}><option value="">Choose</option>{others.map((p) => <option key={p.id} value={p.id}>{p.label}</option>)}</Select></Field>}
            {data.what === 'expense' && <>
                {kindBefore && <p className="text-base text-slate-700">Filled in the way it was last time, or from the words of the bank. Check it.</p>}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="What was it for?" error={errors.gl_account_id}><Select value={data.gl_account_id} onChange={(e) => { const k = kinds.find((x) => x.id === Number(e.target.value)); setData({ ...data, gl_account_id: k?.id ?? '', vat_amount: vatOf(k) }); }} className={input}><option value="">Choose</option>{kinds.map((k) => <option key={k.id} value={k.id}>{k.label}</option>)}</Select></Field>
                    <Field label="Paid to" error={errors.payee}><input maxLength={150} value={data.payee ?? ''} onChange={(e) => setData('payee', e.target.value)} className={input} /></Field>
                    {vatRate > 0 && <Field label="VAT in it" hint="Only with a tax invoice from them. Empty = none." error={errors.vat_amount}><input type="number" min="0" step="0.01" value={data.vat_amount} onChange={(e) => setData('vat_amount', e.target.value)} className={input} /></Field>}
                    <Field label="Photo of the slip" error={errors.slip}><input type="file" accept="image/jpeg,image/png,image/webp,application/pdf" onChange={(e) => setData('slip', e.target.files[0] ?? null)} className="block w-full text-base file:mr-3 file:min-h-11 file:rounded-lg file:border file:border-solid file:border-slate-300 file:bg-white file:px-4 file:text-base file:font-medium" /></Field>
                </div>
            </>}
            {asks && <div className="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-4"><p role="alert" className="text-base text-amber-950">{errors.approver ?? 'Somebody who may approve it signs here.'}</p>
                <div className="grid gap-4 sm:grid-cols-2"><Field label="Their user name"><input value={data.approver_username} autoComplete="off" onChange={(e) => setData('approver_username', e.target.value)} className={input} /></Field>
                    <Field label="Their password"><input type="password" value={data.approver_password} autoComplete="new-password" onChange={(e) => setData('approver_password', e.target.value)} className={input} /></Field></div></div>}
            {['what', 'bank', 'amount', 'total', 'expense', 'match', 'paid_from', 'place_id'].map((k) => errors[k] && !(k === 'place_id' && data.what === 'own') && <p key={k} role="alert" className="text-base text-red-700">{errors[k]}</p>)}
            <p className="text-base text-slate-700">It goes in the books of {branch.name} on {day(line.date)}.</p>
        </RecordDialog>
    );
}
