import { useForm } from '@inertiajs/react';
import { Front, input, primary } from './kit';

export default function Welcome({ token, name, login, customer }) {
    const { data, setData, post, processing, errors } = useForm({ password: '', password_confirmation: '' });
    return (
        <Front title={`Welcome, ${name}`}>
            <p>Choose a password. Then you can look up parts and prices for {customer}, and order.</p>
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); post(route('choose', token)); }}>
                <p>Next time you log in with <b className="font-semibold">{login}</b>.</p>
                <input type="hidden" autoComplete="username" value={login} readOnly />
                <label className="block font-medium">New password<input id="password" type="password" autoFocus autoComplete="new-password" value={data.password} onChange={(e) => setData('password', e.target.value)} className={`${input} mt-1`} /></label>
                <label className="block font-medium">The same again<input id="again" type="password" autoComplete="new-password" value={data.password_confirmation} onChange={(e) => setData('password_confirmation', e.target.value)} className={`${input} mt-1`} /></label>
                {errors.password && <p role="alert" className="text-red-800">{errors.password}</p>}
                <button disabled={processing || !data.password} className={`${primary} w-full`}>Save and start</button>
            </form>
        </Front>
    );
}
