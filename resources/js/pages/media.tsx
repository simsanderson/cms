import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { Row } from '@/components/field';
import { Thumb, type Media } from '@/components/media-picker';
import { Confirm, Modal } from '@/components/modal';
import { Pager } from '@/components/pager';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

function Details({ file, onClose }: { file: Media; onClose: () => void }) {
    const form = useForm({ title: file.title ?? '', alt: file.alt ?? '' });
    const [asking, setAsking] = useState(false);

    return (
        <Modal open onClose={onClose} title={__('File')}>
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.put('/admin/media/' + file.id, { preserveScroll: true, onSuccess: onClose }); }}>
                <div className="mx-auto w-40"><Thumb file={file} /></div>
                <a href={file.url} target="_blank" rel="noopener" className="text-primary text-sm break-all">{file.url}</a>
                <p className="text-muted-foreground text-xs">{file.type} · {__(':size KB', { size: Math.ceil(file.size / 1024) })}{file.width ? ` · ${file.width}×${file.height}` : ''}</p>
                <Row label={__('Title')} htmlFor="title" error={form.errors.title}><Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Row>
                <Row label={__('Description for screen readers')} htmlFor="alt" error={form.errors.alt}><Input id="alt" value={form.data.alt} onChange={(e) => form.setData('alt', e.target.value)} /></Row>
                <div className="flex justify-between gap-2">
                    <Button type="button" variant="ghost" className="text-destructive" onClick={() => setAsking(true)}>{__('Delete')}</Button>
                    <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
                </div>
            </form>
            <Confirm open={asking} danger title={__('Delete')} question={__('Delete this file? Pages that show it will lose it.')}
                onClose={() => setAsking(false)} onYes={() => router.delete('/admin/media/' + file.id, { preserveScroll: true, onSuccess: onClose })} />
        </Modal>
    );
}

export default function MediaLibrary({ files, page, lastPage, search }: { files: Media[]; page: number; lastPage: number; search: string }) {
    const [term, setTerm] = useState(search);
    const [open, setOpen] = useState<Media | null>(null);
    const upload = useForm<{ files: File[] }>({ files: [] });

    return (
        <>
            <Head title={__('Media')} />
            <div className="flex flex-wrap items-center gap-2">
                <h1 className="me-auto text-2xl font-bold">{__('Media')}</h1>
                <Button asChild>
                    <label>
                        {upload.processing ? __('Uploading') : __('Upload')}
                        <input type="file" multiple className="sr-only" disabled={upload.processing}
                            accept="image/jpeg,image/png,image/gif,image/webp,image/avif,application/pdf,audio/mpeg,video/mp4,video/webm"
                            onChange={(e) => {
                                const chosen = Array.from(e.target.files ?? []);
                                e.target.value = '';
                                if (!chosen.length) return;
                                upload.transform(() => ({ files: chosen }));
                                upload.post('/admin/media', { forceFormData: true, preserveScroll: true });
                            }} />
                    </label>
                </Button>
            </div>
            {Object.values(upload.errors).map((error) => <p key={String(error)} className="text-destructive mt-2 text-sm">{String(error)}</p>)}
            <form className="mt-4 max-w-xs" onSubmit={(e) => { e.preventDefault(); router.get('/admin/media', term ? { search: term } : {}, { preserveState: true }); }}>
                <Input type="search" value={term} onChange={(e) => setTerm(e.target.value)} placeholder={__('Search')} aria-label={__('Search')} />
            </form>
            {files.length === 0 && <p className="text-muted-foreground mt-6">{__('Nothing here yet.')}</p>}
            <div className="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                {files.map((file) => (
                    <button key={file.id} type="button" onClick={() => setOpen(file)} className="focus-visible:ring-ring rounded-md text-start outline-none focus-visible:ring-2">
                        <Thumb file={file} />
                        <span className="mt-1 block truncate text-xs">{file.title}</span>
                    </button>
                ))}
            </div>
            <Pager page={page} lastPage={lastPage} />
            {open && <Details key={open.id} file={open} onClose={() => setOpen(null)} />}
        </>
    );
}
