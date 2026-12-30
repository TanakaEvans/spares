import { Link } from '@inertiajs/react';
import { Front } from './kit';

export default function Closed({ message, login }) {
    return <Front title="Not open"><p>{message}</p>{login && <Link href={route('login')} className="underline">Go to the login page</Link>}</Front>;
}
