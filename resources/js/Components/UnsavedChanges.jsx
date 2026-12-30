import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import ConfirmDialog from '@/Components/ConfirmDialog';

/**
 * Asks before leaving a form with typing that is not saved yet. `when` is
 * usually useForm's isDirty. Saving (any non-GET visit) and background
 * reloads pass through.
 */
export default function UnsavedChanges({ when }) {
    const [target, setTarget] = useState(null);
    const allow = useRef(false);

    useEffect(() => {
        if (!when) return undefined;
        const stop = router.on('before', (event) => {
            const { visit } = event.detail;
            if (allow.current || visit.prefetch || visit.method !== 'get' || visit.only?.length > 0) return undefined;
            setTarget(visit.url.href ?? String(visit.url));
            return false;
        });
        const warn = (e) => { e.preventDefault(); e.returnValue = ''; };
        window.addEventListener('beforeunload', warn);
        return () => { stop(); window.removeEventListener('beforeunload', warn); };
    }, [when]);

    return (
        <ConfirmDialog
            open={target !== null}
            title="Leave without saving?"
            message="What you typed on this page has not been saved yet."
            cancelLabel="Stay here"
            confirmLabel="Leave without saving"
            destructive
            onCancel={() => setTarget(null)}
            onConfirm={() => { allow.current = true; router.visit(target); }}
        />
    );
}
