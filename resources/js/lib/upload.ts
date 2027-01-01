import { api } from '@/lib/api';
import type { Media } from '@/components/media-picker';

/** Small enough for a host that takes no more than 2 MB at once. */
const PIECE = 1.5 * 1024 * 1024;

/** Sends files to the media library a piece at a time, so large ones get through any host. */
export async function upload(files: File[], progress: (percent: number) => void, replace?: number): Promise<Media[]> {
    const all = files.reduce((sum, file) => sum + file.size, 0) || 1;
    const added: Media[] = [];
    let sent = 0;

    for (const file of files) {
        const id = crypto.randomUUID();

        for (let offset = 0; offset < file.size || offset === 0; offset += PIECE) {
            const piece = file.slice(offset, offset + PIECE);
            const body = new FormData();
            body.append('id', id);
            body.append('name', file.name);
            body.append('offset', String(offset));
            body.append('total', String(file.size));
            body.append('piece', piece, 'piece');
            if (replace) body.append('replace', String(replace));

            const done = await api<{ added?: Media }>('/admin/media/piece', { method: 'POST', body });

            if (done.added) added.push(done.added);
            sent += piece.size;
            progress(Math.round((sent / all) * 100));
        }
    }

    return added;
}
