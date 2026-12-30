// Home menu: content only. Shape and rules: docs/design/navigation-and-layout.md §2.
import { BadgeCheck, BellRing, Bell, Home, LayoutDashboard, ListTodo, Activity } from 'lucide-react';

export default {
    moduleKey: 'home',
    moduleLabel: 'Home',
    moduleIcon: Home,
    sections: [
        { title: 'Overview', items: [
            { label: 'Business Dashboard', route: 'dashboard', icon: LayoutDashboard, bare: true, everybody: true },
            { label: 'Activity Feed', route: 'dashboard.activity', icon: Activity, everybody: true, hint: 'What happened in the business lately, the newest first.' },
            { label: 'Notifications', route: 'dashboard.notifications', icon: Bell, everybody: true, hint: 'Messages the system sent to you.' },
        ] },
        { title: 'Monitoring', items: [
            { label: 'Pending Approvals', route: 'my-business.approvals.index', icon: BadgeCheck, hint: 'What waits for your yes, and what was answered.' },
            { label: 'Alerts', route: 'my-business.alerts.index', icon: BellRing, hint: 'Unusual things that happened: sold too cheap, money missing, a price changed.' },
            { label: 'Outstanding Actions', route: 'dashboard.actions', icon: ListTodo, everybody: true, hint: 'Work that waits for somebody with your role.' },
        ] },
    ],
};
