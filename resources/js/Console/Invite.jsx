import { useForm } from '@inertiajs/react';
import { Fields, Front, Submit } from './kit';

export default function Invite({ token, valid, person, secret, qr }) {
    const { data, setData, post, processing, errors } = useForm({ password: '', password_confirmation: '', code: '' });
    if (!valid) return <Front title="This link no longer works"><p>Ask the owner of the console for a new one.</p></Front>;
    return (
        <Front title={`Welcome, ${person.name}`}>
            <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); post(route('invite.accept', token)); }}>
                <p className="text-slate-700">You sign in as <strong>{person.email}</strong>.</p>
                <Fields fields={[{ name: 'password', label: 'Choose a password (12 or more letters and numbers)', type: 'password', required: true }, { name: 'password_confirmation', label: 'Type it again', type: 'password', required: true }]} data={data} setData={setData} errors={errors} />
                <p className="pt-2 text-slate-700">Now open an authenticator app on your phone (Google Authenticator, Microsoft Authenticator or similar) and scan this:</p>
                <img src={qr} alt="Code to scan with your phone" className="mx-auto h-52 w-52" />
                <p className="break-all text-sm text-slate-600">Cannot scan? Type this in the app: {secret}</p>
                <Fields fields={[{ name: 'code', label: 'The six numbers the app shows', required: true }]} data={data} setData={setData} errors={errors} />
                <Submit processing={processing}>Start</Submit>
            </form>
        </Front>
    );
}
