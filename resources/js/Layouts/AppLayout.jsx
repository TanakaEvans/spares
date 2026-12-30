import { Head } from '@inertiajs/react';
import FlashToasts from '@/Components/FlashToasts';
import PlatformNotes from '@/Components/PlatformNotes';
import { PageGuidePanel, PageGuideTrigger, usePageGuide } from '@/Components/PageGuide';
import OfflineBand from '@/Components/OfflineBand';
import CommandPalette from '@/Components/CommandPalette';
import ModuleBar from '@/Components/ModuleBar';

/** The shell for screens outside any module (Home, the user guide): the module bar, no sidebar. */
export default function AppLayout({ children, title = 'Home' }) {
    const guide = usePageGuide();
    return (
        <>
            <Head title={title} />
            <FlashToasts />
            <CommandPalette />
            <OfflineBand />
            <div className="min-h-screen bg-slate-100 pt-14">
                <ModuleBar activeKey={route().current('dashboard') ? 'home' : null} />
                <main className="mx-auto max-w-6xl p-4 lg:p-6">
                    <div className="mb-2 flex justify-end"><PageGuideTrigger open={guide.open} onToggle={guide.toggle} /></div>
                    <PageGuidePanel open={guide.open} onClose={guide.close} />
                    <PlatformNotes />
                    {children}
                </main>
            </div>
        </>
    );
}
