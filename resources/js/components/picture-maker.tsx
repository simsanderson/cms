import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { boxed, Row } from '@/components/field';
import type { Media } from '@/components/media-picker';
import { Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

type Options = { ready: boolean; model: string; models: { id: string; name: string }[] };
type Made = { id: string; url: string; cost: number | null; words: string };

/** Describe a picture, see some choices, keep one in Media. With `icon`, it is drawn as an app icon. */
export function PictureMaker({ onClose, onKept, icon = false }: { onClose: () => void; onKept: (file: Media) => void; icon?: boolean }) {
    const [options, setOptions] = useState<Options | null>(null);
    const [words, setWords] = useState('');
    const [model, setModel] = useState('');
    const [shape, setShape] = useState('square');
    const [count, setCount] = useState(icon ? 3 : 1);
    const [made, setMade] = useState<Made[]>([]);
    const [left, setLeft] = useState(0);
    const [keeping, setKeeping] = useState('');
    const [error, setError] = useState('');
    const stopped = useRef(false);

    useEffect(() => {
        stopped.current = false;
        api<Options>('/admin/pictures/options').then((data) => { setOptions(data); setModel(data.model); }).catch((e) => setError(e.message));

        // Closing the box asks for no more.
        return () => { stopped.current = true; };
    }, []);

    // One at a time: not every model draws several at once, and each shows as soon as it is ready.
    const make = async () => {
        stopped.current = false;
        setError('');

        for (let n = count; n > 0 && !stopped.current; n--) {
            setLeft(n);

            try {
                const one = await api<Omit<Made, 'words'>>('/admin/pictures', { method: 'POST', body: JSON.stringify({ words, shape, icon, model }) });
                setMade((all) => [{ ...one, words }, ...all]);
            } catch (e) {
                setError((e as Error).message);
                break;
            }
        }

        setLeft(0);
    };

    const keep = async (one: Made) => {
        setKeeping(one.id);
        setError('');

        try {
            const { media } = await api<{ media: Media }>(`/admin/pictures/${one.id}/keep`, { method: 'POST', body: JSON.stringify({ words: one.words }) });
            stopped.current = true;
            onKept(media);
        } catch (e) {
            setError((e as Error).message);
            setKeeping('');
        }
    };

    const total = made.reduce((sum, one) => sum + (one.cost ?? 0), 0);

    return (
        <Modal open wide onClose={onClose} title={icon ? __('Make an app icon') : __('Make a picture')}>
            {options && !options.ready && <p className="text-sm"><Link className="underline" href="/admin/settings?tab=languages">{__('Add your OpenRouter key first: Settings, Languages, Translation service.')}</Link></p>}
            {options?.ready && (
                <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); make(); }}>
                    <Row label={__('Describe it')} htmlFor="picture-words">
                        <textarea id="picture-words" className={boxed} rows={3} maxLength={2000} required value={words} onChange={(e) => setWords(e.target.value)} />
                    </Row>
                    <div className="grid gap-4 sm:grid-cols-3">
                        <label className="grid gap-1 text-sm">{__('Model')}
                            <select className={boxed} value={model} onChange={(e) => setModel(e.target.value)}>
                                {options.models.map((one) => <option key={one.id} value={one.id}>{one.name}</option>)}
                                {!options.models.some((one) => one.id === model) && <option value={model}>{model}</option>}
                            </select>
                        </label>
                        {!icon && (
                            <label className="grid gap-1 text-sm">{__('Shape')}
                                <select className={boxed} value={shape} onChange={(e) => setShape(e.target.value)}>
                                    <option value="square">{__('Square')}</option>
                                    <option value="wide">{__('Wide')}</option>
                                    <option value="tall">{__('Tall')}</option>
                                </select>
                            </label>
                        )}
                        <label className="grid gap-1 text-sm">{__('How many choices')}
                            <select className={boxed} value={count} onChange={(e) => setCount(Number(e.target.value))}>
                                {[1, 2, 3, 4].map((n) => <option key={n} value={n}>{n}</option>)}
                            </select>
                        </label>
                    </div>
                    <p className="text-muted-foreground text-sm">{__('Each picture is charged to your OpenRouter account.')}</p>
                    <div className="flex flex-wrap items-center gap-2">
                        <Button type="submit" disabled={left > 0 || !words.trim()}>{made.length ? __('Make more') : __('Make')}</Button>
                        {left > 0 && <span className="text-muted-foreground text-sm" role="status">{__('Drawing… :count to go', { count: left })}</span>}
                        {left > 1 && <Button type="button" variant="ghost" onClick={() => { stopped.current = true; }}>{__('Stop after this one')}</Button>}
                    </div>
                </form>
            )}
            {error && <p className="text-destructive text-sm">{error}</p>}
            {made.length > 0 && (
                <>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                        {made.map((one) => (
                            <figure key={one.id} className="grid content-start gap-2">
                                <img src={one.url} alt={one.words} className="bg-muted w-full rounded-md border" />
                                <Button type="button" variant="outline" size="sm" disabled={keeping !== ''} onClick={() => keep(one)}>
                                    {keeping === one.id ? __('Keeping') : __('Keep this one')}
                                </Button>
                            </figure>
                        ))}
                    </div>
                    {total > 0 && <p className="text-muted-foreground text-sm">{__('These cost about :amount US dollars.', { amount: total.toFixed(2) })}</p>}
                </>
            )}
        </Modal>
    );
}
