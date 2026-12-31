import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { boxed, Row } from '@/components/field';
import { Confirm } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { PersonPicker } from '@/components/person-picker';
import { __ } from '@/lib/words';

type Student = { place: number; user: number; name: string; email: string; waiting: boolean; state: string | null; came: number; missed: number };
type Props = {
    title: string; id: number; about: string[]; seats: { taken: number; of: number | null }; manage: boolean; grades: boolean; writes: number | null;
    date: string; from: string; to: string; held: string[]; students: Student[];
};

export default function SchoolClass({ title, id, about, seats, manage, grades, writes, date, from, to, held, students }: Props) {
    const here = students.filter((one) => !one.waiting);
    const waiting = students.filter((one) => one.waiting);
    // Everyone is present until said otherwise, so only the absent need a press.
    const start = () => Object.fromEntries(here.map((one) => [one.user, one.state ?? 'present']));
    const form = useForm<{ date: string; marks: Record<string, string> }>({ date, marks: start() });
    const adding = useForm({ email: '' });
    const [removing, setRemoving] = useState<Student | null>(null);
    useEffect(() => { form.setData({ date, marks: start() }); }, [date, students.length]);
    const states = [['present', __('Present')], ['late', __('Late')], ['absent', __('Absent')], ['excused', __('Excused')]];

    return (
        <div className="grid max-w-3xl gap-4">
            <Head title={title} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href="/admin/academy/classes">{__('All classes')}</Link></Button>
                {writes && <Button asChild variant="outline"><Link href={`/admin/courses/${writes}/edit`}>{__('Lessons and tests')}</Link></Button>}
                {grades && <Button asChild variant="outline"><Link href={`/admin/academy/classes/${id}/grades`}>{__('Grades')}</Link></Button>}
            </div>
            <p className="text-muted-foreground text-sm">{about.join(' · ')}</p>

            <section className="bg-card grid gap-3 rounded-lg border p-4">
                <div className="flex flex-wrap items-center gap-3">
                    <h2 className="me-auto text-lg font-semibold">{__('Attendance')}</h2>
                    <label className="grid gap-1 text-sm">{__('Day')}
                        <Input type="date" min={from} max={to} value={date} onChange={(e) => e.target.value && router.get(`/admin/academy/classes/${id}`, { date: e.target.value }, { preserveScroll: true })} />
                    </label>
                </div>
                <p className="text-muted-foreground text-xs">{held.includes(date) ? __('Already taken for this day; saving changes it.') : __('Not yet taken for this day.')}</p>
                {here.length === 0 ? <p className="text-muted-foreground text-sm">{__('Nobody is registered yet.')}</p> : (
                    <form className="grid gap-2" onSubmit={(e) => { e.preventDefault(); form.post(`/admin/academy/classes/${id}/attendance`, { preserveScroll: true }); }}>
                        <ul className="divide-y">
                            {here.map((one) => (
                                <li key={one.user} className="flex flex-wrap items-center gap-x-3 gap-y-2 py-2">
                                    <div className="me-auto min-w-0">
                                        <p className="font-medium">{one.name}</p>
                                        <p className="text-muted-foreground text-xs break-all">{one.email} · {__('Came :came, missed :missed').replace(':came', String(one.came)).replace(':missed', String(one.missed))}</p>
                                    </div>
                                    <select aria-label={one.name} className={boxed + ' !w-32'} value={form.data.marks[one.user] ?? 'present'}
                                        onChange={(e) => form.setData('marks', { ...form.data.marks, [one.user]: e.target.value })}>
                                        {states.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                                    </select>
                                    {manage && <Button asChild variant="ghost" size="sm"><a href={`/admin/academy/transcripts/${one.user}`}>{__('Transcript')}</a></Button>}
                                    {manage && <Button type="button" variant="ghost" size="sm" onClick={() => setRemoving(one)}>{__('Remove')}</Button>}
                                </li>
                            ))}
                        </ul>
                        {form.errors.date && <p className="text-destructive text-sm">{form.errors.date}</p>}
                        <div><Button type="submit" disabled={form.processing}>{__('Save attendance')}</Button></div>
                    </form>
                )}
            </section>

            <section className="bg-card grid gap-3 rounded-lg border p-4">
                <h2 className="text-lg font-semibold">{__('Seats')}</h2>
                <p className="text-sm">{seats.of === null ? __(':count registered').replace(':count', String(seats.taken)) : __(':taken of :seats taken').replace(':taken', String(seats.taken)).replace(':seats', String(seats.of))}</p>
                {waiting.length > 0 && (
                    <div>
                        <h3 className="text-sm font-medium">{__('Waiting list, first in line first')}</h3>
                        <ol className="divide-y">
                            {waiting.map((one) => (
                                <li key={one.user} className="flex items-center gap-3 py-2 text-sm">
                                    <span className="me-auto">{one.name} <span className="text-muted-foreground break-all">{one.email}</span></span>
                                    {manage && <Button type="button" variant="ghost" size="sm" onClick={() => setRemoving(one)}>{__('Remove')}</Button>}
                                </li>
                            ))}
                        </ol>
                    </div>
                )}
                {manage && (
                    <form className="flex flex-wrap items-end gap-2" onSubmit={(e) => { e.preventDefault(); adding.post(`/admin/academy/classes/${id}/students`, { preserveScroll: true, onSuccess: () => adding.reset() }); }}>
                        <div className="min-w-60 flex-1">
                            <Row label={__('Add a student')} htmlFor="email" error={adding.errors.email}>
                                <PersonPicker id="email" search="/admin/academy/classes/people" pick="email" value={adding.data.email} onChange={(email) => adding.setData('email', email)} />
                            </Row>
                        </div>
                        <Button type="submit" variant="secondary" disabled={adding.processing}>{__('Add')}</Button>
                    </form>
                )}
            </section>

            <Confirm open={removing !== null} onClose={() => setRemoving(null)} danger title={__('Remove')} question={__('Remove :name from the class?').replace(':name', removing?.name ?? '')}
                onYes={() => router.delete(`/admin/academy/classes/${id}/students/${removing?.place}`, { preserveScroll: true })} />
        </div>
    );
}
