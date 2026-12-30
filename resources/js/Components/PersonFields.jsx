import FormField from '@/Components/FormField';
import MoreFields from '@/Components/MoreFields';
import { input } from '@/Components/MyBusiness';
import Select from '@/Components/Select';

/** Who somebody is, what they do and where. The same on Add a person and on their own page. */
export default function PersonFields({ form, roles, branches, disabled = false, emailNeeded = false }) {
    const { data, setData, errors } = form;
    const role = roles.find((r) => String(r.id) === String(data.role_id));
    const toggle = (id) => setData('branches', data.branches.includes(id) ? data.branches.filter((b) => b !== id) : [...data.branches, id]);
    return (
        <fieldset disabled={disabled} className="space-y-5">
            <div className="grid gap-4 md:grid-cols-2">
                <FormField label="Name" htmlFor="p-name" required error={errors.name}><input id="p-name" value={data.name} onChange={(e) => setData('name', e.target.value)} autoComplete="off" className={input} /></FormField>
                <FormField label={emailNeeded ? 'Email' : 'Email (if they have one)'} htmlFor="p-email" required={emailNeeded} error={errors.email}><input id="p-email" type="email" value={data.email ?? ''} onChange={(e) => setData('email', e.target.value)} autoComplete="off" className={input} /></FormField>
            </div>
            <FormField label="What does this person do?" htmlFor="p-role" required error={errors.role_id} help={role?.description}>
                <Select id="p-role" value={data.role_id ?? ''} onChange={(e) => setData('role_id', e.target.value)} className={input}><option value="">Choose…</option>{roles.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}</Select>
            </FormField>
            {branches.length > 1 && !role?.all_branches && (
                <fieldset><legend className="mb-1 text-base font-medium text-slate-800">Where do they work?</legend>
                    <ul className="divide-y divide-slate-100 rounded-lg border border-slate-300">{branches.map((b) => {
                        const home = Number(data.home) === b.id;
                        const on = home || data.branches.includes(b.id);
                        return (
                            <li key={b.id} className="flex min-h-12 flex-wrap items-center gap-3 px-3">
                                <label className="flex min-h-11 flex-1 items-center gap-3 text-base"><input type="checkbox" checked={on} disabled={home} onChange={() => toggle(b.id)} className="h-5 w-5 accent-orange-700" />{b.name}</label>
                                {home ? <span className="text-base font-medium text-green-800">Starts here</span> : on && <button type="button" onClick={() => setData({ ...data, home: b.id, branches: [...new Set([...data.branches, Number(data.home)])] })} className="min-h-11 text-base font-medium text-orange-800 underline">Start here</button>}
                            </li>
                        );
                    })}</ul>
                    {(errors.branches || errors.home) && <p role="alert" className="mt-1 text-sm text-red-700">{errors.branches ?? errors.home}</p>}
                </fieldset>
            )}
            <MoreFields label="Username"><FormField label="Username" htmlFor="p-user" error={errors.username} help="Leave empty and we choose one. They can also sign in with their email."><input id="p-user" value={data.username ?? ''} onChange={(e) => setData('username', e.target.value)} autoComplete="off" className={input} /></FormField></MoreFields>
        </fieldset>
    );
}
