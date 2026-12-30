import { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { KeyRound, WifiOff } from 'lucide-react';
import RecordDialog from '@/Components/RecordDialog';
import { allSales, getMeta, usable } from '@/offline/store';
import { people, setPin, unlock } from '@/offline/pin';
import { refreshCopy, sendSales } from '@/offline/sync';

const pinBox = 'w-32 min-h-12 rounded-lg border border-slate-400 px-3 text-2xl tracking-widest';

export function PinDialog({ user, open, onClose }) {
    const [pin, setPinText] = useState('');
    const [again, setAgain] = useState('');
    const [busy, setBusy] = useState(false);
    const digits = (set) => (e) => set(e.target.value.replace(/\D/g, ''));
    async function save() {
        setBusy(true);
        await setPin(user, pin);
        setBusy(false); setPinText(''); setAgain(''); onClose(true);
    }
    return (
        <RecordDialog open={open} onClose={() => onClose(false)} title="Your PIN for when the internet is down" description="Four digits, only for this PC. Do not use your bank PIN." processing={busy} submitDisabled={pin.length !== 4 || pin !== again} onSubmit={save}>
            <div className="flex gap-6">
                <label><span className="mb-1 block text-base font-medium text-slate-900">PIN</span><input autoFocus type="password" inputMode="numeric" autoComplete="off" maxLength={4} value={pin} onChange={digits(setPinText)} className={pinBox} /></label>
                <label><span className="mb-1 block text-base font-medium text-slate-900">Same PIN again</span><input type="password" inputMode="numeric" autoComplete="off" maxLength={4} value={again} onChange={digits(setAgain)} className={pinBox} /></label>
            </div>
            {again.length === 4 && pin !== again && <p role="alert" className="text-base text-red-700">The two are not the same.</p>}
        </RecordDialog>
    );
}

let lastBeat = 0; // the layout is made anew on every page; the server need not hear from us each time

/**
 * On a PC that may sell without internet: keeps the price list fresh, sends what was sold,
 * and says so when the internet is down. Does nothing at all on any other PC.
 */
export default function OfflineBand() {
    const user = usePage().props.auth?.user;
    const [till, setTill] = useState(null);
    const [down, setDown] = useState(false);
    const [waiting, setWaiting] = useState(0);
    const [askPin, setAskPin] = useState(false);
    const [pinOpen, setPinOpen] = useState(false);
    const [trouble, setTrouble] = useState(false);
    const busy = useRef(false);

    useEffect(() => {
        if (!usable || !user) return undefined;
        let gone = false; let timer; let stopListening = () => {};
        (async () => {
            const mine = await getMeta('till').catch(() => null);
            if (!mine || gone) return;
            setTill(mine);
            sessionStorage.setItem('till.user', JSON.stringify({ id: user.id, name: user.name }));
            unlock(user.id);
            setAskPin(!(await people()).some((p) => p.id === user.id) && route().current('sales.pos'));
            const work = async () => {
                if (busy.current) return;
                busy.current = true;
                try {
                    const had = (await allSales()).length;
                    if (!had && Date.now() - lastBeat < 45000) return;
                    await sendSales();
                    if (had) router.reload({ only: ['today'] });
                    await refreshCopy();
                    lastBeat = Date.now();
                    setDown(false); setTrouble(false);
                } catch (e) {
                    setDown(!e.response); setTrouble(!!e.response);
                } finally {
                    busy.current = false;
                    setWaiting((await allSales().catch(() => [])).length);
                }
            };
            const lost = () => setDown(true);
            const failed = router.on('exception', () => { lastBeat = 0; work(); });
            window.addEventListener('offline', lost); const found = () => { lastBeat = 0; work(); };
            window.addEventListener('online', found);
            stopListening = () => { failed(); window.removeEventListener('offline', lost); window.removeEventListener('online', found); };
            work(); timer = setInterval(work, 60000);
        })();
        return () => { gone = true; clearInterval(timer); stopListening(); };
    }, [user?.id]);

    const shown = !!till && (down || waiting > 0 || askPin);
    useEffect(() => { // room under the page, so the band never covers a button
        document.body.style.paddingBottom = shown ? '5rem' : '';
        return () => { document.body.style.paddingBottom = ''; };
    }, [shown]);

    if (!till) return null;
    const bar = 'fixed inset-x-0 bottom-0 z-40 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 px-4 py-3 text-base text-white shadow-lg';
    return (
        <>
            {down ? <div role="alert" className={`${bar} bg-slate-900`}><WifiOff className="h-6 w-6" /><strong>No internet. You can keep selling.</strong><a href="/sell-offline" className="inline-flex min-h-11 items-center rounded-lg bg-orange-700 px-5 font-semibold hover:bg-orange-800">Sell without internet</a></div>
                : waiting > 0 ? <div role="status" className={`${bar} bg-slate-900`}>{trouble ? `${waiting} sales on this PC could not be sent. They are safe. Tell the manager.` : `Sending ${waiting} sales made without internet…`}</div>
                : askPin && <div className={`${bar} bg-slate-900`}><KeyRound className="h-5 w-5" />Choose a PIN, so you can sell when the internet is down.<button type="button" onClick={() => setPinOpen(true)} className="min-h-11 rounded-lg bg-orange-700 px-5 font-semibold hover:bg-orange-800">Choose a PIN</button><button type="button" onClick={() => setAskPin(false)} className="min-h-11 px-3 underline">Later</button></div>}
            <PinDialog user={user} open={pinOpen} onClose={(done) => { setPinOpen(false); if (done) setAskPin(false); }} />
        </>
    );
}
