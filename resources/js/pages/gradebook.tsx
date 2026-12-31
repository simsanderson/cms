import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { boxed } from '@/components/field';
import { LeaveGuard } from '@/components/leave-guard';
import { Confirm } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

type Item = { id: number; title: string; linked: boolean; weight: number; share: number };
type Student = {
    user: number; name: string; scores: Record<string, { auto: number | null; typed: number | null }>; missing: number;
    percent: number | null; letter: string | null; override: string; final: number | null; grade: string | null;
};
type Props = {
    title: string; id: number; about: string[]; released: string | null; passFail: boolean; manage: boolean;
    choices: string[]; items: Item[]; waiting: number; students: Student[];
};
type Changes = { weights: Record<string, string>; scores: Record<string, Record<string, string>>; finals: Record<string, string> };

export default function Gradebook({ title, id, about, released, passFail, choices, items, waiting, students }: Props) {
    const path = `/admin/academy/classes/${id}/grades`;
    // Only what was changed is kept here, so adding a mark does not lose scores being typed.
    const form = useForm<Changes>({ weights: {}, scores: {}, finals: {} });
    const adding = useForm({ name: '', weight: '1' });
    const [removing, setRemoving] = useState<Item | null>(null);
    const [asking, setAsking] = useState<'release' | 'back' | null>(null);
    const dirty = Object.keys(form.data.weights).length + Object.keys(form.data.scores).length + Object.keys(form.data.finals).length > 0;
    const locked = released !== null;
    const names: Record<string, string> = { P: __('P, passed'), I: __('I, incomplete'), W: __('W, withdrawn') };
    if (passFail) names.F = __('F, failed');

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        form.post(path, { preserveScroll: true, onSuccess: () => form.setData({ weights: {}, scores: {}, finals: {} }) });
    };
    const missing = students.filter((one) => !one.override).reduce((sum, one) => sum + one.missing, 0);
    const problem = Object.values(form.errors)[0];

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={__('Grades') + ' · ' + title} />
            <LeaveGuard dirty={dirty} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href="/admin/academy/classes">{__('All classes')}</Link></Button>
                <Button asChild variant="outline"><Link href={`/admin/academy/classes/${id}`}>{__('Attendance')}</Link></Button>
                {!locked && <Button type="submit" disabled={form.processing || !dirty}>{__('Save')}</Button>}
            </div>
            <p className="text-muted-foreground text-sm">{[...about, passFail ? __('Pass or fail') : __('Letter grades')].join(' · ')}</p>
            {locked && (
                <div className="border-input flex flex-wrap items-center gap-3 rounded-md border p-3 text-sm">
                    <p className="me-auto">{__('Final grades were released on :date. Students see them and they are on their transcripts.').replace(':date', released)}</p>
                    <Button type="button" variant="outline" size="sm" onClick={() => setAsking('back')}>{__('Take the grades back')}</Button>
                </div>
            )}
            {problem && <p className="text-destructive text-sm" role="alert">{problem}</p>}

            <section className="bg-card grid gap-3 rounded-lg border p-4">
                <h2 className="text-lg font-semibold">{__('What is graded')}</h2>
                <p className="text-muted-foreground text-xs">{__('A higher weight counts for more. 2 counts twice as much as 1.')}</p>
                {items.length === 0 ? <p className="text-muted-foreground text-sm">{__('Nothing yet. Add the course’s assignments and tests, or a mark of your own.')}</p> : (
                    <ul className="divide-y">
                        {items.map((item) => (
                            <li key={item.id} className="flex flex-wrap items-center gap-3 py-2">
                                <div className="me-auto min-w-0">
                                    <p className="font-medium">{item.title}</p>
                                    <p className="text-muted-foreground text-xs">{(item.linked ? __('From the course · :share% of the grade') : __('Marked by you · :share% of the grade')).replace(':share', String(item.share))}</p>
                                </div>
                                <label className="flex items-center gap-2 text-sm">{__('Weight')}
                                    <Input type="number" min={0} max={1000} step="any" disabled={locked} className="w-20" value={form.data.weights[item.id] ?? String(item.weight)}
                                        onChange={(e) => form.setData('weights', { ...form.data.weights, [item.id]: e.target.value })} />
                                </label>
                                {!locked && <Button type="button" variant="ghost" size="sm" onClick={() => setRemoving(item)}>{__('Remove')}</Button>}
                            </li>
                        ))}
                    </ul>
                )}
                {!locked && (
                    <div className="flex flex-wrap items-end gap-2">
                        <label className="grid min-w-40 flex-1 gap-1 text-sm">{__('New mark, such as Participation')}
                            <Input value={adding.data.name} maxLength={120} onChange={(e) => adding.setData('name', e.target.value)}
                                onKeyDown={(e) => { if (e.key === 'Enter') { e.preventDefault(); add(); } }} />
                        </label>
                        <label className="grid gap-1 text-sm">{__('Weight')}
                            <Input type="number" min={0} max={1000} step="any" className="w-20" value={adding.data.weight} onChange={(e) => adding.setData('weight', e.target.value)} />
                        </label>
                        <Button type="button" variant="secondary" disabled={adding.processing || !adding.data.name.trim()} onClick={() => add()}>{__('Add')}</Button>
                        {waiting > 0 && <Button type="button" variant="outline" onClick={() => router.post(`${path}/coursework`, {}, { preserveScroll: true, preserveState: true })}>{__('Add the course’s assignments and tests')}</Button>}
                    </div>
                )}
                {adding.errors.name && <p className="text-destructive text-sm">{adding.errors.name}</p>}
            </section>

            <section className="grid gap-3">
                <h2 className="text-lg font-semibold">{__('Students')}</h2>
                <p className="text-muted-foreground text-xs">{__('Scores are out of 100. A grey number comes from what the student handed in; type over it to change it. Totals update when you save.')}</p>
                {students.length === 0 && <p className="text-muted-foreground text-sm">{__('Nobody is registered yet.')}</p>}
                {students.map((one) => (
                    <div key={one.user} className="bg-card grid gap-3 rounded-lg border p-4">
                        <div className="flex flex-wrap items-baseline gap-2">
                            <h3 className="me-auto font-semibold">{one.name}</h3>
                            <p className="text-sm">
                                {one.percent === null ? __('No scores yet') : __('So far: :percent% (:grade)').replace(':percent', String(one.percent)).replace(':grade', one.letter ?? '')}
                                {one.missing > 0 && <span className="text-muted-foreground"> · {__(':count not scored').replace(':count', String(one.missing))}</span>}
                            </p>
                        </div>
                        <div className="grid gap-2 [grid-template-columns:repeat(auto-fill,minmax(9rem,1fr))]">
                            {items.map((item) => {
                                const score = one.scores[item.id];

                                return (
                                    <label key={item.id} className="grid content-end gap-1 text-xs">{item.title}
                                        <Input type="number" min={0} max={100} step="any" disabled={locked} placeholder={score?.auto?.toString() ?? '–'}
                                            value={form.data.scores[one.user]?.[item.id] ?? score?.typed?.toString() ?? ''}
                                            onChange={(e) => form.setData('scores', { ...form.data.scores, [one.user]: { ...form.data.scores[one.user], [item.id]: e.target.value } })} />
                                    </label>
                                );
                            })}
                            <label className="grid content-end gap-1 text-xs font-medium">{__('Final grade')}
                                <select disabled={locked} className={boxed} value={form.data.finals[one.user] ?? one.override}
                                    onChange={(e) => form.setData('finals', { ...form.data.finals, [one.user]: e.target.value })}>
                                    <option value="">{one.final === null || one.override ? __('From the scores') : __('From the scores: :grade (:percent%)').replace(':grade', one.grade ?? '').replace(':percent', String(one.final))}</option>
                                    {choices.map((choice) => <option key={choice} value={choice}>{names[choice] ?? choice}</option>)}
                                </select>
                            </label>
                        </div>
                    </div>
                ))}
            </section>

            {!locked && students.length > 0 && (
                <section className="bg-card grid gap-2 rounded-lg border p-4">
                    <h2 className="text-lg font-semibold">{__('Release final grades')}</h2>
                    <p className="text-sm">{__('This puts each grade on the student’s transcript and tells them.')}</p>
                    {missing > 0 && <p className="text-destructive text-sm">{__(':count scores are missing. They count as 0 in the final grade.').replace(':count', String(missing))}</p>}
                    <div className="flex flex-wrap items-center gap-3">
                        <Button type="button" disabled={dirty} onClick={() => setAsking('release')}>{__('Release final grades')}</Button>
                        {dirty && <span className="text-muted-foreground text-sm">{__('Save your changes first.')}</span>}
                    </div>
                </section>
            )}

            <Confirm open={removing !== null} onClose={() => setRemoving(null)} danger title={__('Remove')} question={__('Remove “:name” and the scores typed for it?').replace(':name', removing?.title ?? '')}
                onYes={() => router.delete(`${path}/items/${removing?.id}`, { preserveScroll: true, preserveState: true })} />
            <Confirm open={asking === 'release'} onClose={() => setAsking(null)} title={__('Release final grades')}
                question={missing > 0 ? __('Release the grades? :count missing scores count as 0. Every student is told.').replace(':count', String(missing)) : __('Release the grades? Every student is told.')}
                onYes={() => router.post(`${path}/release`, {}, { preserveScroll: true })} />
            <Confirm open={asking === 'back'} onClose={() => setAsking(null)} title={__('Take the grades back')}
                question={__('The grades come off the students’ transcripts until you release them again.')}
                onYes={() => router.post(`${path}/take-back`, {}, { preserveScroll: true })} />
        </form>
    );

    function add() {
        if (adding.data.name.trim()) {
            adding.post(`${path}/items`, { preserveScroll: true, preserveState: true, onSuccess: () => adding.reset() });
        }
    }
}
