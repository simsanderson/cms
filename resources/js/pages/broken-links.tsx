import { Head, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

type Found = { address: string; why?: string; places: { name: string; edit: string }[] };

function List({ title, rows }: { title: string; rows: Found[] }) {
    if (rows.length === 0) return null;

    return (
        <section className="grid gap-2">
            <h2 className="text-lg font-semibold">{title}</h2>
            <ul className="grid gap-2">
                {rows.map((one) => (
                    <li key={one.address} className="bg-card grid gap-1 rounded-lg border p-3 text-sm">
                        <a href={one.address} target="_blank" rel="noopener noreferrer" className="text-primary font-medium break-all">{one.address}</a>
                        <p className="text-muted-foreground">{one.why}</p>
                        <p className="flex flex-wrap gap-x-3">
                            {one.places.map((place, at) => <Link key={at} href={place.edit} className="underline">{place.name}</Link>)}
                        </p>
                    </li>
                ))}
            </ul>
        </section>
    );
}

export default function BrokenLinks() {
    const [progress, setProgress] = useState<string | null>(null);
    const [done, setDone] = useState<number | null>(null);
    const [broken, setBroken] = useState<Found[]>([]);
    const [unsure, setUnsure] = useState<Found[]>([]);
    const [problem, setProblem] = useState('');

    const check = async () => {
        setProblem('');
        setDone(null);
        setBroken([]);
        setUnsure([]);
        setProgress(__('Looking…'));

        try {
            const found = await api<{ count: number; broken: Found[]; others: Found[] }>('/admin/broken-links/find', { method: 'POST' });
            setBroken(found.broken);

            for (let at = 0; at < found.others.length; at += 4) {
                setProgress(__('Checking :done of :all links to other sites…', { done: at, all: found.others.length }));
                const some = found.others.slice(at, at + 4);
                const { answers } = await api<{ answers: Record<string, { state: string; why: string }> }>('/admin/broken-links/ask', { method: 'POST', body: JSON.stringify({ addresses: some.map((one) => one.address) }) });
                const with_ = (state: string) => some.filter((one) => answers[one.address]?.state === state).map((one) => ({ ...one, why: answers[one.address].why }));
                setBroken((now) => [...now, ...with_('broken')]);
                setUnsure((now) => [...now, ...with_('unsure')]);
            }

            setDone(found.count);
        } catch (error) {
            setProblem((error as Error).message);
        } finally {
            setProgress(null);
        }
    };

    return (
        <div className="grid max-w-3xl gap-4">
            <Head title={__('Broken links')} />
            <h1 className="text-2xl font-bold">{__('Broken links')}</h1>
            <p className="text-muted-foreground">{__('Looks through everything published for links that lead nowhere. Links to other sites are asked one after another, so keep this screen open.')}</p>
            <div><Button onClick={check} disabled={progress !== null}>{__('Check the links')}</Button></div>
            {progress && <p role="status">{progress}</p>}
            {problem && <p role="alert" className="text-destructive">{problem}</p>}
            {done !== null && <p role="status" className="font-medium">{broken.length ? __('Links checked: :count. Broken: :broken.', { count: done, broken: broken.length }) : __('Links checked: :count. None is broken.', { count: done })}</p>}
            <List title={__('Broken')} rows={broken} />
            <List title={__('Worth a look yourself')} rows={unsure} />
        </div>
    );
}
