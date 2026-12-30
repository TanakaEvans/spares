import { useForm } from '@inertiajs/react';
import { Front, input, primary } from './kit';

export default function Login() {
    const { data, setData, post, processing, errors, reset } = useForm({ login: '', password: '' });
    return (
        <Front title="Log in to order">
            <form className="space-y-4" onSubmit={(e) => { e.preventDefault(); post(route('enter'), { onFinish: () => reset('password') }); }}>
                <label className="block font-medium">Your email address or cell number<input id="login" autoFocus autoComplete="username" autoCapitalize="none" value={data.login} onChange={(e) => setData('login', e.target.value)} className={`${input} mt-1`} /></label>
                <label className="block font-medium">Password<input id="password" type="password" autoComplete="current-password" value={data.password} onChange={(e) => setData('password', e.target.value)} className={`${input} mt-1`} /></label>
                {errors.login && <p role="alert" className="text-red-800">{errors.login}</p>}
                <button disabled={processing || !data.login || !data.password} className={`${primary} w-full`}>{processing ? 'One moment…' : 'Log in'}</button>
            </form>
            <p className="text-slate-800">Forgotten your password, or no login yet? Ask us. We send you a link.</p>
        </Front>
    );
}
