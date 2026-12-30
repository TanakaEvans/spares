/** Hours sold, hours on jobs and hours at work. `first` writes the first column. */
export default function ClockFigures({ rows, first, label }) {
    const head = 'px-3 py-2 text-right font-medium';
    const num = 'px-3 py-2 text-right tabular-nums';
    const pct = (n) => (n === null ? '—' : `${n}%`);
    if (rows.length === 0) return <p className="text-base text-slate-800">No times in these days.</p>;
    return (
        <>
            <div className="overflow-x-auto">
                <table className="w-full min-w-[34rem] text-base text-slate-900">
                    <thead><tr className="border-b border-slate-300 text-sm text-slate-800"><th className="px-3 py-2 text-left font-medium">{label}</th><th className={head}>Hours sold</th><th className={head}>Hours on jobs</th><th className={head}>Hours at work</th><th className={head}>Speed</th><th className={head}>Busy</th></tr></thead>
                    <tbody className="divide-y divide-slate-200">
                        {rows.map((r, i) => (
                            <tr key={r.week ?? r.id ?? i}><td className="px-3 py-2">{first(r)}{r.guessed && ' *'}</td><td className={num}>{r.sold}</td><td className={num}>{r.on_jobs}</td><td className={num}>{r.at_work}</td><td className={num}>{pct(r.efficiency)}</td><td className={num}>{pct(r.use_of_time)}</td></tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <p className="mt-3 text-sm text-slate-700">Speed: hours sold for each hour worked on finished jobs. 100% is exactly the time you charge for. Busy: how much of the day was spent on jobs.{rows.some((r) => r.guessed) && ' * Somebody forgot to press stop, so a normal day was counted.'}</p>
        </>
    );
}
