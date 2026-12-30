import * as DropdownMenu from '@radix-ui/react-dropdown-menu';
import { router, usePage } from '@inertiajs/react';
import { Check, ChevronDown, Store } from 'lucide-react';

/** Which branch is on the screen. Only shown when the business has more than one. */
export default function BranchSwitcher({ className = '' }) {
    const { branchBar: branches } = usePage().props; // not "branches": pages have their own list by that name
    if (!branches) return null;

    const { companies } = branches; // empty with one company
    const whole = companies.find((c) => c.id === branches.company);
    const label = branches.all ? 'All branches' : whole ? whole.name : branches.current.name;
    if (branches.list.length < 2 && !branches.may_all) {
        return <span className="flex max-w-40 items-center gap-2 truncate px-2.5 text-white"><Store className="h-5 w-5 shrink-0" /><span className="hidden truncate md:inline">{label}</span></span>;
    }
    const item = 'flex min-h-11 cursor-pointer items-center gap-2 rounded px-3 text-base text-slate-900 outline-none data-[highlighted]:bg-slate-100';
    const tick = (on) => <Check className={`h-5 w-5 ${on ? 'text-orange-700' : 'invisible'}`} />;

    const one = (b) => (
        <DropdownMenu.Item key={b.id} className={item} onSelect={() => router.post(route('branch.switch'), { to: b.id })}>
            {tick(!branches.all && !whole && b.id === branches.current.id)} {b.name}
        </DropdownMenu.Item>
    );

    return (
        <DropdownMenu.Root>
            <DropdownMenu.Trigger className={className} aria-label={`Branch: ${label}. Change branch`}>
                <Store className="h-5 w-5 shrink-0" /><span className="hidden max-w-40 truncate font-semibold md:inline">{label}</span><ChevronDown className="h-4 w-4 shrink-0" />
            </DropdownMenu.Trigger>
            <DropdownMenu.Portal>
                <DropdownMenu.Content align="end" sideOffset={6} className="z-50 max-h-[70vh] min-w-60 overflow-y-auto rounded-lg border border-slate-200 bg-white p-1 shadow-lg">
                    {companies.length === 0 ? branches.list.map(one) : companies.map((c) => (
                        <DropdownMenu.Group key={c.id} className="border-b border-slate-200 pb-1 last:border-0">
                            <DropdownMenu.Label className="px-3 pb-1 pt-3 text-base font-semibold text-slate-700">{c.name}</DropdownMenu.Label>
                            {branches.list.filter((b) => c.branches.includes(b.id)).map(one)}
                            {branches.may_all && c.branches.length > 1 && <DropdownMenu.Item className={item} onSelect={() => router.post(route('branch.company'), { to: c.id })}>{tick(whole?.id === c.id)} All of {c.name}</DropdownMenu.Item>}
                        </DropdownMenu.Group>
                    ))}
                    {branches.may_all && (
                        <DropdownMenu.Item className={`${item} border-t border-slate-200`} onSelect={() => router.post(route('branch.all'))}>
                            {tick(branches.all)} <span>All branches<span className="block text-sm text-slate-600">New work is saved at {branches.current.name}</span></span>
                        </DropdownMenu.Item>
                    )}
                </DropdownMenu.Content>
            </DropdownMenu.Portal>
        </DropdownMenu.Root>
    );
}
