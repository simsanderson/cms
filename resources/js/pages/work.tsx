import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { boxed, Row, Toggle } from '@/components/field';
import { RichText } from '@/components/rich-text';
import { LanguageTabs, Translated, type Words } from '@/components/translated';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { arrayMove } from '@dnd-kit/sortable';
import { Sortable } from '@/components/sortable';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';

type Question = { id: string | null; q: string; type: string; options: string[]; right: number[]; answers: string[] };
type Props = {
    title: string; id: number | null; course: { id: number; title: string }; lessons: { id: number; title: string }[]; view: string | null; machine: boolean;
    record: { kind: string; title: string; body: string; lesson_id: number | null; published: boolean; pass_mark: number | string; attempts: number | string; questions: Question[]; translations: Record<string, Words> };
    languages: Record<string, string>;
};

export default function WorkEditor({ title, id, course, lessons, view, machine, record, languages }: Props) {
    const form = useForm(record);
    const [language, setLanguage] = useState('en');
    const words = form.data.translations[language];
    const errors = form.errors as Record<string, string>;
    const questions = form.data.questions;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onError: (found: object) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); } };
        if (id) form.put(`/admin/work/${id}`, options);
        else form.post(`/admin/courses/${course.id}/work`, options);
    };

    const set = (at: number, change: Partial<Question>) => form.setData('questions', questions.map((one, i) => (i === at ? { ...one, ...change } : one)));

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href={`/admin/courses/${course.id}/edit`}>{__('Back to the course')}</Link></Button>
                {view && <Button asChild variant="outline"><a href={view} target="_blank" rel="noreferrer">{__('View')}</a></Button>}
                <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
            </div>
            <p className="text-muted-foreground text-sm">{course.title}</p>
            <LanguageTabs languages={languages} value={language} onChange={setLanguage} />
            {words && <Translated key={language} language={language} words={words} original={form.data} machine={machine} errors={errors}
                onChange={(change) => form.setData((data) => ({ ...data, translations: { ...data.translations, [language]: { ...data.translations[language], ...change } } }))} />}
            <div className={words ? 'hidden' : 'contents'}>
                <Row label={__('Type')} htmlFor="kind" error={errors.kind}>
                    <select id="kind" className={boxed} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)}>
                        <option value="assignment">{__('Assignment, graded by staff')}</option>
                        <option value="test">{__('Test')}</option>
                    </select>
                </Row>
                <Row label={__('Title')} htmlFor="title" error={errors.title}>
                    <Input id="title" required={!words} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                </Row>
                <Row label={__('Instructions')} error={errors.body}>
                    <RichText value={form.data.body} onChange={(body) => form.setData('body', body)} />
                </Row>
                <Row label={__('Shown with lesson')} htmlFor="lesson_id" help={__('Students see it on that lesson’s page and on the course page.')} error={errors.lesson_id}>
                    <select id="lesson_id" className={boxed} value={form.data.lesson_id ?? ''} onChange={(e) => form.setData('lesson_id', e.target.value ? Number(e.target.value) : null)}>
                        <option value="">{__('Course page only')}</option>
                        {lessons.map((one) => <option key={one.id} value={one.id}>{one.title}</option>)}
                    </select>
                </Row>
                {form.data.kind === 'test' && (
                    <>
                        <div className="grid items-start gap-4 sm:grid-cols-2">
                            <Row label={__('Pass mark (%)')} htmlFor="pass_mark" error={errors.pass_mark}>
                                <Input id="pass_mark" type="number" min={0} max={100} value={form.data.pass_mark} onChange={(e) => form.setData('pass_mark', e.target.value)} />
                            </Row>
                            <Row label={__('Times it may be taken')} htmlFor="attempts" help={__('Leave empty for no limit.')} error={errors.attempts}>
                                <Input id="attempts" type="number" min={1} max={100} value={form.data.attempts} onChange={(e) => form.setData('attempts', e.target.value)} />
                            </Row>
                        </div>
                        <fieldset className="grid gap-3">
                            <legend className="mb-1 text-sm font-medium">{__('Questions')}</legend>
                            <p className="text-muted-foreground text-sm">{__('Tests are graded automatically, except written answers, which staff grade. Questions are translated on the Translations screen.')}</p>
                            {errors.questions && <p className="text-destructive text-sm">{errors.questions}</p>}
                            <Sortable ids={questions.map((_, i) => String(i))} onMove={(from, to) => form.setData('questions', arrayMove(questions, from, to))}>
                                {(i) => { const one = questions[i]; return (
                                <div className="grid gap-2">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Input className="min-w-60 flex-1" required={!words} aria-label={__('Question')} placeholder={__('Question')} value={one.q} onChange={(e) => set(i, { q: e.target.value })} />
                                        <div className="w-56"><select className={boxed} aria-label={__('Kind of answer')} value={one.type} onChange={(e) => set(i, { type: e.target.value, right: [] })}>
                                            <option value="one">{__('One right choice')}</option>
                                            <option value="many">{__('Several right choices')}</option>
                                            <option value="text">{__('Short answer')}</option>
                                            <option value="written">{__('Written, read by staff')}</option>
                                        </select></div>
                                        <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('questions', questions.filter((_, at) => at !== i))}>{__('Remove')}</Button>
                                    </div>
                                    {(one.type === 'one' || one.type === 'many') && (
                                        <>
                                            {one.options.map((option, n) => (
                                                <div key={n} className="flex items-center gap-2">
                                                    <input type={one.type === 'one' ? 'radio' : 'checkbox'} name={`right-${i}`} className="accent-primary size-4" aria-label={__('Right answer')} checked={one.right.includes(n)}
                                                        onChange={(e) => set(i, { right: one.type === 'one' ? [n] : e.target.checked ? [...one.right, n] : one.right.filter((other) => other !== n) })} />
                                                    <Input aria-label={__('Choice')} placeholder={__('Choice')} value={option} onChange={(e) => set(i, { options: one.options.map((other, at) => (at === n ? e.target.value : other)) })} />
                                                    <Button type="button" variant="ghost" size="sm" onClick={() => set(i, { options: one.options.filter((_, at) => at !== n), right: one.right.filter((at) => at !== n).map((at) => (at > n ? at - 1 : at)) })}>{__('Remove')}</Button>
                                                </div>
                                            ))}
                                            <div><Button type="button" variant="outline" size="sm" onClick={() => set(i, { options: [...one.options, ''] })}>{__('Add an option')}</Button></div>
                                        </>
                                    )}
                                    {one.type === 'text' && (
                                        <textarea className={boxed} rows={3} aria-label={__('Answers that count as right, one on each line')} placeholder={__('Answers that count as right, one on each line')}
                                            value={one.answers.join('\n')} onChange={(e) => set(i, { answers: e.target.value.split('\n') })} />
                                    )}
                                    {errors[`questions.${i}.q`] && <p role="alert" className="text-destructive text-sm">{errors[`questions.${i}.q`]}</p>}
                                </div>
                                ); }}
                            </Sortable>
                            <div><Button type="button" variant="outline" size="sm" onClick={() => form.setData('questions', [...questions, { id: null, q: '', type: 'one', options: ['', ''], right: [], answers: [] }])}>{__('Add a question')}</Button></div>
                        </fieldset>
                    </>
                )}
                <Toggle label={__('Published')} help={__('When off, only editors can see it.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
            </div>
        </form>
    );
}
