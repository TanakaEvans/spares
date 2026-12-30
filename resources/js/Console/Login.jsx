import { useForm } from '@inertiajs/react';
import { Fields, Front, Submit } from './kit';

export default function Login() {
    const { data, setData, post, processing, errors } = useForm({ email: '', password: '' });
    return (
        <Front title="Sign in">
            <form className="space-y-3" onSubmit={(e) => { e.preventDefault(); post(route('login.password')); }}>
                <Fields fields={[{ name: 'email', label: 'Email', type: 'email', required: true }, { name: 'password', label: 'Password', type: 'password', required: true }]} data={data} setData={setData} errors={errors} />
                <Submit processing={processing}>Next</Submit>
            </form>
        </Front>
    );
}
