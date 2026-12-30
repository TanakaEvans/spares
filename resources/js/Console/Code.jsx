import { useForm } from '@inertiajs/react';
import { Front, Submit, input } from './kit';

export default function Code() {
    const { data, setData, post, processing, errors } = useForm({ code: '' });
    return (
        <Front title="Code from your phone">
            <form onSubmit={(e) => { e.preventDefault(); post(route('code.check'), { onError: () => setData('code', '') }); }}>
                <label className="block text-base text-slate-800">The six numbers in your authenticator app, or a recovery code
                    <input autoFocus autoComplete="one-time-code" value={data.code} onChange={(e) => setData('code', e.target.value)} required className={`${input} text-xl tracking-widest`} /></label>
                {errors.code && <p role="alert" className="mt-1 text-sm text-red-700">{errors.code}</p>}
                <Submit processing={processing}>Sign in</Submit>
            </form>
        </Front>
    );
}
