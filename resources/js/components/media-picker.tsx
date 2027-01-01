import { useEffect, useState } from 'react';
import { DropZone } from '@/components/drop-zone';
import { Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { upload as send } from '@/lib/upload';
import { __ } from '@/lib/words';

export type Media = {
    id: number; title: string | null; alt: string | null; type: string; ext: string;
    url: string; thumb_url: string | null; audience?: string; width: number | null; height: number | null; size: number;
    focal_x?: number | null; focal_y?: number | null; adjustable?: boolean; changed?: boolean;
};

export function Thumb({ file }: { file: Pick<Media, 'thumb_url' | 'title'> & { ext?: string } }) {
    return file.thumb_url
        ? <img src={file.thumb_url} alt={file.title ?? ''} loading="lazy" className="aspect-square w-full rounded-md object-cover" />
        : <span className="bg-muted flex aspect-square w-full items-center justify-center rounded-md text-sm font-medium uppercase">{file.ext}</span>;
}

/** Choose a picture from the library, or upload one there and then. With `any`, any kind of file. */
export function MediaPicker({ onClose, onPick, any = false }: { onClose: () => void; onPick: (file: Media) => void; any?: boolean }) {
    const [files, setFiles] = useState<Media[]>([]);
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const [lastPage, setLastPage] = useState(1);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);
    const [percent, setPercent] = useState(0);

    useEffect(() => {
        const timer = setTimeout(() => {
            api<{ files: Media[]; lastPage: number }>('/admin/media/browse?' + new URLSearchParams({ images: any ? '0' : '1', search, page: String(page) }))
                .then((data) => { setFiles(data.files); setLastPage(data.lastPage); })
                .catch((e) => setError(e.message));
        }, 250);

        return () => clearTimeout(timer);
    }, [search, page]);

    const upload = async (chosen: FileList | File[] | null) => {
        if (!chosen?.length || busy) return;
        setBusy(true);
        setPercent(0);
        setError('');

        try {
            const added = await send(Array.from(chosen), setPercent);
            onPick(added[0]);
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <Modal open wide onClose={onClose} title={any ? __('Choose a file') : __('Choose image')}>
            <DropZone take={upload}>
            <div className="grid gap-4">
            <div className="flex flex-wrap gap-2">
                <Input type="search" className="max-w-xs" placeholder={__('Search')} aria-label={__('Search')} value={search}
                    onChange={(e) => { setSearch(e.target.value); setPage(1); }} />
                <Button asChild variant="outline">
                    <label>
                        {busy ? `${__('Uploading')} ${percent}%` : __('Upload')}
                        <input type="file" accept={any ? undefined : 'image/jpeg,image/png,image/gif,image/webp,image/avif'} className="sr-only" disabled={busy} onChange={(e) => upload(e.target.files)} />
                    </label>
                </Button>
            </div>
            {error && <p className="text-destructive text-sm">{error}</p>}
            <div className="grid grid-cols-3 gap-2 sm:grid-cols-5">
                {files.map((file) => (
                    <button key={file.id} type="button" onClick={() => onPick(file)} className="focus-visible:ring-ring rounded-md outline-none focus-visible:ring-2" title={file.title ?? ''}>
                        <Thumb file={file} />
                    </button>
                ))}
            </div>
            {files.length === 0 && <p className="text-muted-foreground text-sm">{any ? __('No files yet.') : __('No images yet.')}</p>}
            {lastPage > 1 && (
                <div className="flex justify-end gap-2">
                    <Button variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>{__('Previous')}</Button>
                    <Button variant="outline" size="sm" disabled={page >= lastPage} onClick={() => setPage(page + 1)}>{__('Next')}</Button>
                </div>
            )}
            </div>
            </DropZone>
        </Modal>
    );
}
