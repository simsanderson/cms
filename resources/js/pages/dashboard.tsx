import { Head, Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Circle, CircleCheck, Plus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';
import type { Shared } from '@/types';

type Props = {
    waiting: { label: string; url: string; count: number }[]; start: { label: string; url: string }[];
    classes: { id: number; name: string; about: string; grades: boolean }[];
    steps: { label: string; url: string; done: boolean }[];
    answer: { label: string; items: { title: string; text: string; approve: string; open: string }[] }[];
    soon: { id: number; title: string; when: string }[];
};

export default function Dashboard({ waiting, start, classes, steps, answer, soon }: Props) {
    const { user } = usePage<Shared>().props;

    return (
        <div className="grid gap-8">
            <Head title={__('Dashboard')} />
            <h1 className="text-2xl font-bold">{__('Welcome, :name', { name: user?.name ?? '' })}</h1>
            <section className="grid gap-3">
                <h2 className="text-lg font-semibold">{__('Waiting for you')}</h2>
                {waiting.length === 0 ? (answer.length === 0 && <p className="text-muted-foreground">{__('Nothing is waiting. All caught up.')}</p>) : (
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
            {answer.map((group) => (
                <section key={group.label} className="grid gap-2">
                    <h2 className="text-lg font-semibold">{group.label}</h2>
                    <ul className="bg-card divide-y rounded-xl border">
                        {group.items.map((one) => (
                            <li key={one.approve} className="flex flex-wrap items-center gap-3 p-3">
                                <div className="min-w-0 flex-1 basis-64">
                                    <p className="font-medium break-words">{one.title}</p>
                                    <p className="text-muted-foreground text-sm break-words">{one.text}</p>
                                </div>
                                <Button type="button" size="sm" onClick={() => router.post(one.approve, {}, { preserveScroll: true })}>{__('Approve')}</Button>
                                <Button asChild size="sm" variant="outline"><Link href={one.open}>{__('Open')}</Link></Button>
                            </li>
                        ))}
                    </ul>
                </section>
            ))}
            {soon.length > 0 && (
                <section className="grid gap-2">
                    <h2 className="text-lg font-semibold">{__('Appointments in the next two days')}</h2>
                    <ul className="bg-card divide-y rounded-xl border">
                        {soon.map((one) => (
                            <li key={one.id} className="flex flex-wrap justify-between gap-2 p-3">
                                <span className="font-medium">{one.title}</span><span className="text-muted-foreground text-sm">{one.when}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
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
