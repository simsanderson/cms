import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowRight, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';
import type { Shared } from '@/types';

type Props = {
    waiting: { label: string; url: string; count: number }[]; start: { label: string; url: string }[];
    classes: { id: number; name: string; about: string; grades: boolean }[];
};

export default function Dashboard({ waiting, start, classes }: Props) {
    const { user } = usePage<Shared>().props;

    return (
        <div className="grid gap-8">
            <Head title={__('Dashboard')} />
            <h1 className="text-2xl font-bold">{__('Welcome, :name', { name: user?.name ?? '' })}</h1>
            <section className="grid gap-3">
                <h2 className="text-lg font-semibold">{__('Waiting for you')}</h2>
                {waiting.length === 0 ? <p className="text-muted-foreground">{__('Nothing is waiting. All caught up.')}</p> : (
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {waiting.map((one) => (
                            <Link key={one.url} href={one.url} className="bg-card hover:border-primary group flex items-center gap-4 rounded-xl border p-4">
                                <span className="text-primary text-3xl font-bold tabular-nums">{one.count}</span>
                                <span className="me-auto font-medium">{one.label}</span>
                                <ArrowRight className="text-muted-foreground group-hover:text-primary size-4" />
                            </Link>
                        ))}
                    </div>
                )}
            </section>
            {classes.length > 0 && (
                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">{__('Your classes')}</h2>
                    <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        {classes.map((one) => (
                            <div key={one.id} className="bg-card grid content-start gap-2 rounded-xl border p-4">
                                <p className="font-medium">{one.name}</p>
                                <p className="text-muted-foreground text-sm">{one.about}</p>
                                <div className="flex flex-wrap gap-2">
                                    <Button asChild size="sm"><Link href={`/admin/academy/classes/${one.id}`}>{__('Attendance')}</Link></Button>
                                    {one.grades && <Button asChild size="sm" variant="outline"><Link href={`/admin/academy/classes/${one.id}/grades`}>{__('Grades')}</Link></Button>}
                                </div>
                            </div>
                        ))}
                    </div>
                </section>
            )}
            {start.length > 0 && (
                <section className="grid gap-3">
                    <h2 className="text-lg font-semibold">{__('Start something')}</h2>
                    <div className="flex flex-wrap gap-2">
                        {start.map((one) => (
                            <Link key={one.url} href={one.url} className="bg-card hover:bg-accent flex items-center gap-2 rounded-lg border px-3 py-2 text-sm font-medium"><Plus className="size-4" />{one.label}</Link>
                        ))}
                    </div>
                </section>
            )}
        </div>
    );
}
