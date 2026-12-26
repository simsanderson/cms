import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { boxed, Row, Toggle } from '@/components/field';
import { MediaPicker, type Media } from '@/components/media-picker';
import { RichText } from '@/components/rich-text';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

type Props = {
    title: string; path: string; prefix: string; kind: 'page' | 'post'; id: number | null;
    record: { title: string; slug: string; body: string; excerpt: string; published: boolean; is_home: boolean; image_id: number | null };
    image: Pick<Media, 'id' | 'thumb_url' | 'title'> | null;
    view: string | null;
    forms: { name: string; slug: string }[];
};

const slugify = (text: string) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

export default function Editor({ title, path, prefix, kind, id, record, image, view, forms }: Props) {
    const form = useForm(record);
    const [picked, setPicked] = useState(image);
    const [picking, setPicking] = useState(false);

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        if (id) form.put(`${path}/${id}`, { preserveScroll: true });
        else form.post(path);
    };

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <div className="flex flex-wrap items-center gap-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href={path}>{__('Back')}</Link></Button>
                {view && <Button asChild variant="outline"><a href={view} target="_blank" rel="noopener">{__('View')}</a></Button>}
                <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
            </div>
            <Row label={__('Title')} htmlFor="title" error={form.errors.title}>
                <Input id="title" required value={form.data.title} onChange={(e) => form.setData('title', e.target.value)}
                    // Suggest an address from the title, never overwriting one already there.
                    onBlur={() => !form.data.slug && form.setData('slug', slugify(form.data.title))} />
            </Row>
            <Row label={__('Address')} htmlFor="slug" help={__('Small letters, numbers and dashes.')} error={form.errors.slug}>
                <div className="flex items-center gap-1">
                    <span className="text-muted-foreground text-sm">{prefix}</span>
                    <Input id="slug" required value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                </div>
            </Row>
            {kind === 'post' && (
                <Row label={__('Summary')} htmlFor="excerpt" error={form.errors.excerpt}>
                    <textarea id="excerpt" className={boxed} rows={2} maxLength={500} value={form.data.excerpt ?? ''} onChange={(e) => form.setData('excerpt', e.target.value)} />
                </Row>
            )}
            <Row label={__('Main image')} error={form.errors.image_id}>
                <div className="flex items-center gap-3">
                    {picked?.thumb_url && <img src={picked.thumb_url} alt={picked.title ?? ''} className="size-20 rounded-md object-cover" />}
                    <Button type="button" variant="outline" onClick={() => setPicking(true)}>{__('Choose image')}</Button>
                    {picked && <Button type="button" variant="ghost" onClick={() => { setPicked(null); form.setData('image_id', null); }}>{__('Remove')}</Button>}
                </div>
            </Row>
            <Row label={__('Body')} error={form.errors.body}>
                <RichText forms={forms} value={form.data.body} onChange={(body) => form.setData('body', body)} />
            </Row>
            <Toggle label={__('Published')} help={__('Off keeps it a draft.')} checked={form.data.published} onChange={(value) => form.setData('published', value)} />
            {kind === 'page' && <Toggle label={__('Use as the home page')} checked={form.data.is_home} onChange={(value) => form.setData('is_home', value)} />}
            {picking && <MediaPicker onClose={() => setPicking(false)} onPick={(file) => { setPicked(file); form.setData('image_id', file.id); setPicking(false); }} />}
        </form>
    );
}
