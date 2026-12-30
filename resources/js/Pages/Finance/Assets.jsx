import { useState } from 'react';
import { useForm } from '@inertiajs/react';
import { Car, Plus } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import DataTable from '@/Components/DataTable';
import ListToolbar from '@/Components/ListToolbar';
import MoneyDisplay from '@/Components/MoneyDisplay';
import RecordDialog from '@/Components/RecordDialog';
import RowActions from '@/Components/RowActions';
import { DepartmentPick } from '@/Components/BooksParts';
import { Field, Pills, crumbs, day, input, navConfig, primary } from '@/Components/MoneyPages';
import Select from '@/Components/Select';
import { useCan } from '@/lib/can';
import { today } from '@/lib/local';
import { useListFilter } from '@/lib/listFilters';

function Bank({ banks, form, label }) {
    if (banks.length < 2) return null;
    return <Field label={label} error={form.errors.bank_id}><Select value={form.data.bank_id ?? ''} onChange={(e) => form.setData('bank_id', Number(e.target.value))} className={input}>{banks.map((b) => <option key={b.id} value={b.id}>{b.label}</option>)}</Select></Field>;
}

function Add({ kinds, enteredAs, branches, departments, vatRate, banks, onClose }) {
    const form = useForm({ name: '', serial: '', kind: Object.keys(kinds)[0], branch_id: branches[0]?.id, department_id: null, bought_on: today(), cost: '', vat: '', months: 60, worth_at_end: '', written_off_before: '', entered_as: banks.length ? 'bank' : 'had', bank_id: banks[0]?.id ?? null });
    const { data, setData, errors } = form;
    const set = (k) => (e) => setData(k, e.target.value);
    const isNew = ['bank', 'owner'].includes(data.entered_as);
    const each = (Number(data.cost) - (Number(data.worth_at_end) || 0) - (isNew ? 0 : Number(data.written_off_before) || 0)) / (Number(data.months) || 1);
    return (
        <RecordDialog open onClose={onClose} size="lg" title="Add something we own" dirty={form.isDirty} processing={form.processing} submitDisabled={!data.name || !(Number(data.cost) > 0) || !data.months} onSubmit={() => form.post(route('finance.assets.store'), { preserveScroll: true, onSuccess: onClose })}>
            <Field label="What is it?" error={errors.name}><input autoFocus value={data.name} maxLength={150} onChange={set('name')} placeholder="Two-post lift" className={input} /></Field>
            <Pills label="Kind" value={data.kind} onPick={(k) => setData('kind', k)} items={Object.entries(kinds)} />
            <div><p className="mb-1 text-base font-medium text-slate-800">How does it come in the books?</p><Pills label="How does it come in the books?" value={data.entered_as} onPick={(k) => setData('entered_as', k)} items={Object.entries(enteredAs)} />{errors.entered_as && <p role="alert" className="mt-1 text-base text-red-700">{errors.entered_as}</p>}</div>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Day it was bought" error={errors.bought_on}><input type="date" max={today()} value={data.bought_on} onChange={set('bought_on')} className={input} /></Field>
                <Field label={vatRate > 0 ? 'Price before VAT' : 'Price'} error={errors.cost}><input type="number" min="0" step="0.01" value={data.cost} onChange={set('cost')} className={input} /></Field>
                {isNew && vatRate > 0 && <Field label="VAT you can claim back" error={errors.vat} hint="Only with a tax invoice. Usually not for a car."><input type="number" min="0" step="0.01" value={data.vat} onChange={set('vat')} className={input} /></Field>}
                {!isNew && <Field label="Already written off" error={errors.written_off_before} hint="Up to the end of last month."><input type="number" min="0" step="0.01" value={data.written_off_before} onChange={set('written_off_before')} className={input} /></Field>}
                <Field label={isNew ? 'Use it for how many months?' : 'How many months are left?'} error={errors.months} hint="60 = five years"><input type="number" min="1" max="600" value={data.months} onChange={set('months')} className={input} /></Field>
                <Field label="Worth after that" error={errors.worth_at_end} hint="What you could still sell it for."><input type="number" min="0" step="0.01" value={data.worth_at_end} onChange={set('worth_at_end')} className={input} /></Field>
                <Field label="Serial or registration number" error={errors.serial}><input value={data.serial} maxLength={80} onChange={set('serial')} className={input} /></Field>
                {data.entered_as === 'bank' && <Bank banks={banks} form={form} label="Paid from" />}
                {branches.length > 1 && <Field label="Branch" error={errors.branch_id}><Select value={data.branch_id} onChange={(e) => setData({ ...data, branch_id: Number(e.target.value), department_id: null })} className={input}>{branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}</Select></Field>}
                <DepartmentPick departments={departments} branch={data.branch_id} value={data.department_id} onChange={(v) => setData('department_id', v)} error={errors.department_id} />
            </div>
            {each > 0 && <p className="text-base text-slate-800">Each month <MoneyDisplay amount={each} className="font-semibold" /> becomes a cost, by itself.</p>}
            {errors.form && <p role="alert" className="text-base text-red-700">{errors.form}</p>}
        </RecordDialog>
    );
}

function Change({ asset, departments, onClose }) {
    const form = useForm({ name: asset.name, serial: asset.serial ?? '', department_id: asset.department_id });
    return (
        <RecordDialog open onClose={onClose} title={`Change ${asset.name}`} dirty={form.isDirty} processing={form.processing} onSubmit={() => form.patch(route('finance.assets.update', asset.id), { preserveScroll: true, onSuccess: onClose })}>
            <Field label="What is it?" error={form.errors.name}><input value={form.data.name} maxLength={150} onChange={(e) => form.setData('name', e.target.value)} className={input} /></Field>
            <Field label="Serial or registration number" error={form.errors.serial}><input value={form.data.serial} maxLength={80} onChange={(e) => form.setData('serial', e.target.value)} className={input} /></Field>
            <DepartmentPick departments={departments} branch={asset.branch_id} value={form.data.department_id} onChange={(v) => form.setData('department_id', v)} error={form.errors.department_id} />
        </RecordDialog>
    );
}

function Gone({ asset, banks, vatRate, onClose }) {
    const form = useForm({ gone_on: today(), gone_for: '', vat: '', bank_id: banks[0]?.id ?? null, note: '' });
    const { data, setData, errors } = form;
    return (
        <RecordDialog open onClose={onClose} title={`${asset.name} is gone`} submitLabel="Take it off the list" dirty={form.isDirty} processing={form.processing} onSubmit={() => form.post(route('finance.assets.gone', asset.id), { preserveScroll: true, onSuccess: onClose })}>
            <p className="text-base text-slate-700">Sold, stolen or thrown away. In the books it is worth <MoneyDisplay amount={asset.worth} className="font-semibold" /> now. The difference becomes profit or loss.</p>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Which day?" error={errors.gone_on}><input type="date" max={today()} value={data.gone_on} onChange={(e) => setData('gone_on', e.target.value)} className={input} /></Field>
                <Field label={vatRate > 0 ? 'Sold for, before VAT' : 'Sold for'} error={errors.gone_for} hint="Empty = nothing."><input type="number" min="0" step="0.01" value={data.gone_for} onChange={(e) => setData('gone_for', e.target.value)} className={input} /></Field>
                {vatRate > 0 && <Field label="VAT on it" error={errors.vat}><input type="number" min="0" step="0.01" value={data.vat} onChange={(e) => setData('vat', e.target.value)} className={input} /></Field>}
                {Number(data.gone_for) > 0 && <Bank banks={banks} form={form} label="Money came in" />}
            </div>
            <Field label="Note" error={errors.note}><input value={data.note} maxLength={200} onChange={(e) => setData('note', e.target.value)} className={input} /></Field>
            {errors.form && <p role="alert" className="text-base text-red-700">{errors.form}</p>}
        </RecordDialog>
    );
}

export default function Assets(props) {
    const { assets, filters, branches, departments, banks, vatRate } = props;
    const { can } = useCan();
    const [open, setOpen] = useState(null);
    const onFilter = useListFilter('finance.assets.index', filters);
    const gone = filters.show === 'gone';
    const columns = [
        { key: 'name', label: 'What', sortable: 'name', render: (a) => <><span className="font-semibold text-slate-900">{a.name}</span><span className="block text-sm text-slate-600">{[a.asset_number, a.kind, a.serial].filter(Boolean).join(', ')}</span></> },
        ...(branches.length > 1 || departments.length > 0 ? [{ key: 'where', label: 'Where', render: (a) => [branches.length > 1 && a.branch, a.department].filter(Boolean).join(', ') }] : []),
        { key: 'bought_on', label: 'Bought', sortable: 'bought_on', render: (a) => day(a.bought_on) },
        { key: 'cost', label: 'Price', align: 'right', sortable: 'cost', render: (a) => <MoneyDisplay amount={a.cost} /> },
        { key: 'off', label: 'Written off', align: 'right', render: (a) => <><MoneyDisplay amount={a.off} /><span className="block text-sm text-slate-600">{a.months_done} of {a.months} months</span></> },
        gone ? { key: 'gone', label: 'Gone', align: 'right', render: (a) => <>{day(a.gone_on)}<span className="block text-sm text-slate-600">{a.gone_for ? <>for <MoneyDisplay amount={a.gone_for} /></> : a.gone_note || 'for nothing'}</span></> }
            : { key: 'worth', label: 'Worth now', align: 'right', render: (a) => <MoneyDisplay amount={a.worth} className="font-semibold" /> },
        { key: 'do', label: '', align: 'right', render: (a) => <RowActions label={`More for ${a.name}`} actions={[can('finance.assets.update') && { label: 'Change', onSelect: () => setOpen({ change: a }) }, !gone && can('finance.assets.gone') && { label: 'Sold or thrown away', onSelect: () => setOpen({ gone: a }) }]} /> },
    ];
    return (
        <ModuleLayout navConfig={navConfig} title="Things we own" breadcrumbs={crumbs({ label: 'Things we own' })}>
            <div className="space-y-5">
                <div className="flex flex-wrap items-center gap-4"><p className="min-w-0 flex-1 basis-60 text-base text-slate-700">Cars, lifts, tools and computers that you use for years. Each month a part of the price becomes a cost.</p>{can('finance.assets.store') && <button type="button" onClick={() => setOpen({ add: true })} className={primary}><Plus className="h-5 w-5" />Add something</button>}</div>
                <ListToolbar filters={filters} onFilter={onFilter} searchPlaceholder="Name or number"><Pills label="Which" value={gone ? 'gone' : ''} onPick={(k) => onFilter({ show: k })} items={[['', 'We have it'], ['gone', 'Gone']]} /></ListToolbar>
                <DataTable columns={columns} rows={assets.data} pagination={assets} sorting={{ filters, onFilter }} emptyIcon={Car} emptyTitle={gone ? 'Nothing is gone' : 'Nothing on the list yet'} />
            </div>
            {open?.add && <Add {...props} onClose={() => setOpen(null)} />}
            {open?.change && <Change asset={open.change} departments={departments} onClose={() => setOpen(null)} />}
            {open?.gone && <Gone asset={open.gone} banks={banks} vatRate={vatRate} onClose={() => setOpen(null)} />}
        </ModuleLayout>
    );
}
