// Reports menu: content only. Shape and rules: docs/design/navigation-and-layout.md §2.
// The sections mirror the top bar, in its order, so one learned order serves twice
// (docs/design/module-map/PLAN.md, approved 2026-12-23).
import {
    BarChart3, Boxes, Building2, CarFront, ClipboardList, Clock, Coins, ExternalLink, FileWarning, Gauge, HandCoins, HardHat, History, LayoutDashboard, Package,
    PackageMinus, Percent, PieChart, RefreshCw, Scale, ScrollText, ShoppingCart, SlidersHorizontal, TrendingUp, Truck, Users, Wrench,
} from 'lucide-react';

export default {
    moduleKey: 'reports',
    moduleLabel: 'Reports',
    moduleIcon: BarChart3,
    sections: [
        { title: 'Business', items: [
            { label: 'Business Today', route: 'reports.dashboard', icon: LayoutDashboard, hint: 'Sales, money owed and stock value on one page.' },
            { label: 'All Companies Together', route: 'reports.group', icon: Building2, hint: 'What the companies made and have, without what they sold each other.' },
            { label: 'Franchise Fees', route: 'reports.franchise-fees', icon: Percent, hint: 'What shops under your name owe for their sales.' },
            { label: 'Automatic Reports', route: 'reports.scheduled.index', icon: Clock, hint: 'Reports that are sent by email by themselves.' },
        ] },
        { title: 'Sell', items: [
            { label: 'Sales Performance', route: 'reports.sales.index', icon: ShoppingCart, hint: 'What sold, and to whom.' },
            { label: 'Sales History', route: 'reports.sales.history', icon: History, hint: 'Every invoice of the days you choose.' },
            { label: 'Customer Sales', route: 'reports.sales.customers', icon: Users, hint: 'What each customer bought.' },
        ] },
        { title: 'Buy', items: [
            { label: 'Supplier Purchases', route: 'reports.suppliers.index', icon: Truck, hint: 'What was spent and what is still on order.' },
            { label: 'Purchases by Part', route: 'reports.suppliers.parts', icon: Boxes, hint: 'How many of each part came in, and what they cost.' },
        ] },
        { title: 'Stock', items: [
            { label: 'Stock Valuation', route: 'reports.inventory.index', icon: Package, hint: 'What the shelves are worth and what is not moving.' },
            { label: 'Stock Movement Summary', route: 'reports.inventory.movements', icon: ScrollText, hint: 'How much went in and out, by kind of movement.' },
            { label: 'Stock Adjustments', route: 'reports.inventory.adjustments', icon: SlidersHorizontal, hint: 'Corrections and write-offs, with the reason.' },
            { label: 'Low Stock', route: 'reports.inventory.low', icon: RefreshCw, hint: 'Parts at or below their lowest number.' },
            { label: 'Parts Consumption', route: 'reports.inventory.consumption', icon: PackageMinus, hint: 'What was used, at the counter and in the workshop.' },
        ] },
        { title: 'Workshop', items: [
            { label: 'Job Profitability', route: 'reports.workshop.index', icon: TrendingUp, hint: 'Which jobs made money.' },
            { label: 'Workshop Job Register', route: 'reports.workshop.register', icon: ClipboardList, hint: 'Every job of the days you choose.' },
            { label: 'Jobs by Status', route: 'reports.workshop.status', icon: PieChart, hint: 'Where the jobs of these days are now.' },
            { label: 'Workshop Revenue', route: 'reports.workshop.revenue', icon: Coins, hint: 'What was invoiced, day by day. Quotations do not count.' },
            { label: 'Technician Performance', route: 'reports.workshop.technicians', icon: HardHat, hint: 'Jobs finished, hours sold and cars that came back.' },
            { label: 'Technician Utilisation', route: 'reports.workshop.utilisation', icon: Gauge, hint: 'Hours at work, and hours on jobs. Technicians must use My Jobs.' },
            { label: 'Parts Used in Jobs', route: 'reports.workshop.parts', icon: Wrench, hint: 'What went from the shelf into cars.' },
            { label: 'Outsourced Services', route: 'reports.workshop.outsourced', icon: ExternalLink, hint: 'Work by other businesses, what it cost and what was charged.' },
            { label: 'Vehicle Service History', route: 'reports.workshop.vehicles', icon: CarFront, hint: 'How often each car came, and what it brought in.' },
            { label: 'Warranty & Comebacks', route: 'reports.workshop.comebacks', icon: History, hint: 'Jobs done again, and claims on suppliers.' },
        ] },
        { title: 'Money', items: [
            { label: 'Income & Expenditure', route: 'finance.reports.income-statement', icon: TrendingUp, hint: 'Did the business make money this month?' },
            { label: 'Customer Balances', route: 'reports.customers.index', icon: BarChart3, hint: 'Accounts that are late, and by how much.' },
            { label: 'Supplier Balances', route: 'reports.money.suppliers', icon: Scale, hint: 'What we owe each supplier today.' },
            { label: 'Receipts', route: 'reports.money.receipts', icon: HandCoins, hint: 'Money that account customers paid.' },
            { label: 'Outstanding Invoices', route: 'reports.money.outstanding', icon: FileWarning, hint: 'Invoices that are not fully paid.' },
        ] },
    ],
};
