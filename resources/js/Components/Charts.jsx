import { useState } from 'react';
import MoneyDisplay from '@/Components/MoneyDisplay';

// Lightweight inline-SVG charts — no external dependency, theme-consistent.
const money = (n) => Number(n || 0).toLocaleString(undefined, { minimumFractionDigits: 0, maximumFractionDigits: 0 });

export function StatTile({ label, value, sub, tone = 'slate', money: isMoney = false }) {
    const tones = {
        slate: 'text-slate-900', emerald: 'text-emerald-600', orange: 'text-orange-600',
        red: 'text-red-600', blue: 'text-blue-600',
    };
    return (
        <div className="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div className="text-sm font-medium text-slate-700">{label}</div>
            <div className={`mt-1 whitespace-nowrap font-heading text-xl font-semibold tabular-nums ${tones[tone] ?? tones.slate}`}>
                {isMoney ? <MoneyDisplay amount={value} /> : value}
            </div>
            {sub && <div className="mt-0.5 text-xs text-slate-600">{sub}</div>}
        </div>
    );
}

/** Vertical bar chart. data: [{label, value}]. */
export function Bars({ data, height = 180, color = '#ea580c', format = money }) {
    const max = Math.max(1, ...data.map((d) => Math.abs(d.value)));
    const w = 100 / Math.max(1, data.length);
    return (
        <svg viewBox={`0 0 100 ${height / 3}`} className="w-full" style={{ height }} preserveAspectRatio="none" role="img">
            {data.map((d, i) => {
                const h = (Math.abs(d.value) / max) * (height / 3 - 12);
                return (
                    <g key={i}>
                        <rect x={i * w + w * 0.15} y={height / 3 - 8 - h} width={w * 0.7} height={Math.max(0.5, h)} rx="0.6" fill={color} opacity={0.85} />
                    </g>
                );
            })}
        </svg>
    );
}

/** Bars with axis labels below (for small category counts). */
export function LabelledBars({ data, color = '#ea580c' }) {
    const max = Math.max(1, ...data.map((d) => Math.abs(d.value)));
    return (
        <div className="flex items-end gap-2" style={{ height: 160 }}>
            {data.map((d, i) => (
                <div key={i} className="flex-1 flex flex-col items-center justify-end gap-1 h-full">
                    <span className="text-xs tabular-nums text-slate-500">{money(d.value)}</span>
                    <div className="w-full rounded-t" style={{ height: `${(Math.abs(d.value) / max) * 100}%`, background: color, opacity: 0.85, minHeight: 2 }} />
                    <span className="text-xs text-slate-600 text-center truncate w-full">{d.label}</span>
                </div>
            ))}
        </div>
    );
}

/** Two-series line chart (e.g. this year vs last year). */
export function LineChart({ data, series, height = 200 }) {
    const W = 320;
    const H = 100;
    const pad = 6;
    const all = data.flatMap((d) => series.map((s) => d[s.key] ?? 0));
    const max = Math.max(1, ...all);
    const stepX = (W - pad * 2) / Math.max(1, data.length - 1);
    const y = (v) => H - pad - (v / max) * (H - pad * 2);

    return (
        <div>
            <svg viewBox={`0 0 ${W} ${H}`} className="w-full" style={{ height }} role="img">
                {[0.25, 0.5, 0.75].map((f) => (
                    <line key={f} x1={pad} x2={W - pad} y1={pad + f * (H - pad * 2)} y2={pad + f * (H - pad * 2)} stroke="#d5dde8" strokeWidth="0.5" />
                ))}
                {series.map((s) => (
                    <polyline key={s.key} fill="none" stroke={s.color} strokeWidth="1.5" strokeLinejoin="round"
                        points={data.map((d, i) => `${pad + i * stepX},${y(d[s.key] ?? 0)}`).join(' ')} />
                ))}
            </svg>
            <div className="mt-2 flex items-center justify-between text-xs text-slate-600">
                {data.map((d, i) => <span key={i}>{d.month ?? d.label}</span>)}
            </div>
            <div className="mt-1 flex gap-4 text-xs">
                {series.map((s) => (
                    <span key={s.key} className="inline-flex items-center gap-1.5 text-slate-500">
                        <span className="inline-block w-3 h-0.5 rounded" style={{ background: s.color }} /> {s.label}
                    </span>
                ))}
            </div>
        </div>
    );
}

/**
 * Horizontal ranking bars (top parts, top customers).
 * `renderLabel(row)` lets callers render the label as an entity link (UI-13)
 * instead of plain text; omitted, the label renders as before.
 */
export function HBarList({ data, labelKey, valueKey, isMoney = true, renderLabel }) {
    const max = Math.max(1, ...data.map((d) => Math.abs(d[valueKey])));
    return (
        <div className="space-y-1.5">
            {data.map((d, i) => (
                <div key={i} className="flex items-center gap-2 text-sm">
                    <span className="w-40 truncate text-slate-600">{renderLabel ? renderLabel(d) : d[labelKey]}</span>
                    <div className="flex-1 bg-slate-100 rounded h-3 overflow-hidden">
                        <div className="h-full bg-orange-500/80 rounded" style={{ width: `${(Math.abs(d[valueKey]) / max) * 100}%` }} />
                    </div>
                    <span className="w-20 text-right tabular-nums text-slate-700">
                        {isMoney ? <MoneyDisplay amount={d[valueKey]} /> : d[valueKey]}
                    </span>
                </div>
            ))}
            {data.length === 0 && <p className="text-sm text-slate-600 py-4 text-center">No data for this range.</p>}
        </div>
    );
}

export const IN_COLOR = '#2563eb';
export const OUT_COLOR = '#ea580c';

/** Money in and out side by side per week. Every bar carries its amount, so no value depends on hovering. */
export function InOutBars({ weeks }) {
    const max = Math.max(1, ...weeks.flatMap((w) => [w.in, w.out]));
    const bar = (value, color, name) => (
        <div className="flex items-center gap-2" title={`${name}: ${money(value)}`}>
            <div className="h-3 min-w-[2px] rounded-r" style={{ width: `${(value / max) * 65}%`, background: color }} />
            <span className="text-sm text-slate-700"><MoneyDisplay amount={value} decimals={0} /></span>
        </div>
    );
    return (
        <div>
            <div className="mb-3 flex gap-5 text-sm text-slate-700">
                {[['In', IN_COLOR], ['Out', OUT_COLOR]].map(([l, c]) => <span key={l} className="inline-flex items-center gap-2"><span className="h-3 w-3 rounded-sm" style={{ background: c }} />{l}</span>)}
            </div>
            <ul className="space-y-3">
                {weeks.map((w) => (
                    <li key={w.label} className="flex items-center gap-3">
                        <span className="w-14 shrink-0 text-sm text-slate-600">{w.label}</span>
                        <div className="min-w-0 flex-1 space-y-0.5">{bar(w.in, IN_COLOR, 'In')}{bar(w.out, OUT_COLOR, 'Out')}</div>
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** One balance over time, with the nothing-left line and the lowest day marked. */
export function BalanceLine({ days, lowest }) {
    const [at, setAt] = useState(null);
    const W = 600; const H = 170; const top = 16; const bottom = 24;
    const values = days.map((d) => d.balance);
    const max = Math.max(0, ...values); const min = Math.min(0, ...values);
    const x = (i) => 8 + (i / Math.max(1, days.length - 1)) * (W - 16);
    const y = (v) => top + ((max - v) / Math.max(1, max - min)) * (H - top - bottom);
    const low = days.findIndex((d) => d.date === lowest.date);
    const shown = at ?? low;
    const move = (e) => {
        const box = e.currentTarget.getBoundingClientRect();
        setAt(Math.max(0, Math.min(days.length - 1, Math.round(((e.clientX - box.left) / box.width) * (days.length - 1)))));
    };
    return (
        <figure className="max-w-3xl">
            <figcaption className="mb-1 text-base text-slate-700">{at === null ? 'Lowest: ' : ''}<strong>{days[shown]?.label}</strong>, <MoneyDisplay amount={days[shown]?.balance} decimals={0} className="font-semibold" /></figcaption>
            <svg viewBox={`0 0 ${W} ${H}`} className="w-full touch-none" role="img" aria-label={`Money expected over the next 30 days, lowest on ${days[low]?.label}`} onPointerMove={move} onPointerLeave={() => setAt(null)}>
                <line x1="8" x2={W - 8} y1={y(0)} y2={y(0)} stroke="#cbd5e1" />
                <polyline fill="none" stroke={IN_COLOR} strokeWidth="2" strokeLinejoin="round" points={days.map((d, i) => `${x(i)},${y(d.balance)}`).join(' ')} />
                {at !== null && <line x1={x(at)} x2={x(at)} y1={top} y2={H - bottom} stroke="#94a3b8" />}
                <circle cx={x(shown)} cy={y(days[shown]?.balance ?? 0)} r="5" fill={IN_COLOR} stroke="#fff" strokeWidth="2" />
                {[0, 10, 20, 30].map((i) => days[i] && <text key={i} x={x(i)} y={H - 6} fontSize="13" fill="#475569" textAnchor={i === 0 ? 'start' : i === 30 ? 'end' : 'middle'}>{days[i].label}</text>)}
            </svg>
        </figure>
    );
}
