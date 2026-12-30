// Stock menu: content only. Shape and rules: docs/design/navigation-and-layout.md §2;
// grouping and names: docs/design/module-map/PLAN.md (approved 2026-12-23).
import {
    AlertTriangle, ArrowLeftRight, Barcode, Boxes, Car, ClipboardCheck, Cog, Factory, FolderTree, GitBranch,
    HeartPulse, Layers, LayoutDashboard, MapPin, Package, PackageOpen, PackageSearch, RefreshCw, ScanBarcode, ScrollText, Scale,
    Search, Settings, Shuffle, SlidersHorizontal, Smartphone, Tags, Truck, Undo2, Upload, Wrench,
} from 'lucide-react';

export default {
    moduleKey: 'inventory',
    moduleLabel: 'Stock',
    moduleIcon: Package,
    action: { label: 'New part', route: 'inventory.parts.create' },
    home: 'inventory.parts.index',
    sections: [
        { title: 'Stock Today', items: [
            { label: 'Stock Dashboard', route: 'inventory.overview', icon: LayoutDashboard, hint: 'What you have, what runs low and what waits for the storeroom.' },
            { label: 'Stock on Hand', route: 'inventory.stock.index', icon: Layers, hint: 'How many you have, and on which shelf.' },
            { label: 'What to Order', route: 'inventory.reorder.index', icon: RefreshCw, hint: 'Parts at or below their lowest number. Tick what must be ordered.' },
            { label: 'Stock Health', route: 'inventory.health.index', icon: HeartPulse, hint: 'What sells, what stands still, and what to clear out.' },
        ] },
        { title: 'Parts Catalogue', items: [
            { label: 'Parts', route: 'inventory.parts.index', icon: PackageSearch, hint: 'Find a part, its price and where it is kept.' },
            { label: 'Find Parts for a Vehicle', route: 'vehicle-ref.fitment', icon: Search, hint: 'Pick the make, model and year to see what fits.' },
            { label: 'Matching Parts', route: 'vehicle-ref.cross-ref', icon: Shuffle, hint: 'Other numbers for the same part.' },
            { label: 'Replaced Part Numbers', route: 'vehicle-ref.supersessions.index', icon: GitBranch, hint: 'Old numbers and the number that took their place.' },
            { label: 'Brands', route: 'inventory.brands.index', icon: Tags, hint: 'The makers of the parts.' },
            { label: 'Part Types & Categories', route: 'inventory.categories.index', icon: FolderTree, hint: 'The tree of part types: brakes, filters and so on.' },
        ] },
        // A stock clerk's duties, in the order of the day: watch, count, correct, move.
        { title: 'Stock Work', items: [
            { label: 'Stock Movements', route: 'inventory.movements.index', icon: ScrollText, hint: 'Everything that went in or out, and the document behind it.' },
            { label: 'Stock Reconciliation', route: 'inventory.reconciliation.index', icon: Scale, hint: 'What came in and went out of each part, and whether it agrees with the documents.' },
            { label: 'Count Stock', route: 'inventory.stock-takes.index', icon: ClipboardCheck, hint: 'Count the shelves and see what is missing.' },
            { label: 'Count with a Phone', route: 'inventory.phone.index', icon: Smartphone, hint: 'Count the shelves or receive goods with the camera of a phone.' },
            { label: 'Adjustments & Corrections', route: 'inventory.adjustments.index', icon: SlidersHorizontal, hint: 'Correct a quantity, or write off broken or lost parts, always with a reason.' },
            { label: 'Stock Transfers', route: 'inventory.transfers.index', icon: ArrowLeftRight, hint: 'Send stock to another branch.' },
            { label: 'Top Up Branches', route: 'inventory.top-up.index', icon: Truck, hint: 'What each branch needs from the store, and one delivery to all.' },
        ] },
        { title: 'For the Workshop', items: [
            { label: 'Workshop Parts Requests', route: 'workshop.parts.index', icon: Wrench, hint: 'What jobs ask for: keep it aside, hand it over, or order it.' },
            { label: 'Parts Issued & Returned', route: 'workshop.parts.issued', icon: Undo2, hint: 'What left the shelf for a job, and what came back.' },
        ] },
        { title: 'Tools', items: [
            { label: 'Print Labels', route: 'inventory.labels.index', icon: Barcode, hint: 'Label new stock so the till can scan it.' },
            { label: 'Shelf Locations', route: 'inventory.bins.index', icon: MapPin, hint: 'Shelves in each branch.' },
            { label: 'Serial Numbers', route: 'inventory.serials.index', icon: ScanBarcode, hint: 'Parts followed one by one by serial number.' },
            { label: 'Stock Kits', route: 'sales.kits.index', icon: Boxes, hint: 'Parts sold together as one. Those with labour are also in Workshop, under Service Packages.' },
            { label: 'Pack Kits', route: 'inventory.kit-packing.index', icon: PackageOpen, hint: 'Pack kits in boxes before they are sold.' },
            { label: 'Import from Excel', route: 'imports.index', icon: Upload, match: 'imports', hint: 'Bring in parts, stock, customers and suppliers.' },
        ] },
        { title: 'Vehicle Data & Settings', setup: true, items: [
            { label: 'Vehicle Makes', route: 'vehicle-ref.makes.index', icon: Factory, hint: 'Toyota, Ford and the others.' },
            { label: 'Vehicle Models', route: 'vehicle-ref.models.index', icon: Car, hint: 'Models and their versions.' },
            { label: 'Engine Codes', route: 'vehicle-ref.engines.index', icon: Cog, hint: 'Engine codes used to find parts.' },
            { label: 'Fitting Warnings', route: 'vehicle-ref.bulletins.index', icon: AlertTriangle, hint: 'Warnings about fitting a part to a car.' },
            { label: 'Stock Settings', route: 'admin.settings.stock', icon: Settings, hint: 'The settings of Stock only.' },
        ] },
    ],
};
