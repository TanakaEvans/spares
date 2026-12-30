import { today } from '@/lib/local';
import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Plus, ShieldAlert, TriangleAlert } from 'lucide-react';
import ModuleLayout from '@/Layouts/ModuleLayout';
import navConfig from '@/nav/system-admin';
import SearchInput from '@/Components/SearchInput';
import { useListFilter } from '@/lib/listFilters';
import WaysToPay from '@/Components/WaysToPay';
import Select from '@/Components/Select';
import FindRows from '@/Components/FindRows';
import ConfirmDialog from '@/Components/ConfirmDialog';

export default function CurrenciesIndex({ currencies, ways, canSwitchBase = false, defaultPaymentMethod = 'cash', rateHistory, filters = {} }) {
    const [switchTo, setSwitchTo] = useState(null);
    const [confirmText, setConfirmText] = useState('');
    const filter = useListFilter('admin.currencies.index', filters);
    const { data, setData, post, processing, errors, reset } = useForm({
        currency_id: '',
        buy_rate: '',
        sell_rate: '',
        rate_date: today(),
    });

    const nonBase = currencies.filter((c) => !c.is_base);
    const activeMissingToday = nonBase.filter((c) => ways.some((w) => w.on && w.currency === c.code) && !c.latest_rate?.is_today);
    const currentBase = currencies.find((c) => c.is_base);

    function confirmSwitchBase() {
        if (!switchTo || confirmText !== switchTo.code) return;
        router.patch(
            route('admin.currencies.set-base', switchTo.id),
            { confirm: switchTo.code },
            {
                preserveScroll: true,
                onFinish: () => { setSwitchTo(null); setConfirmText(''); },
            },
        );
    }

    function submitRate(e) {
        e.preventDefault();
        post(route('admin.currencies.rates.store'), {
            preserveScroll: true,
            onSuccess: () => reset('buy_rate', 'sell_rate'),
        });
    }

    return (
        <ModuleLayout
            navConfig={navConfig}
            title="Ways to pay and rates"
            breadcrumbs={[
                { label: 'My business', href: route('modules.show', 'system-admin') },
                { label: 'Ways to pay and rates' },
            ]}
        >
            <Head title="Ways to pay and rates" />

            <div className="space-y-6">
                {activeMissingToday.length > 0 && (
                    <div className="flex items-center gap-3 rounded-xl bg-amber-50 border border-amber-200 px-5 py-3.5 text-sm text-amber-800">
                        <TriangleAlert className="w-5 h-5 shrink-0" />
                        <span>
                            No rate of <strong>today</strong> yet for:{' '}
                            {activeMissingToday.map((c) => c.code).join(', ')}. Until then the last rate is used, or payment in it is stopped if you chose that in All settings.
                        </span>
                    </div>
                )}

                <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
                    <div className="lg:col-span-2 space-y-6">
                    <WaysToPay ways={ways} currencies={currencies} defaultPaymentMethod={defaultPaymentMethod} />
                    <div className="bg-white rounded-xl shadow-sm border border-slate-100 overflow-hidden">
                        <div className="px-6 pt-5 pb-3 border-b border-slate-100 flex items-start justify-between gap-4">
                            <div>
                                <h2 className="text-base font-semibold text-slate-900">Currencies</h2>
                                <p className="mt-1 text-sm text-slate-600">
                                    The <span className="font-semibold text-orange-700">base currency</span> is the one every price, cost and ledger balance is stored in.{' '}
                                    {canSwitchBase ? (
                                        <>You can still change it — <em>Make base</em> on the row of the one you want. This option disappears the moment the first journal is posted.</>
                                    ) : (
                                        <>It cannot be changed from here because journal entries have already been posted. Changing it after trading starts would misstate every balance on the ledger.</>
                                    )}
                                </p>
                            </div>
                        </div>
                        <FindRows><table className="w-full text-sm">
                            <thead>
                                <tr className="text-left text-xs text-slate-600 border-b border-slate-100">
                                    <th className="px-6 py-3">Currency</th>
                                    <th className="px-3 py-3 text-right">You buy at</th>
                                    <th className="px-3 py-3 text-right">You sell at</th>
                                    <th className="px-3 py-3">Rate date</th>
                                    <th className="px-3 py-3">Status</th>
                                    <th className="px-6 py-3 text-right">Actions</th>
                                </tr>
                            </thead>
                            <tbody className="divide-y divide-slate-50">
                                {currencies.map((c) => (
                                    <tr key={c.id} className="hover:bg-slate-50/60">
                                        <td className="px-6 py-3">
                                            <span className="font-mono font-semibold text-slate-800">{c.code}</span>
                                            <span className="text-slate-600 ml-2">{c.name}</span>
                                            {c.is_base && (
                                                <span className="ml-2 text-xs font-semibold px-1.5 py-0.5 rounded-full bg-orange-100 text-orange-700">
                                                    BASE
                                                </span>
                                            )}
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            {c.is_base ? '—' : c.latest_rate ? c.latest_rate.buy.toFixed(4) : '—'}
                                        </td>
                                        <td className="px-3 py-3 text-right tabular-nums">
                                            {c.is_base ? '—' : c.latest_rate ? c.latest_rate.sell.toFixed(4) : '—'}
                                        </td>
                                        <td className="px-3 py-3">
                                            {c.is_base ? (
                                                <span className="text-slate-500">—</span>
                                            ) : c.latest_rate ? (
                                                <span className={c.latest_rate.is_today ? 'text-green-600 font-medium' : 'text-amber-600'}>
                                                    {c.latest_rate.date}
                                                </span>
                                            ) : (
                                                <span className="text-slate-500">never</span>
                                            )}
                                        </td>
                                        <td className="px-3 py-3">
                                            <span
                                                className={`text-xs font-semibold px-2 py-0.5 rounded-full ${
                                                    c.is_active ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-500'
                                                }`}
                                            >
                                                {c.is_active ? 'Active' : 'Inactive'}
                                            </span>
                                        </td>
                                        <td className="px-6 py-3 text-right">
                                            {!c.is_base && (
                                                <div className="flex items-center gap-3 justify-end">
                                                    {canSwitchBase && c.is_active && (
                                                        <button
                                                            onClick={() => { setSwitchTo(c); setConfirmText(''); }}
                                                            className="text-xs font-medium text-orange-700 hover:text-orange-800"
                                                            title="Make this the base currency"
                                                        >
                                                            Make base
                                                        </button>
                                                    )}
                                                    <button
                                                        onClick={() => router.patch(route('admin.currencies.toggle', c.id), {}, { preserveScroll: true })}
                                                        className="text-xs font-medium text-slate-500 hover:text-orange-600"
                                                    >
                                                        {c.is_active ? 'Deactivate' : 'Activate'}
                                                    </button>
                                                </div>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table></FindRows>
                    </div>

                    </div>

                    <div className="space-y-6">
                        <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-6">
                            <h2 className="text-base font-semibold text-slate-900 mb-4">
                                Rate of the day
                            </h2>
                            <form onSubmit={submitRate} className="space-y-4">
                                <div>
                                    <label htmlFor="rate-currency" className="text-sm font-medium text-slate-700">Currency</label>
                                    <Select
                                        id="rate-currency"
                                        value={data.currency_id}
                                        onChange={(e) => setData('currency_id', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    >
                                        <option value="">Select currency…</option>
                                        {nonBase.filter((c) => c.is_active).map((c) => (
                                            <option key={c.id} value={c.id}>
                                                {c.code} — {c.name}
                                            </option>
                                        ))}
                                    </Select>
                                    {errors.currency_id && <p className="text-xs text-red-600 mt-1">{errors.currency_id}</p>}
                                </div>
                                <div className="grid grid-cols-2 gap-3">
                                    <div>
                                        <label htmlFor="rate-buy" className="text-sm font-medium text-slate-700">You buy at</label>
                                        <input
                                            id="rate-buy"
                                            type="number"
                                            step="0.000001"
                                            value={data.buy_rate}
                                            onChange={(e) => setData('buy_rate', e.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-right tabular-nums"
                                        />
                                        {errors.buy_rate && <p className="text-xs text-red-600 mt-1">{errors.buy_rate}</p>}
                                    </div>
                                    <div>
                                        <label htmlFor="rate-sell" className="text-sm font-medium text-slate-700">You sell at</label>
                                        <input
                                            id="rate-sell"
                                            type="number"
                                            step="0.000001"
                                            value={data.sell_rate}
                                            onChange={(e) => setData('sell_rate', e.target.value)}
                                            className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-right tabular-nums"
                                        />
                                        {errors.sell_rate && <p className="text-xs text-red-600 mt-1">{errors.sell_rate}</p>}
                                    </div>
                                </div>
                                <div>
                                    <label htmlFor="rate-date" className="text-sm font-medium text-slate-700">Rate date</label>
                                    <input
                                        id="rate-date"
                                        type="date"
                                        value={data.rate_date}
                                        max={today()}
                                        onChange={(e) => setData('rate_date', e.target.value)}
                                        className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm"
                                    />
                                    {errors.rate_date && <p className="text-xs text-red-600 mt-1">{errors.rate_date}</p>}
                                </div>
                                <button
                                    type="submit"
                                    disabled={processing || !data.currency_id || !data.buy_rate || !data.sell_rate}
                                    className="w-full inline-flex items-center justify-center gap-2 rounded-lg bg-orange-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-orange-800 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
                                >
                                    <Plus className="w-4 h-4" />
                                    Save the rate
                                </button>
                            </form>
                        </div>

                        <div className="bg-white rounded-xl shadow-sm border border-slate-100 p-6">
                            <h2 className="text-base font-semibold text-slate-900 mb-3">
                                Recent Rates
                            </h2>
                            <SearchInput
                                id="rate-search"
                                value={filters.search ?? ''}
                                onSearch={(s) => filter({ search: s })}
                                placeholder="Filter by currency code…"
                                className="mb-3"
                            />
                            {rateHistory.data.length === 0 ? (
                                <p className="text-sm text-slate-600">No rates yet.</p>
                            ) : (
                                <ul className="divide-y divide-slate-50 text-sm">
                                    {rateHistory.data.map((r) => (
                                        <li key={r.id} className="py-2 flex items-center justify-between">
                                            <span>
                                                <span className="font-mono font-semibold text-slate-700">{r.currency}</span>
                                                <span className="text-slate-600 ml-2">{r.date}</span>
                                            </span>
                                            <span className="tabular-nums text-slate-600">
                                                {r.buy.toFixed(4)} / {r.sell.toFixed(4)}
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                            {rateHistory.last_page > 1 && (
                                <div className="flex gap-1 pt-3 border-t border-slate-50 mt-3">
                                    {rateHistory.links.map((link, i) => link.url ? (
                                        <Link key={i} href={link.url} preserveState preserveScroll
                                            className={`px-2 py-0.5 text-xs rounded ${link.active ? 'bg-orange-700 text-white font-semibold' : 'text-slate-500 hover:bg-slate-100'}`}
                                            dangerouslySetInnerHTML={{ __html: link.label }} />
                                    ) : <span key={i} className="px-2 py-0.5 text-xs text-slate-500" dangerouslySetInnerHTML={{ __html: link.label }} />)}
                                </div>
                            )}
                        </div>
                    </div>
                </div>
            </div>

            {switchTo && (
                <div className="fixed inset-0 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-label="Change base currency">
                    <div className="absolute inset-0 bg-slate-900/50" onClick={() => setSwitchTo(null)} />
                    <div className="relative w-full max-w-md rounded-xl bg-white shadow-xl p-6">
                        <div className="flex items-start gap-3">
                            <div className="shrink-0 w-10 h-10 rounded-full bg-orange-100 flex items-center justify-center">
                                <ShieldAlert className="w-5 h-5 text-orange-700" />
                            </div>
                            <div>
                                <h2 className="text-lg font-semibold text-slate-900">
                                    Make {switchTo.code} the base currency?
                                </h2>
                                <p className="mt-2 text-sm text-slate-700">
                                    All ledgers, prices and costs will post in <strong>{switchTo.code}</strong> from now on.
                                    {currentBase && <> The current base is <strong>{currentBase.code}</strong>.</>}
                                </p>
                                <p className="mt-2 text-sm text-slate-700">
                                    This is only possible because no journals have been posted yet. The option disappears the moment the first journal is written.
                                </p>
                            </div>
                        </div>
                        <div className="mt-4">
                            <label htmlFor="confirm-code" className="text-sm font-medium text-slate-700">
                                Type <span className="font-mono font-semibold">{switchTo.code}</span> to confirm
                            </label>
                            <input
                                id="confirm-code"
                                autoFocus
                                value={confirmText}
                                onChange={(e) => setConfirmText(e.target.value.toUpperCase())}
                                className="mt-1 w-full rounded-lg border border-slate-300 px-3 py-2 text-sm font-mono"
                            />
                        </div>
                        <div className="mt-5 flex justify-end gap-2">
                            <button
                                type="button"
                                onClick={() => { setSwitchTo(null); setConfirmText(''); }}
                                className="px-4 py-2 text-sm font-medium text-slate-700 rounded-lg hover:bg-slate-100"
                            >
                                Cancel
                            </button>
                            <button
                                type="button"
                                disabled={confirmText !== switchTo.code}
                                onClick={confirmSwitchBase}
                                className="px-4 py-2 text-sm font-medium text-white bg-orange-700 rounded-lg hover:bg-orange-800 disabled:opacity-40 disabled:cursor-not-allowed"
                            >
                                Make {switchTo.code} the base
                            </button>
                        </div>
                    </div>
                </div>
            )}
        </ModuleLayout>
    );
}
