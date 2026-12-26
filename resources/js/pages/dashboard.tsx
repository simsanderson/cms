import { Head, Link, usePage } from '@inertiajs/react';
import { __ } from '@/lib/words';
import type { Shared } from '@/types';

export default function Dashboard() {
    const { user, menu } = usePage<Shared>().props;
    const shortcuts = menu.flatMap((group) => group.items).filter((item) => item.url !== '/admin' && item.icon !== 'lock');

    return (
        <>
            <Head title={__('Dashboard')} />
            <h1 className="text-2xl font-bold">{__('Welcome, :name', { name: user?.name ?? '' })}</h1>
            <div className="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                {shortcuts.map((item) => (
                    <Link key={item.url} href={item.url} className="bg-card hover:bg-accent rounded-xl border p-4 font-medium">{item.label}</Link>
                ))}
            </div>
        </>
    );
}
