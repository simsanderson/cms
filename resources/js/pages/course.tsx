import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { boxed, Row, Toggle } from '@/components/field';
import { MediaPicker, type Media } from '@/components/media-picker';
import { Confirm } from '@/components/modal';
import { RichText } from '@/components/rich-text';
import { LanguageTabs, Translated, type Words } from '@/components/translated';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Sortable, useKeptOrder } from '@/components/sortable';
import { LibraryFields } from '@/components/library-fields';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';
import { Recover } from '@/components/recover';
import { EditorHeader, publishing } from '@/components/editor-header';
import { slugify } from '@/lib/slug';

type Lesson = { id: number; title: string; published: boolean };
type Props = {
    teaching: boolean; title: string; id: number | null; view: string | null; machine: boolean; currency: string;
    record: Words & { slug: string; image_id: number | null; audience: string; published: boolean; price: string; months: number | string; approval: boolean; in_order: boolean; opens_after_days: number | string; certificate: boolean; library: boolean; library_months: number | string; translations: Record<string, Words>; markers: number[]; category: string };
    categories: string[];
    works: { id: number; title: string; kind: string; published: boolean }[]; staff: { id: number; name: string }[];
    image: Pick<Media, 'id' | 'thumb_url' | 'title'> | null; lessons: Lesson[];
    audiences: { value: string; label: string }[]; languages: Record<string, string>;
};

export default function CourseEditor({ categories, title, id, currency, view, machine, record, image, lessons, works, staff, audiences, languages, teaching }: Props) {
    const form = useForm(record);
    const [picture, setPicture] = useState(image);
    const [picking, setPicking] = useState(false);
    const [language, setLanguage] = useState('en');
    // A saved course opens on its lessons, which is what is worked on; a new one on its details.
    const [part, setPart] = useState<'lessons' | 'work' | 'details'>(() => {
        const kept = id ? ((sessionStorage.getItem('course-part') as 'lessons') ?? 'lessons') : 'details';

        return teaching && kept === 'details' ? 'lessons' : kept;
    });
    const show = (next: 'lessons' | 'work' | 'details') => { setPart(next); sessionStorage.setItem('course-part', next); };
    const [removing, setRemoving] = useState<Lesson | null>(null);
    const [dropping, setDropping] = useState<{ id: number; title: string } | null>(null);
    const words = form.data.translations[language];
    const [orderedLessons, moveLesson] = useKeptOrder(lessons, `/admin/courses/${id}/lessons/order`);
    const [orderedWorks, moveWork] = useKeptOrder(works, `/admin/courses/${id}/work/order`);
    const errors = form.errors as Record<string, string>;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        const publish = publishing(event);
        const options = { preserveScroll: true, onSuccess: () => { if (publish !== undefined) form.setData('published', publish); }, onError: (found: object) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); } };
        form.transform((data) => (publish === undefined ? data : { ...data, published: publish }));
        if (id) form.put(`/admin/courses/${id}`, options);
        else form.post('/admin/courses', options);
    };

    return (
        <div className="grid max-w-3xl gap-4">
            <form onSubmit={save} className="grid gap-4">
                <Head title={title} />
                <LeaveGuard dirty={form.isDirty} />
                <Recover data={form.data} extra={{ picture }} dirty={form.isDirty} restore={(data, e) => { form.setData((now) => ({ ...now, ...data })); setPicture(e?.picture ?? null); }} />
                <EditorHeader title={title} back={teaching ? { href: '/admin/academy/classes', label: __('All classes') } : { href: '/admin/courses', label: __('All courses') }}
                    history={id && !teaching ? `/admin/courses/${id}/history` : null} view={view} published={teaching ? undefined : record.published} saving={form.processing} save={!teaching} />
                {id && (
                    <div role="tablist" className="flex flex-wrap gap-1 border-b">
                        {([['lessons', `${__('Lessons')} (${lessons.length})`], ['work', `${__('Assignments and tests')} (${works.length})`], ...(teaching ? [] : [['details', __('Course details')] as const])] as const).map(([key, label]) => (
                            <button key={key} type="button" role="tab" aria-selected={part === key} onClick={() => show(key)}
                                className={'-mb-px border-b-2 px-3 py-2 text-sm ' + (part === key ? 'border-primary text-primary font-medium' : 'border-transparent')}>{label}</button>
                        ))}
                    </div>
                )}
                <div className={part === 'details' ? 'contents' : 'hidden'}>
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
                            <span className="text-muted-foreground text-sm">/courses/</span>
                            <Input id="slug" required={!words} value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                        </div>
                    </Row>
                    <Row label={__('Summary')} htmlFor="excerpt" help={__('A line or two for the list of courses.')} error={errors.excerpt}>
                        <textarea id="excerpt" className={boxed} rows={2} maxLength={500} value={form.data.excerpt} onChange={(e) => form.setData('excerpt', e.target.value)} />
                    </Row>
                    <Row label={__('Category')} htmlFor="category" help={__('Courses with the same one are listed together.')} error={errors.category}>
                        <Input id="category" list="categories" maxLength={100} value={form.data.category} onChange={(e) => form.setData('category', e.target.value)} />
                        <datalist id="categories">{categories.map((one) => <option key={one} value={one} />)}</datalist>
                    </Row>
                    <Row label={__('Description')} error={errors.body}>
                        <RichText value={form.data.body} onChange={(body) => form.setData('body', body)} />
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
                    <Toggle label={__('Staff approve each student first')} help={__('They apply on its page. Approving sends them the link to pay, and paying enrolls them. Needs a price, or 0.')}
                        checked={form.data.approval} onChange={(value) => form.setData('approval', value)} />
                    {errors.approval && <p role="alert" className="text-destructive text-sm">{errors.approval}</p>}
                    <Row label={__('Who can take it')} htmlFor="audience" help={__('Anyone else does not see it in the list or in search. To sell to people who have no account yet, choose Everyone.')} error={errors.audience}>
                        <select id="audience" className={boxed} value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>
                            {audiences.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}
                            {!audiences.some((choice) => choice.value === form.data.audience) && <option value={form.data.audience}>{__('a level that was removed')}</option>}
                        </select>
                    </Row>
                    <fieldset className="grid gap-1">
                        <legend className="mb-1 text-sm font-medium">{__('Who is told when work is handed in')}</legend>
                        <p className="text-muted-foreground text-sm">{__('With nobody ticked, everyone who can grade is told.')}</p>
                        {staff.map((one) => (
                            <Toggle key={one.id} label={one.name} checked={form.data.markers.includes(one.id)}
                                onChange={(on) => form.setData('markers', on ? [...form.data.markers, one.id] : form.data.markers.filter((other) => other !== one.id))} />
                        ))}
                    </fieldset>
                    <Toggle label={__('Lessons are taken in order')} help={__('Each opens when the one before is finished. Off: any order.')} checked={form.data.in_order} onChange={(value) => form.setData('in_order', value)} />
                    <Row label={__('Days after joining before the lessons open')} htmlFor="opens_after_days" error={(form.errors as Record<string, string>).opens_after_days}>
                        <input id="opens_after_days" type="number" min={0} className={boxed} value={form.data.opens_after_days} onChange={(e) => form.setData('opens_after_days', e.target.value)} />
                    </Row>
                    <Toggle label={__('Gives a certificate')} help={__('A student gets it on completing it.')} checked={form.data.certificate} onChange={(value) => form.setData('certificate', value)} />
                    <Link className="ps-6 text-xs underline" href="/admin/settings?tab=certificates">{__('Set what it says under Settings, Certificates.')}</Link>
                    <LibraryFields on={form.data.library} months={form.data.library_months} label={__('Months it stays open after they finish')} errors={form.errors as Record<string, string>}
                        onChange={(change) => form.setData((data) => ({ ...data, ...change }))} />
                    <Toggle label={__('Published')} help={__('When off, only editors can see it.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
                </div>
                </div>
            </form>
            <section className={part === 'lessons' || !id ? 'grid gap-2' : 'hidden'}>
                <div className="flex flex-wrap items-center gap-2">
                    <h2 className="me-auto text-lg font-bold">{__('Lessons')}</h2>
                    {id && <Button asChild variant="outline"><Link href={`/admin/courses/${id}/lessons/create`}>{__('Add a lesson')}</Link></Button>}
                </div>
                {!id && <p className="text-muted-foreground text-sm">{__('Save the course first, then add its lessons.')}</p>}
                <Sortable ids={orderedLessons.map((one) => String(one.id))} onMove={moveLesson}>
                    {(i) => { const one = orderedLessons[i]; return (
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="min-w-40 flex-1">{i + 1}. {one.title}{!one.published && <span className="text-muted-foreground"> · {__('Draft')}</span>}</span>
                            <Button type="button" variant="ghost" size="sm" disabled={i === 0} onClick={() => router.post(`/admin/lessons/${one.id}/move`, { by: -1 }, { preserveScroll: true, preserveState: true })}>{__('Up')}</Button>
                            <Button type="button" variant="ghost" size="sm" disabled={i === orderedLessons.length - 1} onClick={() => router.post(`/admin/lessons/${one.id}/move`, { by: 1 }, { preserveScroll: true, preserveState: true })}>{__('Down')}</Button>
                            <Button asChild variant="outline" size="sm"><Link href={`/admin/lessons/${one.id}/edit`}>{__('Edit')}</Link></Button>
                            <Button type="button" variant="ghost" size="sm" className="text-destructive" onClick={() => setRemoving(one)}>{__('Delete')}</Button>
                        </div>
                    ); }}
                </Sortable>
            </section>
            {id && part === 'work' && (
                <section className="grid gap-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <h2 className="me-auto text-lg font-bold">{__('Assignments and tests')}</h2>
                        <Button asChild variant="outline"><Link href={`/admin/courses/${id}/work/create`}>{__('Add an assignment or test')}</Link></Button>
                    </div>
                    <Sortable ids={orderedWorks.map((one) => String(one.id))} onMove={moveWork}>
                        {(i) => { const one = orderedWorks[i]; return (
                            <div className="flex flex-wrap items-center gap-2">
                                <span className="min-w-40 flex-1">{one.title} <span className="text-muted-foreground text-sm">· {one.kind === 'test' ? __('Test') : __('Assignment')}{!one.published && ` · ${__('Draft')}`}</span></span>
                                <Button type="button" variant="ghost" size="sm" disabled={i === 0} onClick={() => router.post(`/admin/work/${one.id}/move`, { by: -1 }, { preserveScroll: true, preserveState: true })}>{__('Up')}</Button>
                                <Button type="button" variant="ghost" size="sm" disabled={i === orderedWorks.length - 1} onClick={() => router.post(`/admin/work/${one.id}/move`, { by: 1 }, { preserveScroll: true, preserveState: true })}>{__('Down')}</Button>
                                <Button asChild variant="outline" size="sm"><Link href={`/admin/work/${one.id}/edit`}>{__('Edit')}</Link></Button>
                                <Button type="button" variant="ghost" size="sm" className="text-destructive" onClick={() => setDropping(one)}>{__('Delete')}</Button>
                            </div>
                        ); }}
                    </Sortable>
                </section>
            )}
            <Confirm open={dropping !== null} danger title={__('Delete')} question={__('Delete :name? What students handed in for it is deleted too.').replace(':name', dropping?.title ?? '')}
                onClose={() => setDropping(null)} onYes={() => router.delete(`/admin/work/${dropping?.id}`, { preserveScroll: true, preserveState: true })} />
            <Confirm open={removing !== null} danger title={__('Delete')} question={__('Delete :name? Its text, and students’ notes and progress on it, are lost. Files in Media stay.').replace(':name', removing?.title ?? '')}
                onClose={() => setRemoving(null)} onYes={() => router.delete(`/admin/lessons/${removing?.id}`, { preserveScroll: true, preserveState: true })} />
            {picking && <MediaPicker onClose={() => setPicking(false)} onPick={(file) => { setPicture(file); form.setData('image_id', file.id); setPicking(false); }} />}
        </div>
    );
}
