// My business menu: content only. Shape and rules: docs/design/navigation-and-layout.md §2;
// grouping and names: docs/design/module-map/PLAN.md (approved 2026-12-23).
import {
    BadgeCheck, Bell, Building, Building2, Coins, CreditCard, DatabaseBackup, Download, FolderKanban, Hash, HeartPulse, History, IdCard, KeyRound, Landmark, Layers3, LayoutDashboard,
    LifeBuoy, ListChecks, Mail, MapPin, Plug, Printer, ReceiptText, ScrollText, Settings, SlidersHorizontal, Store, ToggleRight, Upload, UserCog, Users,
} from 'lucide-react';

export default {
    moduleKey: 'system-admin',
    moduleLabel: 'My business',
    moduleIcon: Store,
    sections: [
        { title: 'Business Profile', items: [
            { label: 'Branches & Approvals', route: 'my-business.overview', icon: LayoutDashboard, hint: 'How every branch is doing, and what needs you.' },
            { label: 'Business Information', route: 'admin.company.index', icon: Building2, hint: 'Name, logo, VAT number and bank details.' },
            { label: 'Companies', route: 'admin.companies.index', icon: Building, hint: 'Your companies, each with its own VAT number and books.' },
            { label: 'Branches & Locations', route: 'admin.branches.index', icon: MapPin, hint: 'Open, change or close a shop, a workshop or a store.' },
            { label: 'First Steps', route: 'my-business.setup', icon: ListChecks, hint: 'Six short steps before you trade.' },
        ] },
        { title: 'People & Access', items: [
            { label: 'Users', route: 'auth.users.index', icon: Users, hint: 'Who can sign in, what they do and where.' },
            { label: 'Employees', route: 'admin.employees.index', icon: IdCard, hint: 'Everybody who works here, also without a login.' },
            { label: 'Roles & Permissions', route: 'auth.roles.index', icon: UserCog, hint: 'Tick what a cashier, a technician or a manager may do.' },
            { label: 'Departments', route: 'admin.departments.index', icon: FolderKanban, hint: 'Counter, workshop, office and so on.' },
            { label: 'Sections', route: 'admin.sections.index', icon: Layers3, hint: 'Smaller groups inside a department.' },
            { label: 'Sign-in and Safety', route: 'admin.password-policy.index', icon: KeyRound, hint: 'Passwords, the code from the phone, and how long things are kept.' },
        ] },
        { title: 'How We Work', items: [
            { label: 'Business Capabilities', route: 'admin.business-profile.index', icon: ToggleRight, hint: 'Choose what your business does: spares, workshop or both. Screens you do not need disappear.' },
            { label: 'Business Rules', route: 'my-business.rules', icon: SlidersHorizontal, hint: 'What needs your yes, and the limits.' },
            { label: 'Tax Configuration', route: 'my-business.tax', icon: Landmark, hint: 'VAT, your tax numbers and the tax office.' },
            { label: 'Fiscal Receipts', route: 'my-business.fiscal', icon: ReceiptText, hint: 'The connection of each branch with the tax office.' },
            { label: 'Currencies & Payment Methods', route: 'admin.currencies.index', icon: Coins, hint: 'Exchange rates, and the ways customers can pay.' },
            { label: 'Document Numbering', route: 'admin.sequences.index', icon: Hash, hint: 'How invoice, order and other numbers look and count.' },
            { label: 'Slip and Invoice Layout', route: 'admin.print-templates.index', icon: Printer, hint: 'What is printed on slips and invoices.' },
            { label: 'All Settings', route: 'admin.settings.index', icon: Settings, hint: 'Everything in one list. Each module also shows its own settings.' },
        ] },
        { title: 'My Data', setup: true, items: [
            { label: 'Import from Excel', route: 'imports.index', icon: Upload, match: 'imports', hint: 'Bring in parts, stock, customers and suppliers.' },
            { label: 'Backups', route: 'admin.backups.index', icon: DatabaseBackup, hint: 'Copies of your data, and when the last one was made.' },
            { label: 'My Data', route: 'my-business.data', icon: Download, hint: 'Take everything with you at any time.' },
            { label: 'Integrations', route: 'my-business.connections.index', icon: Plug, hint: 'Let a webshop or accounting program work together with SparesPro.' },
        ] },
        { title: 'System', setup: true, items: [
            { label: 'Notifications', route: 'admin.notifications-centre.index', icon: Bell, hint: 'Who gets which message, and what was sent.' },
            { label: 'Email and SMS', route: 'admin.comms.index', icon: Mail, hint: 'The mail and SMS accounts that messages go through.' },
            { label: 'Audit Logs', route: 'admin.audit-log.index', icon: History, hint: 'Who changed what, and when.' },
            { label: 'System Check', route: 'admin.health', icon: HeartPulse, hint: 'Green means the books and stock agree.' },
            { label: 'Technical Log', route: 'system.logs', icon: ScrollText, hint: 'Technical messages for whoever looks after the system.' },
            { label: 'My Plan', route: 'my-business.plan', icon: CreditCard, hint: 'What you pay for SparesPro, and your invoices.' },
            { label: 'Licence', route: 'my-business.licence', icon: BadgeCheck, hint: 'Your licence, when SparesPro runs on your own PC.' },
            { label: 'Let SparesPro Help', route: 'my-business.support', icon: LifeBuoy, hint: 'Nobody from SparesPro can come in unless you say yes here.' },
        ] },
    ],
};
