// Sell menu: content only. Shape and rules: docs/design/navigation-and-layout.md §2;
// grouping and names: docs/design/module-map/PLAN.md (approved 2026-12-23).
import {
    Award, Banknote, CalendarClock, ClipboardList, FileText, Globe, HandCoins, ListOrdered,
    MessageSquare, PackageSearch, Percent, Receipt, Recycle, ScanBarcode, Search, Settings, ShoppingCart,
    SlidersHorizontal, Truck, Undo2, Users, UsersRound, Wallet, WifiOff,
} from 'lucide-react';

export default {
    moduleKey: 'sales',
    moduleLabel: 'Sell',
    moduleIcon: ShoppingCart,
    action: { label: 'New sale', route: 'sales.pos' },
    home: 'sales.pos', // the screen this module opens on (default: the first item)
    sections: [
        { title: 'Selling', items: [
            { label: 'Point of Sale', route: 'sales.pos', icon: ScanBarcode, bare: true, hint: 'Scan or search the part, take the money, print the slip.' },
            { label: 'Find Parts for a Vehicle', route: 'vehicle-ref.fitment', icon: Search, hint: 'Pick the make, model and year to see what fits.' },
        ] },
        // The life of a sale before money changes hands, in the order it happens.
        { title: 'Before the Sale', items: [
            { label: 'Quotations', route: 'sales.quotes.index', icon: FileText, hint: 'Give a price now. Turn it into an order when the customer agrees. Quotations for repairs are in Workshop.' },
            { label: 'Customer Orders', route: 'sales.orders.index', icon: ClipboardList, hint: 'Keep stock aside for a customer who has said yes.' },
            { label: 'Online Orders', route: 'sales.online-orders.index', icon: Globe, hint: 'What customers ordered by themselves. Say yes or no.' },
            { label: 'Ordered for Customers', route: 'sales.special-orders.index', icon: PackageSearch, hint: 'Parts we ordered in for one customer: who to call, who still waits.' },
        ] },
        { title: 'After the Sale', items: [
            { label: 'Past Sales', route: 'sales.invoices.index', icon: Receipt, hint: 'Find, open or reprint any past sale.' },
            { label: 'Deliveries', route: 'sales.delivery-notes.index', icon: Truck, hint: 'Send goods out and get the note signed.' },
            { label: 'Lay-bys', route: 'sales.laybys.index', icon: CalendarClock, hint: 'Take a deposit and collect the rest over time.' },
            { label: 'Sales Returns & Refunds', route: 'sales.credit-notes.index', icon: Undo2, hint: 'A customer brings a part back.' },
        ] },
        // A cashier's day: open the drawer, take money, count at the end.
        { title: 'Till & Payments', items: [
            { label: 'Cashier Shifts', route: 'finance.shifts.index', icon: Wallet, hint: 'Count the drawer at the start and at the end.' },
            { label: 'Money Received', route: 'finance.receipts.index', icon: HandCoins, hint: 'An account customer pays what they owe.' },
            { label: 'End-of-Day Cash-Up', route: 'reports.cashup', icon: Banknote, hint: 'Count the drawer and compare it with the day’s sales.' },
            { label: 'Exchange Deposits', route: 'sales.exchange-deposits.index', icon: Recycle, hint: 'Deposits held until the customer brings the old battery or starter back.' },
        ] },
        { title: 'Customers', items: [
            { label: 'Customers', route: 'customers.index', icon: Users, match: 'customers', hint: 'One record for each customer, used by Sell, Workshop and Money. Open one to see their history.' },
            { label: 'Customer History', route: 'customers.comms.index', icon: MessageSquare, hint: 'Calls, visits and notes about customers.' },
            { label: 'Customer Groups', route: 'customers.groups.index', icon: UsersRound, hint: 'Groups that share one price list.' },
            { label: 'Loyalty Points', route: 'customers.loyalty.index', icon: Award, hint: 'Points earned and used.' },
        ] },
        { title: 'Prices & Set-up', setup: true, items: [
            { label: 'Price Lists', route: 'sales.price-lists.index', icon: ListOrdered, hint: 'Retail, trade and other lists, with a price for each part.' },
            { label: 'Price Rules', route: 'sales.price-rules.index', icon: SlidersHorizontal, hint: 'Prices worked out from cost, by rule.' },
            { label: 'Discounts & Specials', route: 'sales.promotions.index', icon: Percent, hint: 'Lower prices between two days; they count at the till by themselves.' },
            { label: 'Selling without Internet', route: 'sales.offline.index', icon: WifiOff, hint: 'Sales made while the internet was down, and which tills are ready for it.' },
            { label: 'Sales Settings', route: 'admin.settings.sales', icon: Settings, hint: 'The settings of Sell only.' },
        ] },
    ],
};
