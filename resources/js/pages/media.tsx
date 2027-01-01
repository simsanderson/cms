import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { api } from '@/lib/api';
import { boxed, Row } from '@/components/field';
import { DropZone } from '@/components/drop-zone';
import { CropModal, FocalPoint } from '@/components/picture-edit';
import { Thumb, type Media } from '@/components/media-picker';
import { Confirm, Modal } from '@/components/modal';
import { Pager } from '@/components/pager';
import { PictureMaker } from '@/components/picture-maker';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { upload } from '@/lib/upload';
import { __ } from '@/lib/words';

type Choice = { value: string; label: string };

function Details({ file, audiences, onClose, onChanged }: { file: Media; audiences: Choice[]; onClose: () => void; onChanged: (file: Media) => void }) {
    const form = useForm({ title: file.title ?? '', alt: file.alt ?? '', audience: file.audience ?? 'all', focal_x: file.focal_x ?? null, focal_y: file.focal_y ?? null });
    const [cropping, setCropping] = useState(false);
    // The address stays the same, so the browser is made to fetch it afresh.
    const fetchAgain = () => Promise.all([file.url, file.thumb_url].map((url) => url && fetch(url, { cache: 'reload' })));
    const changed = async (next: Media) => {
        await fetchAgain();
        form.setData((data) => ({ ...data, focal_x: null, focal_y: null }));
        onChanged(next);
        router.reload();
    };
    const [asking, setAsking] = useState(false);
    const [sending, setSending] = useState<number | null>(null);
    const [problem, setProblem] = useState('');
    const replace = async (chosen: File) => {
        setProblem('');
        setSending(0);

        try {
            await upload([chosen], setSending, file.id);
            await fetchAgain();
            router.reload({ onSuccess: onClose });
        } catch (e) {
            setProblem((e as Error).message);
        } finally {
            setSending(null);
        }
    };
    const [used, setUsed] = useState<{ kind: string; name: string; url: string | null }[] | null>(null);

    useEffect(() => {
        // Only editors are told; for others the list stays away.
        api<{ used: { kind: string; name: string; url: string | null }[] }>(`/admin/media/${file.id}/used`).then((data) => setUsed(data.used)).catch(() => {});
    }, [file.id]);

    return (
        <Modal open onClose={onClose} title={__('File')}>
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.put('/admin/media/' + file.id, { preserveScroll: true, onSuccess: onClose }); }}>
                {file.type.startsWith('image/')
                    ? <FocalPoint key={`${file.size}-${file.width}`} file={file} x={form.data.focal_x} y={form.data.focal_y} onChange={(x, y) => form.setData((data) => ({ ...data, focal_x: x, focal_y: y }))} />
                    : <div className="mx-auto w-40"><Thumb file={file} /></div>}
                {file.adjustable && (
                    <div className="flex flex-wrap gap-2">
                        <Button type="button" variant="outline" size="sm" onClick={() => setCropping(true)}>{__('Crop or turn')}</Button>
                        {file.changed && <Button type="button" variant="ghost" size="sm" onClick={() => api<{ file: Media }>(`/admin/media/${file.id}/original`, { method: 'POST' }).then((data) => changed(data.file)).catch((e) => setProblem(e.message))}>{__('Undo cropping and turning')}</Button>}
                    </div>
                )}
                {cropping && <CropModal file={file} onClose={() => setCropping(false)} onDone={(next) => { setCropping(false); changed(next); }} />}
                <a href={file.url} target="_blank" rel="noopener" className="text-primary text-sm break-all">{file.url}</a>
                <p className="text-muted-foreground text-xs">{file.type} · {__(':size KB', { size: Math.ceil(file.size / 1024) })}{file.width ? ` · ${file.width}×${file.height}` : ''}</p>
                <Row label={__('Title')} htmlFor="title" error={form.errors.title}><Input id="title" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} /></Row>
                <Row label={__('Description for screen readers')} htmlFor="alt" error={form.errors.alt}><Input id="alt" value={form.data.alt} onChange={(e) => form.setData('alt', e.target.value)} /></Row>
                <Row label={__('Who can open it')} htmlFor="audience" error={form.errors.audience}
                    help={__('Keeping it to members changes its address. Links to it in pages, posts, menus and announcements are changed with it.')}>
                    <select id="audience" className={boxed} value={form.data.audience} onChange={(e) => form.setData('audience', e.target.value)}>
                        {audiences.map((choice) => <option key={choice.value} value={choice.value}>{choice.label}</option>)}
                        {!audiences.some((choice) => choice.value === form.data.audience) && <option value={form.data.audience}>{__('a level that was removed')}</option>}
                    </select>
                </Row>
                {used && (
                    <div className="text-sm">
                        <p className="font-medium">{used.length ? __('Used in') : __('Not used anywhere yet.')}</p>
                        <ul className="max-h-32 overflow-y-auto">
                            {used.map((one, at) => <li key={at}>{one.kind}: {one.url ? <Link className="text-primary underline" href={one.url}>{one.name}</Link> : one.name}</li>)}
                        </ul>
                    </div>
                )}
                <div>
                    <Button asChild variant="outline" size="sm">
                        <label>
                            {sending === null ? __('Replace this file') : `${__('Uploading')} ${sending}%`}
                            <input type="file" className="sr-only" disabled={sending !== null} onChange={(e) => { const chosen = e.target.files?.[0]; e.target.value = ''; if (chosen) replace(chosen); }} />
                        </label>
                    </Button>
                    <p className="text-muted-foreground mt-1 text-xs">{__('The address stays the same, so every page that shows it gets the new one.')}</p>
                    {problem && <p className="text-destructive text-sm">{problem}</p>}
                </div>
                <div className="flex justify-between gap-2">
                    <Button type="button" variant="ghost" className="text-destructive" onClick={() => setAsking(true)}>{__('Delete')}</Button>
                    <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
                </div>
            </form>
            <Confirm open={asking} danger title={__('Delete')} question={used?.length ? __('This file is still in use. Move it to the trash all the same? It can be brought back from there.') : __('Move this file to the trash? It can be brought back from there.')}
                onClose={() => setAsking(false)} onYes={() => router.delete('/admin/media/' + file.id, { preserveScroll: true, onSuccess: onClose })} />
        </Modal>
    );
}

export default function MediaLibrary({ files, audiences, page, lastPage, search, canMake }: { files: Media[]; audiences: Choice[]; page: number; lastPage: number; search: string; canMake: boolean }) {
    const [making, setMaking] = useState(false);
    const [term, setTerm] = useState(search);
    const [open, setOpen] = useState<Media | null>(null);
    const [percent, setPercent] = useState<number | null>(null);
    const [error, setError] = useState('');
    const take = async (chosen: File[]) => {
        setError('');
        setPercent(0);

        try {
            await upload(chosen, setPercent);
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setPercent(null);
            router.reload();
        }
    };

    return (
        <>
            <Head title={__('Media')} />
            <DropZone take={(chosen) => { if (percent === null) take(chosen); }}>
            <div className="flex flex-wrap items-center gap-2">
                <h1 className="me-auto text-2xl font-bold">{__('Media')}</h1>
                {canMake && <Button variant="outline" onClick={() => setMaking(true)}>{__('Make a picture')}</Button>}
                <Button asChild>
                    <label>
                        {percent === null ? __('Upload') : `${__('Uploading')} ${percent}%`}
                        <input type="file" multiple className="sr-only" disabled={percent !== null}
                            accept="image/jpeg,image/png,image/gif,image/webp,image/avif,application/pdf,audio/mpeg,video/mp4,video/webm,.docx,.xlsx,.pptx,.odt,.doc,.zip"
                            onChange={(e) => {
                                const chosen = Array.from(e.target.files ?? []);
                                e.target.value = '';
                                if (chosen.length) take(chosen);
                            }} />
                    </label>
                </Button>
            </div>
            {error && <p className="text-destructive mt-2 text-sm">{error}</p>}
            <form className="mt-4 max-w-xs" onSubmit={(e) => { e.preventDefault(); router.get('/admin/media', term ? { search: term } : {}, { preserveState: true }); }}>
                <Input type="search" value={term} onChange={(e) => setTerm(e.target.value)} placeholder={__('Search')} aria-label={__('Search')} />
            </form>
            {files.length === 0 && <p className="text-muted-foreground mt-6">{search ? __('Nothing matches. Change the search.') : __('Nothing here yet. Add pictures and files with the Upload button at the top.')}</p>}
            <div className="mt-4 grid grid-cols-3 gap-3 sm:grid-cols-4 lg:grid-cols-6">
                {files.map((file) => (
                    <button key={file.id} type="button" onClick={() => setOpen(file)} className="focus-visible:ring-ring rounded-md text-start outline-none focus-visible:ring-2">
                        <Thumb file={file} />
                        <span className="mt-1 block truncate text-xs">{file.title}</span>
                    </button>
                ))}
            </div>
            <p className="text-muted-foreground mt-4 text-sm">{__('You can also drag files from your computer onto this screen.')}</p>
            <Pager page={page} lastPage={lastPage} />
            </DropZone>
            {making && <PictureMaker onClose={() => setMaking(false)} onKept={() => { setMaking(false); router.reload(); }} />}
            {open && <Details key={open.id} file={open} audiences={audiences} onClose={() => setOpen(null)} onChanged={setOpen} />}
        </>
    );
}
