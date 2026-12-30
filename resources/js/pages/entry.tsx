import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { boxed, Row, Toggle } from '@/components/field';
import { RichText } from '@/components/rich-text';
import { LanguageTabs, Translated, type Words } from '@/components/translated';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';

type Props = {
    title: string; id: number | null; view: string | null; machine: boolean; library: boolean; sent: boolean; pdf: string | null; picture: string | null;
    blog: { id: number; name: string }; languages: Record<string, string>;
    record: Words & { slug: string; written_on: string; published: boolean; notify: boolean; translations: Record<string, Words> };
};

export default function EntryEditor({ title, id, view, machine, library, sent, pdf, picture, blog, languages, record }: Props) {
    const today = new Date(Date.now() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10);
    const form = useForm({ ...record, written_on: record.written_on || today, pdf: null as File | null, picture: null as File | null, remove_pdf: false, remove_picture: false });
    const [language, setLanguage] = useState('en');
    const [round, setRound] = useState(0);
    const words = form.data.translations[language];
    const errors = form.errors as Record<string, string>;
    const back = `/admin/blogs/${blog.id}/entries`;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        form.transform((data) => (id ? { ...data, _method: 'put' } : data));
        form.post(id ? `${back}/${id}` : back, {
            preserveScroll: true, forceFormData: true,
            onSuccess: () => { form.setData((data) => ({ ...data, pdf: null, picture: null, remove_pdf: false, remove_picture: false })); setRound((n) => n + 1); },
            onError: (found) => { if (Object.keys(found).some((key) => !key.startsWith('translations.'))) setLanguage('en'); },
        });
    };

    const file = (name: 'pdf' | 'picture', label: string, accept: string, has: React.ReactNode, help?: string) => (
        <Row label={label} htmlFor={name} help={help} error={errors[name]}>
            <div className="flex flex-wrap items-center gap-3">
                {has}
                <input key={round} id={name} type="file" accept={accept} className="text-sm" onChange={(e) => form.setData(name, e.target.files?.[0] ?? null)} />
                {has && <Toggle label={__('Remove')} checked={form.data[`remove_${name}`]} onChange={(on) => form.setData(`remove_${name}`, on)} />}
            </div>
        </Row>
    );

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <div className="me-auto">
                    <p className="text-muted-foreground text-sm">{blog.name}</p>
                    <h1 className="text-2xl font-bold">{title}</h1>
                </div>
                <Button asChild variant="ghost"><Link href={back}>{__('Back to the list')}</Link></Button>
                {view && <Button asChild variant="outline"><a href={view} target="_blank" rel="noreferrer">{__('View')}</a></Button>}
                <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
            </div>
            <LanguageTabs languages={languages} value={language} onChange={setLanguage} />
            {words && <Translated key={language} language={language} words={words} original={form.data} summary machine={machine} errors={errors}
                onChange={(change) => form.setData((data) => ({ ...data, translations: { ...data.translations, [language]: { ...data.translations[language], ...change } } }))} />}
            <div className={words ? 'hidden' : 'contents'}>
                <Row label={__('Title')} htmlFor="title" error={errors.title}>
                    <Input id="title" required={!words} value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />
                </Row>
                <Row label={__('Date')} htmlFor="written_on" error={errors.written_on}>
                    <Input id="written_on" type="date" value={form.data.written_on} onChange={(e) => form.setData('written_on', e.target.value)} />
                </Row>
                <Row label={__('Summary')} htmlFor="excerpt" error={errors.excerpt}>
                    <textarea id="excerpt" className={boxed} rows={2} maxLength={500} value={form.data.excerpt} onChange={(e) => form.setData('excerpt', e.target.value)} />
                </Row>
                <Row label={__('Text')} error={errors.body}>
                    <RichText value={form.data.body} onChange={(body) => form.setData('body', body)} images={library} />
                </Row>
                {file('pdf', __('PDF'), 'application/pdf', pdf && <span className="text-sm">{pdf}</span>, __('Shown on the page, with a link to download it. Up to 20 MB.'))}
                {file('picture', __('Picture'), 'image/jpeg,image/png,image/gif,image/webp,image/avif', picture && <img src={picture} alt="" className="h-16 rounded-md border object-cover" />)}
                <Row label={__('Web address')} htmlFor="slug" help={__('Small letters, numbers and dashes. Leave it empty to make it from the title.')} error={errors.slug}>
                    <Input id="slug" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                </Row>
                <Toggle label={__('Published')} help={__('When off, only editors can see it.')} checked={form.data.published} onChange={(on) => form.setData('published', on)} />
                {!sent && <Toggle label={__('Email followers when it is published')} checked={form.data.notify} onChange={(on) => form.setData('notify', on)} />}
            </div>
        </form>
    );
}
