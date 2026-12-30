import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { boxed, Row, Toggle } from '@/components/field';
import { MediaPicker, type Media } from '@/components/media-picker';
import { Confirm } from '@/components/modal';
import { RichText } from '@/components/rich-text';
import { LanguageTabs, Translated, type Words } from '@/components/translated';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { arrayMove } from '@dnd-kit/sortable';
import { Sortable } from '@/components/sortable';
import { LibraryFields } from '@/components/library-fields';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';

type Named = { id: number; title: string };
type Student = { id: number; name: string; email: string; finished: boolean; skip: boolean };
type Props = {
    title: string; id: number | null; view: string | null; machine: boolean; currency: string;
    record: Words & { slug: string; image_id: number | null; audience: string; published: boolean; price: string; months: number | string; payments: number | string; payment_amount: string; approval: boolean; certificate: boolean; library: boolean; library_months: number | string; requires_id: number | null; courses: number[]; translations: Record<string, Words> };
    image: Pick<Media, 'id' | 'thumb_url' | 'title'> | null; courses: Named[]; others: Named[]; students: Student[];
    audiences: { value: string; label: string }[]; languages: Record<string, string>;
};

const slugify = (text: string) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
const stay = { preserveScroll: true, preserveState: true };

export default function ProgramEditor({ title, id, currency, view, machine, record, image, courses, others, students, audiences, languages }: Props) {
    const form = useForm(record);
    const adding = useForm({ email: '' });
    const [picture, setPicture] = useState(image);
    const [picking, setPicking] = useState(false);
    const [language, setLanguage] = useState('en');
    const [removing, setRemoving] = useState<Student | null>(null);
    const words = form.data.translations[language];
    const errors = form.errors as Record<string, string>;
    const chosen = form.data.courses;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        const options = { preserveScroll: true, onError: (found: object) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); } };
        if (id) form.put(`/admin/programs/${id}`, options);
        else form.post('/admin/programs', options);
    };

    const move = (at: number, by: number) => {
        const next = [...chosen];
        [next[at], next[at + by]] = [next[at + by], next[at]];
        form.setData('courses', next);
    };

    const add = (event: React.FormEvent) => {
        event.preventDefault();
        adding.post(`/admin/programs/${id}/students`, { ...stay, onSuccess: () => adding.reset() });
    };

    return (
        <div className="grid max-w-3xl gap-6">
            <form onSubmit={save} className="grid gap-4">
                <Head title={title} />
                <LeaveGuard dirty={form.isDirty} />
                <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                    <h1 className="me-auto text-2xl font-bold">{title}</h1>
                    <Button asChild variant="ghost"><Link href="/admin/programs">{__('All programs')}</Link></Button>
                    {view && <Button asChild variant="outline"><a href={view} target="_blank" rel="noreferrer">{__('View')}</a></Button>}
                    <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
                </div>
                <LanguageTabs languages={languages} value={language} onChange={setLanguage} />
                {words && <Translated key={language} language={language} words={words} original={form.data} summary machine={machine} errors={errors}
                    onChange={(change) => form.setData((data) => ({ ...data, translations: { ...data.translations, [language]: { ...data.translations[language], ...change } } }))} />}
                <div className={words ? 'hidden' : 'contents'}>
                    <Row label={__('Title')} htmlFor="title" error={errors.title}>
                        <Input id="title" required={!words} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)}
                            onBlur={() => !form.data.slug && form.setData('slug', slugify(form.data.title))} />
                    </Row>
                    <Row label={__('Web address')} htmlFor="slug" help={__('Small letters, numbers and dashes.')} error={errors.slug}>
                        <div className="flex items-center gap-1">
                            <span className="text-muted-foreground text-sm">/programs/</span>
                            <Input id="slug" required={!words} value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                        </div>
                    </Row>
                    <Row label={__('Summary')} htmlFor="excerpt" help={__('A line or two for the list of programs.')} error={errors.excerpt}>
                        <textarea id="excerpt" className={boxed} rows={2} maxLength={500} value={form.data.excerpt} onChange={(e) => form.setData('excerpt', e.target.value)} />
                    </Row>
                    <Row label={__('Description')} error={errors.body}>
                        <RichText value={form.data.body} onChange={(body) => form.setData('body', body)} />
                    </Row>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">{__('Courses')}</legend>
                        <p className="text-muted-foreground text-sm">{__('In the order they are taken. A course can be in more than one program.')}</p>
                        <Sortable ids={chosen.map(String)} onMove={(from, to) => form.setData('courses', arrayMove(chosen, from, to))}>
                            {(i) => (
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="min-w-40 flex-1">{i + 1}. {courses.find((one) => one.id === chosen[i])?.title}</span>
                                    <Button type="button" variant="ghost" size="sm" disabled={i === 0} onClick={() => move(i, -1)}>{__('Up')}</Button>
                                    <Button type="button" variant="ghost" size="sm" disabled={i === chosen.length - 1} onClick={() => move(i, 1)}>{__('Down')}</Button>
                                    <Button type="button" variant="ghost" size="sm" onClick={() => form.setData('courses', chosen.filter((other) => other !== chosen[i]))}>{__('Remove')}</Button>
                                </div>
                            )}
                        </Sortable>
                        <select className={boxed} aria-label={__('Add a course')} value="" onChange={(e) => e.target.value && form.setData('courses', [...chosen, Number(e.target.value)])}>
                            <option value="">{__('Add a course')}</option>
                            {courses.filter((one) => !chosen.includes(one.id)).map((one) => <option key={one.id} value={one.id}>{one.title}</option>)}
                        </select>
                    </fieldset>
                    <Row label={__('Required before this program')} htmlFor="requires" help={__('Another program a student has to finish before starting this one. You can let a student skip it.')} error={errors.requires_id}>
                        <select id="requires" className={boxed} value={form.data.requires_id ?? ''} onChange={(e) => form.setData('requires_id', e.target.value ? Number(e.target.value) : null)}>
                            <option value="">{__('Nothing')}</option>
                            {others.map((one) => <option key={one.id} value={one.id}>{one.title}</option>)}
                        </select>
                    </Row>
                    <Row label={__('Main image')} error={errors.image_id}>
                        <div className="flex items-center gap-3">
                            {picture?.thumb_url && <img src={picture.thumb_url} alt={picture.title ?? ''} className="size-20 rounded-md object-cover" />}
                            <Button type="button" variant="outline" onClick={() => setPicking(true)}>{__('Choose image')}</Button>
                            {picture && <Button type="button" variant="ghost" onClick={() => { setPicture(null); form.setData('image_id', null); }}>{__('Remove')}</Button>}
                        </div>
                    </Row>
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        <Row label={__('Price to enroll (:currency)').replace(':currency', currency)} htmlFor="price" help={__('Leave empty if no one needs to enroll. Enter 0 to let them enroll free.')} error={errors.price}>
                            <Input id="price" inputMode="decimal" value={form.data.price} onChange={(e) => form.setData('price', e.target.value.trim())} />
                        </Row>
                        <Row label={__('Months it stays open')} htmlFor="months" help={__('Leave empty to keep it open for good.')} error={errors.months}>
                            <Input id="months" type="number" min={1} max={600} value={form.data.months} onChange={(e) => form.setData('months', e.target.value)} />
                        </Row>
                    </div>
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        <Row label={__('Monthly payments')} htmlFor="payments" help={__('Leave empty to require full payment. PayPal takes one each month, starting right away.')} error={errors.payments}>
                            <Input id="payments" type="number" min={2} max={60} value={form.data.payments} onChange={(e) => form.setData('payments', e.target.value)} />
                        </Row>
                        <Row label={__('Each payment (:currency)').replace(':currency', currency)} htmlFor="payment-amount" help={__('A discount code takes the same share off each one.')} error={errors.payment_amount}>
                            <Input id="payment-amount" inputMode="decimal" value={form.data.payment_amount} onChange={(e) => form.setData('payment_amount', e.target.value.trim())} />
                        </Row>
                    </div>
                    <Toggle label={__('Gives a certificate')} help={__('A student gets it on completing it. Set what it says under Settings, Certificates.')} checked={form.data.certificate} onChange={(value) => form.setData('certificate', value)} />
                    <LibraryFields on={form.data.library} months={form.data.library_months} label={__('Months it stays open after they finish')} errors={form.errors as Record<string, string>}
                        onChange={(change) => form.setData((data) => ({ ...data, ...change }))} />
                    <Toggle label={__('Staff approve each student first')} help={__('They apply on its page. Approving sends them the link to pay, and paying enrolls them. Needs a price, or 0.')}
                        checked={form.data.approval} onChange={(value) => form.setData('approval', value)} />
                    {errors.approval && <p role="alert" className="text-destructive text-sm">{errors.approval}</p>}
                    <Row label={__('Who can take it')} htmlFor="audience" help={__('Anyone else does not see it in the list or in search. To sell to people who have no account yet, choose Everyone.')} error={errors.audience}>
                        <select id="audience" className={boxed} value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>
                            {audiences.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}
                            {!audiences.some((choice) => choice.value === form.data.audience) && <option value={form.data.audience}>{__('a level that was removed')}</option>}
                        </select>
                    </Row>
                    <Toggle label={__('Published')} help={__('When off, only editors can see it.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
                </div>
            </form>
            {id && (
                <section className="grid gap-2">
                    <h2 className="text-lg font-bold">{__('Students')}</h2>
                    <p className="text-muted-foreground text-sm">{__('Add a student to record that they finished, or to let them skip the required program.')}</p>
                    <form onSubmit={add} className="flex flex-wrap items-start gap-2">
                        <div className="grid min-w-60 flex-1 gap-1">
                            <Input type="email" required aria-label={__('Email of their account')} placeholder={__('Email of their account')} value={adding.data.email} onChange={(e) => adding.setData('email', e.target.value)} />
                            {adding.errors.email && <p role="alert" className="text-destructive text-sm">{adding.errors.email}</p>}
                        </div>
                        <Button type="submit" variant="outline" disabled={adding.processing}>{__('Add')}</Button>
                    </form>
                    <ul className="grid gap-2">
                        {students.map((one) => (
                            <li key={one.id} className="grid gap-2 rounded-md border p-2">
                                <div className="flex flex-wrap items-center gap-2">
                                    <span className="min-w-40 flex-1">{one.name} <span className="text-muted-foreground text-sm">{one.email}</span></span>
                                    <Button type="button" variant="ghost" size="sm" onClick={() => setRemoving(one)}>{__('Remove')}</Button>
                                </div>
                                <Toggle label={__('Finished')} checked={one.finished} onChange={(finished) => router.put(`/admin/program-students/${one.id}`, { finished }, stay)} />
                                {record.requires_id !== null && <Toggle label={__('May skip the required program')} checked={one.skip} onChange={(skip) => router.put(`/admin/program-students/${one.id}`, { skip }, stay)} />}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <Confirm open={removing !== null} title={__('Remove')} question={__('Take :name off this program? What was recorded about them here is lost.').replace(':name', removing?.name ?? '')}
                onClose={() => setRemoving(null)} onYes={() => router.delete(`/admin/program-students/${removing?.id}`, stay)} />
            {picking && <MediaPicker onClose={() => setPicking(false)} onPick={(file) => { setPicture(file); form.setData('image_id', file.id); setPicking(false); }} />}
        </div>
    );
}
