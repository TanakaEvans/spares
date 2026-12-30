import { place } from '@/lib/local';
import { Link } from '@inertiajs/react';
import {
    BarChart3, Car, ChevronRight, ClipboardCheck, FileText, HandCoins, PackageCheck,
    RefreshCw, ScanBarcode, Search, Undo2, Upload, Users,
} from 'lucide-react';
import ApprovalList from '@/Components/ApprovalList';
import { Card } from '@/Components/MyBusiness';
import MoneyDisplay from '@/Components/MoneyDisplay';
import WaitingList from '@/Components/WaitingList';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { home } from '@/nav';

const ICONS = {
    sell: ScanBarcode, receive: PackageCheck, order: RefreshCw, find: Search, report: BarChart3, upload: Upload,
    money: HandCoins, people: Users, check: ClipboardCheck, document: FileText, return: Undo2, car: Car,
};

/** Home: this person's everyday tasks as large buttons, then what is waiting for them. */
export default function Dashboard({ auth, tasks = [], waiting = [], money = null, approvals = [], workshop = null }) {
    const today = new Date().toLocaleDateString(place(), { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    return (
        <ModuleLayout navConfig={home} title="Home" breadcrumbs={[{ label: 'Home' }]}>
            <div className="space-y-8">
                <div>
                    <h1 className="text-3xl font-semibold text-slate-900">Hello, {auth?.user?.name}</h1>
                    <p className="mt-1 text-base text-slate-600">{today}. What do you want to do?</p>
                </div>

                {tasks.length > 0 ? (
                    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        {tasks.map((task) => {
                            const Icon = ICONS[task.icon] ?? FileText;
                            return (
                                <Link key={task.label} href={route(task.route)}
                                    className="flex min-h-24 items-center gap-4 rounded-xl border-2 border-slate-200 bg-white p-5 text-xl font-bold text-slate-900 outline-none hover:border-orange-600 focus-visible:border-orange-600">
                                    <span className="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-orange-800 text-white"><Icon className="h-6 w-6" /></span>
                                    {task.label}
                                </Link>
                            );
                        })}
                    </div>
                ) : (
                    <p className="rounded-xl border border-slate-200 bg-white p-6 text-base text-slate-700">You have no screens yet. Ask the person who manages logins to give your role access.</p>
                )}

                {money && (
                    <Link href={route('finance.today')} className="flex flex-wrap items-center gap-x-8 gap-y-2 rounded-xl border border-slate-200 bg-white px-5 py-4 text-base text-slate-700 hover:border-orange-600">
                        <span>We have <MoneyDisplay amount={money.have} decimals={0} className="text-lg font-semibold text-slate-900" /></span>
                        <span>Owed to us <MoneyDisplay amount={money.owed} decimals={0} className="text-lg font-semibold text-slate-900" />{money.late > 0 && <span className="text-red-700">, <MoneyDisplay amount={money.late} decimals={0} /> late</span>}</span>
                        <span>We owe <MoneyDisplay amount={money.owe} decimals={0} className="text-lg font-semibold text-slate-900" /></span>
                        <ChevronRight className="ml-auto h-5 w-5 text-slate-500" />
                    </Link>
                )}

                {approvals.length > 0 && <Card title="Waiting for my approval"><ApprovalList items={approvals} /></Card>}

                {workshop && (
                    <Link href={route('workshop.dashboard')} className="flex flex-wrap items-center gap-x-8 gap-y-2 rounded-xl border border-slate-200 bg-white px-5 py-4 text-base text-slate-700 hover:border-orange-600">
                        <strong className="font-semibold text-slate-900">Workshop</strong>
                        {[['cars here', workshop.here], ['late', workshop.late, 'text-red-700'], ['wait for the customer', workshop.waiting], ['to check', workshop.quality], ['ready', workshop.ready]].map(([label, n, tone]) => (
                            <span key={label} className={n > 0 && tone ? tone : ''}><strong className="text-lg font-semibold tabular-nums">{n}</strong> {label}</span>
                        ))}
                        <ChevronRight className="ml-auto h-5 w-5 text-slate-500" />
                    </Link>
                )}

                {waiting.length > 0 && (
                    <section>
                        <h2 className="mb-3 text-xl font-semibold text-slate-900">Waiting for you</h2>
                        <WaitingList items={waiting} />
                    </section>
                )}
            </div>
        </ModuleLayout>
    );
}
