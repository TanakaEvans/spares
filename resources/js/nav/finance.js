// Money menu: content only. Shape and rules: docs/design/navigation-and-layout.md §2;
// grouping and names: docs/design/module-map/PLAN.md (approved 2026-12-23).
import { taxOffice } from '@/lib/local';
import {
    ArrowDownToLine, Banknote, BookOpen, CalendarClock, Car, Coins, Columns2, FileDown, FileSpreadsheet, Gauge, HandCoins, Landmark, ListTree, Lock, Network, NotebookPen, PenLine,
    Percent, PieChart, Play, Receipt, Repeat, Rows3, Settings, Tags, Target, TrendingUp, Truck, Undo2, UserRound, Users, Vault, Wallet,
} from 'lucide-react';

export default {
    moduleKey: 'finance',
    moduleLabel: 'Money',
    moduleIcon: Banknote,
    // The first one this person may use becomes the button.
    action: [
        { label: 'Record money received', route: 'finance.receipts.create' },
        { label: 'Record an expense', route: 'finance.expenses.create' },
    ],
    sections: [
        { title: 'Money Today', items: [
            { label: 'Money Today', route: 'finance.today', icon: Gauge, hint: 'What we have, who owes us, whom we owe.' },
        ] },
        // Money in and money out stand side by side, with mirrored names.
        { title: 'Money In — Customers', items: [
            { label: 'Invoices', route: 'finance.invoices.index', icon: Receipt, hint: 'Invoices of the shop and the workshop, and what is still unpaid.' },
            { label: 'Money Received', route: 'finance.receipts.index', icon: HandCoins, hint: 'An account customer pays what they owe.' },
            { label: 'Customer Balances & Statements', route: 'finance.owed-to-us.index', icon: Users, hint: 'Who owes us and since when. Remind them, or send a statement.' },
            { label: 'Credit Notes & Refunds', route: 'finance.credit-notes.index', icon: Undo2, hint: 'What was given back to customers.' },
        ] },
        { title: 'Money Out — Suppliers', items: [
            { label: 'Supplier Bills', route: 'purchasing.invoices.index', icon: FileSpreadsheet, hint: 'Enter their invoice. The system checks it against what arrived.' },
            { label: 'Supplier Payments', route: 'finance.payments.index', icon: Rows3, hint: 'Record one payment to one supplier.' },
            { label: 'Pay Many Suppliers', route: 'finance.payment-run.index', icon: Play, hint: 'Choose many bills and pay them in one go.' },
            { label: 'Supplier Balances & Statements', route: 'finance.we-owe.index', icon: Truck, hint: 'Suppliers and bills, the most urgent first.' },
        ] },
        { title: 'Cash & Bank', items: [
            { label: 'Cashier Shifts', route: 'finance.shifts.index', icon: Wallet, hint: 'Count the drawer at the start and at the end.' },
            { label: 'Bank the Takings', route: 'finance.takings.index', icon: ArrowDownToLine, hint: 'Count the till and take the cash to the bank.' },
            { label: 'Expenses', route: 'finance.expenses.index', icon: Receipt, hint: 'Rent, wages, fuel and everything that is not stock.' },
            { label: 'Bills That Repeat', route: 'finance.repeating-bills.index', icon: CalendarClock, hint: 'Rent and other bills that come every month.' },
            { label: 'Petty Cash', route: 'finance.petty-cash.index', icon: Coins, hint: 'Small cash kept in the office.' },
            { label: 'Bank Transactions', route: 'finance.bank.index', icon: Landmark, hint: 'Put the statement of the bank beside your books.' },
            { label: "Owner's Money", route: 'finance.owner-money.index', icon: UserRound, hint: 'What the owner put in and took out.' },
        ] },
        { title: 'Financial Reports', items: [
            { label: 'Income & Expenditure', route: 'finance.reports.income-statement', icon: TrendingUp, hint: 'Did the business make money this month?' },
            { label: 'Balance Sheet', route: 'finance.reports.balance-sheet', icon: Vault, hint: 'What the business has and owes on one day.' },
            { label: 'Where the Money Went', route: 'finance.reports.expenses', icon: PieChart, hint: 'Costs by kind.' },
            { label: 'By Department', route: 'finance.reports.departments', icon: Network, hint: 'Income and costs of each department.' },
            { label: 'Budget and Real', route: 'finance.reports.budget', icon: Target, hint: 'The plan beside what really happened.' },
            { label: 'VAT Return', route: 'finance.vat.index', icon: Percent, hint: `See what is owed to ${taxOffice()} for the period.` },
        ] },
        { title: 'Accounting', setup: true, items: [
            { label: 'Close the Month', route: 'finance.periods.index', icon: Lock, hint: 'Lock the month so nothing in it can change.' },
            { label: 'For the Accountant', route: 'finance.accountant.index', icon: FileDown, hint: 'The whole month in one file.' },
            { label: 'Journals', route: 'finance.journals.index', icon: PenLine, hint: 'Every entry in the books; corrections by the accountant.' },
            { label: 'Ledger Enquiry', route: 'finance.gl.index', icon: BookOpen, hint: 'All entries on one account.' },
            { label: 'Trial Balance', route: 'finance.reports.trial-balance', icon: Columns2, hint: 'All accounts with their balances.' },
            { label: 'Things We Own', route: 'finance.assets.index', icon: Car, hint: 'Cars, lifts and computers, and what they lose in value.' },
            { label: 'Entries That Repeat', route: 'finance.standing-entries.index', icon: Repeat, hint: 'Entries the system makes each month.' },
        ] },
        { title: 'Financial Settings', setup: true, items: [
            { label: 'Chart of Accounts', route: 'finance.coa.index', icon: ListTree, hint: 'The list of accounts.' },
            { label: 'Kinds of Expense', route: 'finance.expense-kinds.index', icon: Tags, hint: 'The names of the costs you can choose.' },
            { label: 'Budget', route: 'finance.budgets.index', icon: NotebookPen, hint: 'Fill in the plan for the year.' },
            { label: 'Money Settings', route: 'admin.settings.money', icon: Settings, hint: 'The settings of Money only.' },
        ] },
    ],
};
