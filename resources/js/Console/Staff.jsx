import { Action, Card, Layout, Table } from './kit';

export default function Staff({ staff, roles, partners }) {
    return (
        <Layout title="Our staff" actions={<Action primary label="Add a person" url={route('staff.store')} text="You get a one-time link for them. Nobody is given a password." fields={[{ name: 'name', label: 'Name', required: true }, { name: 'email', label: 'Email', type: 'email', required: true }, { name: 'role', label: 'Role', type: 'select', options: Object.entries(roles), required: true }, { name: 'partner_id', label: 'Partner (only for the role Partner)', type: 'select', options: partners.map((p) => [p.id, p.name]) }]} />}>
            <Card><Table head={['Name', 'Role', 'Last here', '']} rows={staff.map((u) => [<>{u.name}<span className="block text-sm text-slate-600">{u.email}</span></>, <>{roles[u.role]}{u.partner && ` (${u.partner})`}{!u.active && <strong className="block text-red-700">Stopped</strong>}{!u.ready && <span className="block text-sm text-amber-800">Has not started yet</span>}</>, u.last ?? 'Never',
                <div className="flex gap-2"><Action label="New link" title="New link (lost phone or password)" text="The old password and phone stop working." url={route('staff.change', u.id)} fixed={{ do: 'link' }} />{u.active ? <Action danger label="Stop" url={route('staff.change', u.id)} fixed={{ do: 'stop' }} /> : <Action label="Allow again" url={route('staff.change', u.id)} fixed={{ do: 'start' }} />}</div>])} /></Card>
        </Layout>
    );
}
