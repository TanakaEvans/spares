import { useEffect, useState } from 'react';
import axios from 'axios';
import { Head, Link, router } from '@inertiajs/react';
import { CheckCircle2, Download, Loader2, XCircle } from 'lucide-react';
import AppLayout from '@/Layouts/AppLayout';
import { Button } from '@/Components/ui/button';
import { place } from '@/lib/local';

/** Work that goes on behind the screen: how far it is, and what came of it. */
export default function LongWork({ work: first }) {
    const [work, setWork] = useState(first);
    const [here, setHere] = useState(false);
    const open = ['waiting', 'busy'].includes(work.status);

    useEffect(() => setWork(first), [first]);
    useEffect(() => {
        if (!open || here) return undefined;
        const timer = setInterval(() => axios.get(route('work.now', first.id)).then((r) => setWork(r.data)).catch(() => {}), 1500);
        return () => clearInterval(timer);
    }, [open, here, first.id]);

    const doHere = () => { setHere(true); router.post(route('work.here', work.id), {}, { onFinish: () => setHere(false) }); };
    const share = work.of > 0 ? Math.min(100, Math.round((work.done / work.of) * 100)) : null;

    return (
        <AppLayout>
            <Head title={work.title} />
            <div className="mx-auto max-w-2xl p-6">
                <div className="rounded-xl border border-slate-300 bg-white p-6">
                    <h1 className="text-xl font-semibold text-slate-900">{work.title}</h1>
                    {open && (
                        <div className="mt-4" aria-live="polite">
                            <p className="flex items-center gap-2 text-base text-slate-800"><Loader2 className="h-5 w-5 animate-spin text-orange-700" />
                                {here ? 'Busy. Please leave this page open.' : work.status === 'waiting' ? 'It starts in a moment.' : share !== null ? `${work.done.toLocaleString(place())} of ${work.of.toLocaleString(place())} done.` : work.done > 0 ? `${work.done.toLocaleString(place())} done so far.` : 'Busy.'}</p>
                            <div className="mt-3 h-3 overflow-hidden rounded-full bg-slate-200" role="progressbar" aria-valuemin={0} aria-valuemax={100} aria-valuenow={share ?? undefined}>
                                <div className="h-full rounded-full bg-orange-700 transition-all" style={{ width: `${share ?? (work.status === 'busy' ? 15 : 3)}%` }} />
                            </div>
                            {!here && <p className="mt-3 text-base text-slate-700">You can go on with other work. This page stays: come back to it later.</p>}
                            {!here && work.waits > 15 && (
                                <div className="mt-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-base text-amber-900">
                                    <p>It has not started yet. Something else may be busy, or the helper program on the server is not running.</p>
                                    <Button variant="outline" className="mt-3" onClick={doHere}>Do it now and wait</Button>
                                </div>
                            )}
                        </div>
                    )}
                    {work.status === 'done' && (
                        <div className="mt-4">
                            <p className="flex items-center gap-2 text-base text-slate-800"><CheckCircle2 className="h-5 w-5 shrink-0 text-green-700" />{work.words ?? 'It is ready.'}</p>
                            {work.file && <Button asChild className="mt-4"><a href={route('work.file', work.id)}><Download className="h-4 w-4" />Save {work.file}</a></Button>}
                            {!work.file && work.link && <Button asChild className="mt-4"><Link href={work.link}>Go on</Link></Button>}
                        </div>
                    )}
                    {work.status === 'failed' && (
                        <div className="mt-4">
                            <p className="flex items-center gap-2 text-base text-red-800"><XCircle className="h-5 w-5 shrink-0" />{work.words}</p>
                            {work.link && <Button asChild variant="outline" className="mt-4"><Link href={work.link}>Back</Link></Button>}
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
