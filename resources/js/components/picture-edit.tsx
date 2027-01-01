import { useEffect, useRef, useState } from 'react';
import { Modal } from '@/components/modal';
import type { Media } from '@/components/media-picker';
import { Button } from '@/components/ui/button';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

const clamp = (n: number) => Math.max(0, Math.min(1, n));

/** Where in a box someone pressed, as fractions across and down. */
const at = (event: React.PointerEvent | React.MouseEvent, box: Element) => {
    const rect = box.getBoundingClientRect();

    return [clamp((event.clientX - rect.left) / rect.width), clamp((event.clientY - rect.top) / rect.height)] as const;
};

/** The picture, on which the part that matters is marked: it stays in view where the picture is cut to fit. */
export function FocalPoint({ file, x, y, onChange }: { file: Media; x: number | null; y: number | null; onChange: (x: number | null, y: number | null) => void }) {
    return (
        <div className="grid justify-items-center gap-1">
            <button type="button" className="relative cursor-crosshair" aria-label={__('Choose the part that stays in view')}
                onClick={(event) => {
                    // From the keyboard there is no place to read, so it is the middle.
                    const [across, down] = event.detail === 0 ? [0.5, 0.5] : at(event, event.currentTarget);
                    onChange(Math.round(across * 100), Math.round(down * 100));
                }}>
                <img src={file.url} alt={file.alt ?? ''} className="max-h-48 max-w-full rounded-md" />
                {x !== null && y !== null && <span aria-hidden className="pointer-events-none absolute size-5 -translate-1/2 rounded-full border-2 border-white bg-black/30 shadow-[0_0_0_2px_black]" style={{ left: `${x}%`, top: `${y}%` }} />}
            </button>
            <p className="text-muted-foreground text-center text-xs">{__('Press the part that matters most. It stays in view where the picture is cut to fit.')}</p>
            {x !== null && <Button type="button" variant="ghost" size="sm" onClick={() => onChange(null, null)}>{__('Use the middle')}</Button>}
        </div>
    );
}

type Part = { x: number; y: number; w: number; h: number };
const whole: Part = { x: 0, y: 0, w: 1, h: 1 };

export function CropModal({ file, onClose, onDone }: { file: Media; onClose: () => void; onDone: (file: Media) => void }) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const start = useRef<readonly [number, number] | null>(null);
    const [image, setImage] = useState<HTMLImageElement | null>(null);
    const [turn, setTurn] = useState(0);
    const [part, setPart] = useState<Part>(whole);
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState('');

    useEffect(() => {
        const loading = new Image();
        loading.onload = () => setImage(loading);
        loading.onerror = () => setProblem(__('The picture could not be opened.'));
        loading.src = file.url;
    }, [file.url]);

    // The picture as turned, drawn small enough to work with.
    useEffect(() => {
        const on = canvas.current;
        if (!on || !image) return;

        const scale = Math.min(1, 1000 / Math.max(image.naturalWidth, image.naturalHeight));
        const [w, h] = [image.naturalWidth * scale, image.naturalHeight * scale];
        [on.width, on.height] = turn % 2 ? [h, w] : [w, h];
        const draw = on.getContext('2d')!;
        draw.translate(on.width / 2, on.height / 2);
        draw.rotate((turn * Math.PI) / 2);
        draw.drawImage(image, -w / 2, -h / 2, w, h);
    }, [image, turn]);

    const turnBy = (by: number) => { setTurn((turn + by + 4) % 4); setPart(whole); };

    // The largest part of this shape, from the middle.
    const shape = (ratio: number) => {
        const on = canvas.current!;
        const w = Math.min(1, (on.height * ratio) / on.width);
        const h = Math.min(1, on.width / ratio / on.height);
        setPart({ x: (1 - w) / 2, y: (1 - h) / 2, w, h });
    };

    const save = async () => {
        setBusy(true);
        setProblem('');

        try {
            const data = await api<{ file: Media }>(`/admin/media/${file.id}/adjust`, { method: 'POST', body: JSON.stringify({ turn, ...part }) });
            onDone(data.file);
        } catch (error) {
            setProblem((error as Error).message);
            setBusy(false);
        }
    };

    const same = turn === 0 && part.w === 1 && part.h === 1;

    return (
        <Modal open wide onClose={onClose} title={__('Crop or turn')} description={__('Drag across the picture to choose what to keep. Every page that shows it gets the new one.')}>
            <div className="flex flex-wrap gap-2">
                <Button type="button" variant="outline" size="sm" onClick={() => turnBy(-1)}>{__('Turn left')}</Button>
                <Button type="button" variant="outline" size="sm" onClick={() => turnBy(1)}>{__('Turn right')}</Button>
                <Button type="button" variant="outline" size="sm" disabled={!image} onClick={() => shape(1)}>{__('Square')}</Button>
                <Button type="button" variant="outline" size="sm" disabled={!image} onClick={() => shape(4 / 3)}>4:3</Button>
                <Button type="button" variant="outline" size="sm" disabled={!image} onClick={() => shape(16 / 9)}>16:9</Button>
                <Button type="button" variant="ghost" size="sm" onClick={() => setPart(whole)}>{__('Whole picture')}</Button>
            </div>
            <div className="flex justify-center">
                <div className="relative cursor-crosshair touch-none overflow-hidden select-none"
                    onPointerDown={(event) => { event.currentTarget.setPointerCapture(event.pointerId); start.current = at(event, event.currentTarget); }}
                    onPointerMove={(event) => {
                        if (!start.current) return;
                        const [x, y] = at(event, event.currentTarget);
                        const [fromX, fromY] = start.current;
                        // A press that has barely moved is not yet a choice.
                        if (Math.abs(x - fromX) < 0.02 || Math.abs(y - fromY) < 0.02) return;
                        setPart({ x: Math.min(x, fromX), y: Math.min(y, fromY), w: Math.abs(x - fromX), h: Math.abs(y - fromY) });
                    }}
                    onPointerUp={() => { start.current = null; }}>
                    <canvas ref={canvas} className="block max-h-[50vh] max-w-full" />
                    <div aria-hidden className="pointer-events-none absolute border-2 border-white shadow-[0_0_0_9999px_rgb(0_0_0/0.55)]"
                        style={{ left: `${part.x * 100}%`, top: `${part.y * 100}%`, width: `${part.w * 100}%`, height: `${part.h * 100}%` }} />
                </div>
            </div>
            {problem && <p role="alert" className="text-destructive text-sm">{problem}</p>}
            <div className="flex justify-end gap-2">
                <Button type="button" variant="outline" onClick={onClose}>{__('Cancel')}</Button>
                <Button type="button" disabled={busy || same || !image} onClick={save}>{__('Save')}</Button>
            </div>
        </Modal>
    );
}
