<?php

namespace App\Support;

/**
 * The accounts that the system itself posts to. The only place with their
 * numbers: NoTypedInValuesTest fails when a number is typed in anywhere else.
 * Accounts that a person chooses (expenses, banks) are read from the table.
 */
final class Books
{
    public const TILL = '1110';

    public const PETTY_CASH = '1115';

    public const BANK = '1120';

    public const SAVINGS = '1130';

    public const DEBTORS = '1210';

    public const STOCK = '1310';

    public const PREPAID = '1400';

    public const EQUIPMENT = '1510';

    /** What was written off on things we own. */
    public const WRITTEN_OFF = '1520';

    public const VEHICLES = '1530';

    public const CREDITORS = '2110';

    public const RECEIVED_NOT_INVOICED = '2120';

    public const VAT_OUTPUT = '2210';

    public const VAT_INPUT = '2220';

    public const LAYBY_DEPOSITS = '2300';

    public const EXCHANGE_DEPOSITS = '2310';

    public const ORDER_DEPOSITS = '2320';

    /** Costs of which the bill still has to come. */
    public const ACCRUED = '2400';

    public const OWNER_LOAN = '3150';

    /** The result of the years before this one. */
    public const RETAINED = '3200';

    public const OPENING = '3300';

    public const OWNER_TAKEN = '3400';

    public const PARTS_SALES = '4100';

    public const LABOUR_SALES = '4300';

    public const OTHER_INCOME = '4800';

    public const SALES_RETURNS = '4900';

    public const COST_OF_SALES = '5100';

    public const OUTSIDE_WORK = '5250';

    public const STOCK_WRITTEN_OFF = '5300';

    public const BANK_CHARGES = '6500';

    public const DEPRECIATION = '6600';

    public const TILL_DIFFERENCE = '6950';

    /** Profit (credit) or loss (debit) because a rate changed. */
    public const EXCHANGE = '6960';

    public const SOLD_AT_LOSS = '6970';

    /** Free numbers for money in another currency or with a phone company: [first, last]. */
    public const MORE_TILLS = [1111, 1114];

    public const MORE_BANKS = [1121, 1129];

    public const WALLETS = [1140, 1159];
}
