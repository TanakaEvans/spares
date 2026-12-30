import { usePage } from '@inertiajs/react';
import MoneyDisplay from '@/Components/MoneyDisplay';

/** The same amount in the second currency at today's rate, for a shop that shows both. */
export default function SecondMoney({ amount, className = '' }) {
    const second = usePage().props.payWays?.second;
    return second ? <div className={`tabular-nums ${className}`}>= <MoneyDisplay amount={amount * second.rate} currency={second.symbol} /></div> : null;
}
