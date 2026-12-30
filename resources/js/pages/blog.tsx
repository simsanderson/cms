import { Head, Link, useForm } from '@inertiajs/react';
import { boxed, Row, Toggle } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';
import { LeaveGuard } from '@/components/leave-guard';

type Props = {
    title: string; id: number | null; view: string | null; editor: boolean; picture: string | null; staff: { id: number; name: string }[];
    record: { name: string; slug: string; about: string; user_id: number | string; published: boolean };
};

export default function BlogEditor({ title, id, view, editor, picture, staff, record }: Props) {
    const form = useForm({ ...record, picture: null as File | null, remove_picture: false });
    const errors = form.errors as Record<string, string>;

    const save = (event: React.FormEvent) => {
        event.preventDefault();
        // A file only travels by post, so an update says what it is.
        form.transform((data) => (id ? { ...data, _method: 'put' } : data));
        form.post(id ? `/admin/blogs/${id}` : '/admin/blogs', { preserveScroll: true, forceFormData: true, onSuccess: () => form.setData('picture', null) });
    };

    return (
        <form onSubmit={save} className="grid max-w-3xl gap-4">
            <Head title={title} />
            <LeaveGuard dirty={form.isDirty} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href="/admin/blogs">{__('All blogs')}</Link></Button>
                {view && <Button asChild variant="outline"><a href={view} target="_blank" rel="noreferrer">{__('View')}</a></Button>}
                <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
            </div>
            <Row label={__('Name')} htmlFor="name" error={errors.name}>
                <Input id="name" required value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
            </Row>
            <Row label={__('About this blog')} htmlFor="about" error={errors.about}>
                <textarea id="about" className={boxed} rows={4} maxLength={1000} value={form.data.about} onChange={(e) => form.setData('about', e.target.value)} />
            </Row>
            <Row label={__('Picture')} htmlFor="picture" error={errors.picture}>
                <div className="flex flex-wrap items-center gap-3">
                    {picture && !form.data.remove_picture && <img src={picture} alt="" className="h-16 rounded-md border object-cover" />}
                    <input id="picture" type="file" accept="image/jpeg,image/png,image/gif,image/webp,image/avif" className="text-sm"
                        onChange={(e) => form.setData('picture', e.target.files?.[0] ?? null)} />
                    {picture && <Toggle label={__('Remove')} checked={form.data.remove_picture} onChange={(on) => form.setData('remove_picture', on)} />}
                </div>
            </Row>
            {editor && (
                <>
                    <Row label={__('Writer')} htmlFor="user_id" help={__('They can write on this blog only. Give a new person the Writer role under Users.')} error={errors.user_id}>
                        <select id="user_id" className={boxed} value={form.data.user_id} onChange={(e) => form.setData('user_id', e.target.value)}>
                            <option value="">{__('Editors only')}</option>
                            {staff.map((one) => <option key={one.id} value={one.id}>{one.name}</option>)}
                        </select>
                    </Row>
                    <Row label={__('Web address')} htmlFor="slug" help={__('Small letters, numbers and dashes. Leave it empty to make it from the title.')} error={errors.slug}>
                        <Input id="slug" value={form.data.slug} onChange={(e) => form.setData('slug', e.target.value)} />
                    </Row>
                    <Toggle label={__('Published')} help={__('When off, only editors can see it.')} checked={form.data.published} onChange={(on) => form.setData('published', on)} />
                </>
            )}
        </form>
    );
}
