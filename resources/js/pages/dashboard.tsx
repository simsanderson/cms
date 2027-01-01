import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Circle, CircleCheck, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';
import type { Shared } from '@/types';

type Props = {
    waiting: { label: string; url: string; count: number }[]; start: { label: string; url: string }[];
    classes: { id: number; name: string; about: string; grades: boolean }[];
    steps: { label: string; url: string; done: boolean }[];
};

export default function Dashboard({ waiting, start, classes, steps }: Props) {
    const { user } = usePage<Shared>().props;

    return (
        <div className="grid gap-8">
            <Head title={__('Dashboard')} />
            <h1 className="text-2xl font-bold">{__('Welcome, :name', { name: user?.name ?? '' })}</h1>
            {steps.length > 0 && (
                <section className="bg-card grid gap-2 rounded-xl border p-4">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="me-auto text-lg font-semibold">{__('First steps')}</h2>
                        <span className="text-muted-foreground text-sm">{__(':done of :all done', { done: steps.filter((one) => one.done).length, all: steps.length })}</span>
                        <Button type="button" variant="ghost" size="sm" onClick={() => router.post('/admin/checklist/hide', {}, { preserveScroll: true })}>{__('Hide this list')}</Button>
                    </div>
                    <ul className="grid gap-1">
                        {steps.map((one) => (
                            <li key={one.url}>
                                <Link href={one.url} className={'hover:bg-accent flex items-center gap-2 rounded-md px-2 py-1.5 text-sm ' + (one.done ? 'text-muted-foreground line-through' : 'font-medium')}>
                                    {one.done ? <CircleCheck className="size-4 text-green-600" /> : <Circle className="size-4" />}{one.label}
                                    {one.done && <span className="sr-only">{__('Done')}</span>}
                                </Link>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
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
