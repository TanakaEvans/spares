import { useCallback, useEffect, useRef, useState } from 'react';
import { Camera, ImageUp, Search, X } from 'lucide-react';
import { input, primary, quiet } from '@/Components/MyBusiness';

const KINDS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128', 'code_39', 'itf', 'qr_code'];
const live = () => typeof navigator !== 'undefined' && window.isSecureContext && !!navigator.mediaDevices?.getUserMedia;

/** Android reads codes by itself; for other phones the reader is loaded when somebody scans. */
async function builtIn() {
    if (!('BarcodeDetector' in window)) return null;
    const known = await window.BarcodeDetector.getSupportedFormats().catch(() => []);
    const kinds = KINDS.filter((k) => known.includes(k));
    return kinds.includes('ean_13') && kinds.includes('code_128') ? new window.BarcodeDetector({ formats: kinds }) : null;
}
const loaded = async () => new (await import('@zxing/library')).BrowserMultiFormatReader(undefined, 150);

/** A code from the camera, a photo, a hand scanner or typing. */
export default function Scanner({ onCode, label = 'Scan or type a part', busy = false }) {
    const [open, setOpen] = useState(false);
    const [said, setSaid] = useState(null);
    const [text, setText] = useState('');
    const photo = useRef(null);
    const found = useCallback((code) => { setOpen(false); setSaid(null); navigator.vibrate?.(80); onCode(code.trim()); }, [onCode]);

    async function read(e) {
        const file = e.target.files[0];
        e.target.value = '';
        if (!file) return;
        setSaid('Reading the photo…');
        const url = URL.createObjectURL(file);
        try {
            const own = await builtIn();
            const code = own ? (await own.detect(await createImageBitmap(file)))[0]?.rawValue : (await (await loaded()).decodeFromImageUrl(url)).getText();
            if (!code) throw new Error('none');
            found(code);
        } catch {
            setSaid('No code was found in this photo. Hold the phone closer and straight, and try again.');
        }
        URL.revokeObjectURL(url);
    }

    return (
        <div className="space-y-3">
            {open && <Live onCode={found} onClose={() => setOpen(false)} onFail={(why) => { setOpen(false); setSaid(why); }} />}
            {!open && (live()
                ? <button type="button" disabled={busy} className={`${primary} !min-h-14 w-full text-lg`} onClick={() => { setSaid(null); setOpen(true); }}><Camera className="h-6 w-6" />Scan with the camera</button>
                : <button type="button" disabled={busy} className={`${primary} !min-h-14 w-full text-lg`} onClick={() => photo.current.click()}><ImageUp className="h-6 w-6" />Take a photo of the code</button>)}
            <input ref={photo} type="file" hidden accept="image/*" capture="environment" onChange={read} aria-label="Photo of the code" />
            <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); if (text.trim()) { onCode(text.trim()); setText(''); } }}>
                <input value={text} onChange={(e) => setText(e.target.value)} placeholder={label} aria-label={label} autoComplete="off" autoCapitalize="characters" enterKeyHint="search" className={`${input} !min-h-12`} />
                <button disabled={busy || !text.trim()} className={quiet} aria-label="Find"><Search className="h-5 w-5" /></button>
            </form>
            {said && <p role="status" className="text-base text-slate-800">{said}</p>}
        </div>
    );
}

function Live({ onCode, onClose, onFail }) {
    const video = useRef(null);
    const say = useRef({ onCode, onFail });
    useEffect(() => { say.current = { onCode, onFail }; });
    useEffect(() => {
        let stream; let timer; let reader; let over = false;
        const hit = (code) => { if (!over && code) { over = true; say.current.onCode(code); } };
        (async () => {
            try {
                stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 } }, audio: false });
                if (over) return stream.getTracks().forEach((t) => t.stop());
                video.current.srcObject = stream;
                await video.current.play();
                const own = await builtIn();
                if (over) return undefined;
                if (own) {
                    const look = async () => {
                        if (over) return;
                        hit((await own.detect(video.current).catch(() => []))[0]?.rawValue);
                        timer = setTimeout(look, 150);
                    };
                    look();
                } else {
                    reader = await loaded();
                    if (!over) reader.decodeFromStream(stream, video.current, (r) => r && hit(r.getText()));
                }
            } catch (e) {
                if (!over) say.current.onFail(e.name === 'NotAllowedError' ? 'The camera is not allowed. Allow it in the settings of the browser, or type the number.' : 'The camera did not start. Type the number, or use a hand scanner.');
            }
            return undefined;
        })();
        return () => { over = true; clearTimeout(timer); reader?.reset(); stream?.getTracks().forEach((t) => t.stop()); };
    }, []);
    return (
        <div className="relative overflow-hidden rounded-xl bg-black">
            <video ref={video} muted playsInline className="h-64 w-full object-cover" aria-label="What the camera sees" />
            <div className="pointer-events-none absolute inset-x-8 top-1/2 h-0.5 bg-orange-500" />
            <button type="button" onClick={onClose} className={`${quiet} absolute right-2 top-2`}><X className="h-5 w-5" />Stop</button>
        </div>
    );
}

/** A number with big buttons, for thumbs. */
export function HowMany({ value, onChange, label }) {
    const n = Number(value) || 0;
    const big = 'inline-flex h-16 w-16 shrink-0 items-center justify-center rounded-xl border border-slate-400 bg-white text-3xl font-medium text-slate-900 active:bg-slate-100';
    return (
        <div className="flex items-center gap-3">
            <button type="button" aria-label="One less" className={big} onClick={() => onChange(String(Math.max(0, n - 1)))}>−</button>
            <input type="number" inputMode="decimal" min="0" step="any" aria-label={label} value={value} onFocus={(e) => e.target.select()} onChange={(e) => onChange(e.target.value)} className={`${input} !h-16 text-center !text-3xl font-semibold tabular-nums`} />
            <button type="button" aria-label="One more" className={big} onClick={() => onChange(String(n + 1))}>+</button>
        </div>
    );
}
