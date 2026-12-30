// Workshop menu: content only, in the order a car goes through the workshop.
// Shape and rules: docs/design/navigation-and-layout.md §2 and docs/product/17-inner-menus.md;
// names: docs/design/module-map/PLAN.md (approved 2026-12-23).
import {
    Activity, BadgeCheck, BookOpen, CalendarDays, CalendarRange, CarFront, ClipboardCheck, ClipboardList, Clock, ExternalLink, FileText,
    Hand, Handshake, HardHat, History, KanbanSquare, KeyRound, LayoutDashboard, ListChecks, PackageCheck, PhoneCall,
    Settings, ShieldCheck, SquareParking, Stethoscope, Timer, UserCheck, Wrench, Boxes,
} from 'lucide-react';

export default {
    moduleKey: 'workshop',
    moduleLabel: 'Workshop',
    moduleIcon: Wrench,
    action: { label: 'Book in a car', route: 'workshop.jobs.create' },
    home: 'workshop.dashboard', // the screen this module opens on (default: the first item)
    sections: [
        { title: 'Workshop Overview', items: [
            { label: 'Workshop Dashboard', route: 'workshop.dashboard', icon: LayoutDashboard, hint: 'All cars and jobs in one view, and what needs somebody now.' },
            { label: 'Appointments & Calendar', route: 'workshop.bookings.index', icon: CalendarDays, hint: 'See which cars come on which day, and how full each day is.' },
            { label: 'Workshop Activity', route: 'workshop.activity', icon: Activity, hint: 'What happened to which job, the newest first.' },
        ] },
        { title: 'Cars Coming In', items: [
            { label: 'Vehicle Reception', route: 'workshop.reception', icon: UserCheck, hint: 'Cars expected today, and cars that just came. Register the customer and the car here.' },
            { label: 'Job Cards', route: 'workshop.jobs.index', icon: ClipboardList, hint: 'Every job. Open one to do everything for that car.' },
            { label: 'Work Board', route: 'workshop.board', icon: KanbanSquare, hint: 'See who is busy with what, and what is stuck.' },
        ] },
        { title: 'Inspection & Quotations', items: [
            { label: 'Inspections & Diagnosis', route: 'workshop.inspections.index', icon: Stethoscope, hint: 'Inspections to finish, and findings that are not on a quotation yet.' },
            { label: 'Quotations & Estimates', route: 'workshop.estimates.index', icon: FileText, hint: 'What the repair will cost: labour, parts and outside work.' },
            { label: 'Pending Customer Approvals', route: 'workshop.estimates.waiting', icon: Clock, hint: 'Quotations that were sent and wait for a yes or a no.' },
        ] },
        { title: 'Doing the Work', items: [
            { label: 'Parts & Materials', route: 'workshop.parts.index', icon: PackageCheck, hint: 'Hand parts to the technicians, and order what is missing.' },
            { label: 'Technician Schedule', route: 'workshop.schedule', icon: CalendarRange, hint: 'Who works on what this week, and who has room.' },
            { label: 'Workshop Assignments', route: 'workshop.assignments.index', icon: ListChecks, hint: 'Choose the technician and the bay for each job and each task.' },
            { label: 'My Jobs', route: 'workshop.my-jobs.index', icon: Hand, hint: 'The technicians’ own screen: start, stop, ask for a part.' },
            { label: 'External Services', route: 'workshop.outside.index', icon: ExternalLink, hint: 'Work that another business does for our jobs, and bills still to come.' },
        ] },
        { title: 'Done & Collection', items: [
            { label: 'Quality Control', route: 'workshop.quality', icon: ClipboardCheck, hint: 'The work is done. Check the car before the customer sees it.' },
            { label: 'Ready for Collection', route: 'workshop.ready', icon: BadgeCheck, hint: 'Finished cars: make the invoice, take the money, give the car back.' },
            { label: 'Vehicle Handover', route: 'workshop.handover.index', icon: KeyRound, hint: 'Who took which car, and when.' },
        ] },
        { title: 'Vehicle Records', items: [
            { label: 'Vehicles', route: 'workshop.vehicles.index', icon: CarFront, hint: 'Find the car by its registration, or add it.' },
            { label: 'Service History', route: 'workshop.history', icon: History, hint: 'Earlier visits of every car.' },
            { label: 'Maintenance Reminders', route: 'workshop.follow-ups.index', icon: PhoneCall, hint: 'See whose car is due by date or kilometres, and ask how it was.' },
            { label: 'Warranty Claims', route: 'workshop.warranty.index', icon: ShieldCheck, hint: 'Claim back a failed part from the supplier.' },
            { label: 'Comebacks', route: 'workshop.comebacks', icon: Wrench, hint: 'Cars that came back for the same problem, with the job it was about.' },
        ] },
        { title: 'Workshop Set-up', setup: true, items: [
            { label: 'Service Catalogue', route: 'workshop.services.index', icon: BookOpen, hint: 'Your own kinds of service and what each one puts on a job.' },
            { label: 'Service Packages', route: 'workshop.packages.index', icon: Boxes, hint: 'Labour and parts for one fixed service.' },
            { label: 'Inspection Templates', route: 'workshop.templates.index', icon: ListChecks, hint: 'Your own lists of what to look at.' },
            { label: 'Labour Rates & Pricing', route: 'workshop.labour.index', icon: Timer, hint: 'Kinds of labour, hours and rates.' },
            { label: 'Technicians & Skills', route: 'workshop.technicians.index', icon: HardHat, hint: 'Your technicians and what they can do.' },
            { label: 'Workshop Bays', route: 'workshop.bays.index', icon: SquareParking, hint: 'Lifts and places to work, and which car stands there.' },
            { label: 'External Service Providers', route: 'workshop.providers.index', icon: Handshake, hint: 'Suppliers that do work for you: machining, alignment, towing.' },
            { label: 'Workshop Settings', route: 'admin.settings.workshop', icon: Settings, hint: 'The settings of Workshop only.' },
        ] },
    ],
};
