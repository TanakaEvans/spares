// Buy menu: content only. Shape and rules: docs/design/navigation-and-layout.md §2;
// grouping and names: docs/design/module-map/PLAN.md (approved 2026-12-23).
import {
    ArrowUpDown, BadgeCheck, ClipboardList, FileInput, FileMinus, History, LayoutDashboard, MessageCircleQuestion, Network,
    PackageCheck, PackageX, RefreshCw, Scale, Settings, Ship, TrendingUp, Truck, UsersRound,
} from 'lucide-react';

export default {
    moduleKey: 'purchasing',
    moduleLabel: 'Buy',
    moduleIcon: Truck,
    action: { label: 'New order', route: 'purchasing.orders.create' },
    sections: [
        // The buying chain in the order it happens: decide → order → goods come in.
        { title: 'Deciding What to Buy', items: [
            { label: 'Purchase Overview', route: 'purchasing.overview', icon: LayoutDashboard, hint: 'What must be ordered, what is coming, and what is late.' },
            { label: 'Purchase Requisitions', route: 'purchasing.requisitions.index', icon: ClipboardList, hint: 'Ask for parts to be bought, and see what staff, jobs and customers wait for.' },
            { label: 'What to Order', route: 'inventory.reorder.index', icon: RefreshCw, hint: 'See what is asked for or running low and tick what you want.' },
            { label: 'Compare Prices', route: 'purchasing.price-comparison.index', icon: Scale, hint: 'See which supplier is cheapest for the part.' },
        ] },
        { title: 'Ordering', items: [
            { label: 'Purchase Orders', route: 'purchasing.orders.index', icon: FileInput, hint: 'Send the order and see what is still coming.' },
            { label: 'Order for All Branches', route: 'purchasing.group-orders.index', icon: Network, hint: 'What every branch needs, in one list.' },
            { label: 'Import Shipments', route: 'purchasing.imports.index', icon: Ship, hint: 'Goods from other countries, with freight and duty added to the cost.' },
        ] },
        { title: 'Goods Coming In', items: [
            { label: 'Goods Received', route: 'purchasing.grns.index', icon: PackageCheck, hint: 'Count what arrived. It goes straight into stock.' },
            { label: 'Purchase Returns', route: 'purchasing.returns.index', icon: PackageX, hint: 'Return wrong or damaged parts.' },
            { label: 'Supplier Credits', route: 'purchasing.supplier-credits.index', icon: FileMinus, hint: 'Check that the supplier gave the money back.' },
            { label: 'Purchase History', route: 'purchasing.history.index', icon: History, hint: 'Every part that came in, from whom and at what cost.' },
        ] },
        { title: 'Suppliers', items: [
            { label: 'Suppliers', route: 'suppliers.index', icon: Truck, match: 'suppliers', hint: 'One record for each supplier.' },
            { label: 'Supplier Contacts', route: 'suppliers.contacts.index', icon: UsersRound, hint: 'The people to call at each supplier.' },
            { label: 'Supplier Performance', route: 'suppliers.performance.index', icon: TrendingUp, hint: 'Who delivers on time and in full.' },
        ] },
        { title: 'Set-up', setup: true, items: [
            { label: 'Who Supplies What', route: 'suppliers.approved.index', icon: BadgeCheck, hint: 'Which supplier has which part, and whom you prefer.' },
            { label: 'Supplier Prices', route: 'suppliers.pricelists.index', icon: ArrowUpDown, hint: 'Load a price file and see what changed.' },
            { label: 'What Customers Asked For', route: 'inventory.asked-for.index', icon: MessageCircleQuestion, hint: 'Parts customers wanted that could not be sold.' },
            { label: 'Purchasing Settings', route: 'admin.settings.purchasing', icon: Settings, hint: 'The settings of Buy only.' },
        ] },
    ],
};
