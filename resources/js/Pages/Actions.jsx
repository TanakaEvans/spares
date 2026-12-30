import EmptyState from '@/Components/EmptyState';
import WaitingList from '@/Components/WaitingList';
import ModuleLayout from '@/Layouts/ModuleLayout';
import { home } from '@/nav';

/** Everything that waits for somebody with this role; what is done stands below. */
export default function Actions({ waiting }) {
    const sorted = [...waiting].sort((a, b) => (b.count > 0) - (a.count > 0));
    return (
        <ModuleLayout navConfig={home} title="Outstanding Actions" breadcrumbs={[{ label: 'Home', href: route('dashboard') }, { label: 'Outstanding Actions' }]}>
            {sorted.length > 0 ? <WaitingList items={sorted} /> : <EmptyState title="Nothing waits for you" />}
        </ModuleLayout>
    );
}
