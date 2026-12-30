// Shared tender logic — used by the POS TenderDialog and any screen that
// takes payment (order fulfilment). Presentation lives in PaymentPanel.jsx.
import { useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { round2, fmt } from './posMath';

/** To the smallest coin people still use. */
export const toStep = (n, step = 0.01) => round2(Math.round(round2(n) / step) * step);

/** What an amount of the books is in the money of this way to pay, and back. */
export const inWay = (amount, way) => round2(amount * (way?.foreign ? way.rate : 1));
export function fromWay(paid, way, due) {
    if (!way?.foreign) return round2(paid);
    return due !== undefined && inWay(due, way) === round2(paid) ? round2(due) : round2(paid / way.rate);
}

export function accountBlockReason(customer) {
    if (!customer || customer.is_walk_in) return 'Choose an account customer first.';
    if (customer.on_hold) return `${customer.name} is on credit hold.`;
    if (customer.available_credit != null && customer.available_credit <= 0) return `${customer.name} has no credit available.`;
    return null;
}

/**
 * Tender state + maths for one payment capture. `reset` runs when a dialog
 * opens so stale tenders never carry across sales.
 */
export function useTender(total) {
    const { payWays } = usePage().props;
    const ways = payWays?.ways ?? [];
    const step = payWays?.step ?? 0.01;
    const wayOf = (key) => (String(key).startsWith('way:') ? ways.find((w) => `way:${w.id}` === key) ?? null : null);
    const [mode, setMode] = useState('cash');
    const [tendered, setTendered] = useState('');
    const [reference, setReference] = useState('');
    const [split, setSplit] = useState([]);
    const [changeInBase, setChangeInBase] = useState(true);
    const amountRef = useRef(null);

    function reset(initialMode = 'cash') {
        setMode(initialMode);
        setTendered('');
        setReference('');
        setSplit([{ method: 'cash', amount: total, tendered: '', reference: '' }]);
        setChangeInBase(true);
    }

    const way = wayOf(mode);
    const isCash = mode === 'cash' || way?.method === 'cash';
    // What this customer pays, in the money they pay with.
    const due = isCash ? toStep(inWay(total, way), step) : inWay(total, way);
    const cashGiven = tendered === '' ? due : Number(tendered);
    const changeOwn = isCash ? Math.max(0, round2(cashGiven - due)) : 0;
    const change = way?.foreign && changeInBase ? toStep(changeOwn / way.rate, step) : changeOwn;
    // In a split every line is typed in its own money; `worth` is what it pays of the price.
    const worth = [];
    split.forEach((p) => worth.push(fromWay(Number(p.amount || 0), wayOf(p.method), round2(total - worth.reduce((n, v) => n + v, 0)))));
    const splitPaid = round2(worth.reduce((n, v) => n + v, 0));
    const splitBalance = round2(total - splitPaid);
    const splitCash = split.find((p) => p.method === 'cash');
    const splitChange = splitCash && splitCash.tendered !== '' ? Math.max(0, round2(Number(splitCash.tendered) - toStep(splitCash.amount || 0, step))) : 0;

    const setS = (i, field, value) => setSplit((prev) => prev.map((p, idx) => (idx === i ? { ...p, [field]: value } : p)));

    /** Why the submit must stay disabled — null when the tender is clean. */
    function blocker(customer, extra = []) {
        const accountBlocked = accountBlockReason(customer);
        for (const rule of extra) {
            const why = rule();
            if (why) return why;
        }
        if (way?.blocked) return way.blocked;
        if (way?.needs_reference && !reference.trim()) return `Type the reference number of the ${way.name} payment.`;
        if (isCash && cashGiven < due - 0.001) return `Cash received is short by ${way?.symbol ?? ''}${fmt(due - cashGiven)}.`;
        if (mode === 'account' && accountBlocked) return accountBlocked;
        if (mode === 'split') {
            if (split.some((p) => Number(p.amount || 0) <= 0)) return 'Every split line needs an amount — remove blank lines.';
            for (const p of split) {
                const w = wayOf(p.method);
                if (w?.blocked) return w.blocked;
                if (w?.needs_reference && !p.reference.trim()) return `Type the reference number of the ${w.name} payment.`;
            }
            if (Math.abs(splitBalance) > 0.001) return splitBalance > 0 ? `${fmt(splitBalance)} still to allocate.` : `Over-allocated by ${fmt(-splitBalance)}.`;
            if (split.some((p) => p.method === 'account') && accountBlocked) return accountBlocked;
            if (splitCash && splitCash.tendered !== '' && Number(splitCash.tendered) < toStep(splitCash.amount, step)) return 'Cash received is less than the cash portion.';
        }
        return null;
    }

    /** Payment rows in the shape SalesPostingService / fulfil expects. */
    function payments() {
        const paidBy = (w, amount, fc) => ({ method: w.method, way: w.id, amount, amount_fc: w.foreign ? fc : null });
        if (way) return [{ ...paidBy(way, total, inWay(total, way)), tendered: isCash ? cashGiven : null, reference: reference || null, change_in_base: isCash && !!way.foreign && changeInBase }];
        if (mode === 'cash') return [{ method: 'cash', amount: total, tendered: cashGiven, reference: null }];
        if (mode === 'split') {
            return split.map((p, i) => ({
                ...(wayOf(p.method) ? paidBy(wayOf(p.method), worth[i], Number(p.amount)) : { method: p.method, amount: Number(p.amount) }),
                tendered: p.method === 'cash' ? Number(p.tendered === '' ? toStep(p.amount, step) : p.tendered) : null,
                reference: p.reference || null,
            }));
        }
        return [{ method: mode, amount: total, tendered: null, reference: reference || null }];
    }

    return {
        total, mode, setMode, tendered, setTendered, reference, setReference, split, setSplit, setS,
        amountRef, reset, cashGiven, change, splitPaid, splitBalance, splitCash, splitChange,
        blocker, payments, ways, way, wayOf, isCash, due, changeInBase, setChangeInBase, worth,
    };
}
