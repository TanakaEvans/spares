import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, House, Lock } from 'lucide-react';

/** Shown when a person opens a page their role does not include. */
export default function Unauthorized({ routeDescription }) {
    return (
        <div className="flex min-h-screen items-center justify-center bg-slate-100 p-4">
            <Head title="You cannot open this page" />
            <main className="w-full max-w-lg rounded-xl border border-slate-200 bg-white p-8 text-center shadow-sm">
                <div className="mx-auto mb-5 flex h-16 w-16 items-center justify-center rounded-full bg-orange-100">
                    <Lock className="h-8 w-8 text-orange-700" />
                </div>
                <h1 className="text-2xl font-semibold text-slate-900">You cannot open this page</h1>
                <p className="mt-2 text-base text-slate-700">Your role does not include it. If you need it for your work, ask the owner or manager to allow it.</p>
                {routeDescription && (
                    <p className="mt-4 rounded-lg bg-slate-100 px-4 py-3 text-sm text-slate-700">
                        You tried to open: <span className="font-semibold text-slate-900">{routeDescription}</span>
                    </p>
                )}
                <div className="mt-6 flex flex-wrap justify-center gap-3">
                    <Link href={route('dashboard')} className="inline-flex items-center gap-2 rounded-lg border border-slate-300 bg-white px-5 py-2.5 text-base font-medium text-slate-800 hover:bg-slate-50">
                        <House className="h-5 w-5" /> Home
                    </Link>
                    <button type="button" onClick={() => window.history.back()} className="inline-flex items-center gap-2 rounded-lg bg-orange-700 px-5 py-2.5 text-base font-medium text-white hover:bg-orange-800">
                        <ArrowLeft className="h-5 w-5" /> Go back
                    </button>
                </div>
            </main>
        </div>
    );
}
