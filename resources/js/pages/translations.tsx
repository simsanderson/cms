import { Head, router, useForm } from '@inertiajs/react';
import { Sparkles } from 'lucide-react';
import { useEffect, useState } from 'react';
import { boxed, Row } from '@/components/field';
import { Modal } from '@/components/modal';
import { Pager } from '@/components/pager';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

type Line = { id: string; english: string; value: string | null; status: 'done' | 'missing' | 'outdated'; wording: Record<string, string> };
type Filters = { language: string; status: string; source: string; search: string };

/** English and every language side by side, with a button to fill the others from the English. */
function Edit({ line, others, onClose }: { line: Line; others: Record<string, string>; onClose: () => void }) {
    const form = useForm({ en: line.english, wording: { ...line.wording } as Record<string, string> });
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');

    const translate = async () => {
        setBusy(true);
        setError('');

        try {
            const { wording } = await api<{ wording: Record<string, string> }>('/admin/translations/preview', { method: 'POST', body: JSON.stringify({ english: form.data.en }) });
            form.setData('wording', { ...form.data.wording, ...wording });
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <Modal open onClose={onClose} title={__('Edit')}>
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.put('/admin/translations/' + line.id, { preserveScroll: true, onSuccess: onClose }); }}>
                <Row label={__('English')} htmlFor="en" error={form.errors.en}>
                    <textarea id="en" className={boxed} rows={2} required value={form.data.en} onChange={(e) => form.setData('en', e.target.value)} />
                </Row>
                {Object.keys(others).length > 0 && (
                    <Button type="button" variant="outline" disabled={busy} onClick={translate}><Sparkles /> {__('Translate from English')}</Button>
                )}
                {error && <p className="text-destructive text-sm">{error}</p>}
                {Object.entries(others).map(([code, name]) => (
                    <Row key={code} label={name} htmlFor={code}>
                        <textarea id={code} className={boxed} rows={2} value={form.data.wording[code] ?? ''}
                            onChange={(e) => form.setData('wording', { ...form.data.wording, [code]: e.target.value })} />
                    </Row>
                ))}
                <div className="flex justify-end"><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Modal>
    );
}

type Fix = { key: string; english: string; shipped: string | null; yours: string };

/** Wording corrected here, offered back to the project. Nothing goes until Send is pressed. */
function SendFixes({ onClose }: { onClose: () => void }) {
    const [data, setData] = useState<{ fixes: Fix[] } | null>(null);
    const [chosen, setChosen] = useState<string[]>([]);
    const [busy, setBusy] = useState(false);
    const [sent, setSent] = useState('');
    const [error, setError] = useState('');

    useEffect(() => {
        api<{ fixes: Fix[] }>('/admin/translations/fixes')
            .then((found) => { setData(found); setChosen(found.fixes.map((fix) => fix.key)); })
            .catch((e) => setError((e as Error).message));
    }, []);

    const send = async () => {
        setBusy(true);
        setError('');

        try {
            setSent((await api<{ url: string }>('/admin/translations/fixes', { method: 'POST', body: JSON.stringify({ keys: chosen }) })).url);
        } catch (e) {
            setError((e as Error).message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <Modal open onClose={onClose} title={__('Send fixes to GitHub')}>
            {error && <p className="text-destructive text-sm">{error}</p>}
            {sent ? (
                <p className="text-sm">{__('Sent. It waits there for you to accept it:')} <a className="underline" href={sent} target="_blank" rel="noreferrer">{sent}</a></p>
            ) : data && data.fixes.length === 0 ? (
                <p className="text-sm">{__('Your Spanish matches what shipped, so there is nothing to send.')}</p>
            ) : data ? (
                <div className="grid gap-3">
                    <p className="text-sm">{__('These go to the public repository for every site. Untick any meant only for this one.')}</p>
                    <ul className="grid max-h-64 gap-2 overflow-y-auto">
                        {data.fixes.map((fix) => (
                            <li key={fix.key}>
                                <label className="flex gap-2 text-sm">
                                    <input type="checkbox" checked={chosen.includes(fix.key)} onChange={(e) => setChosen(e.target.checked ? [...chosen, fix.key] : chosen.filter((key) => key !== fix.key))} />
                                    <span><span className="block">{fix.english}</span><span className="text-muted-foreground block">{fix.yours}</span></span>
                                </label>
                            </li>
                        ))}
                    </ul>
                    <div className="flex justify-end"><Button disabled={busy || chosen.length === 0} onClick={send}>{__('Send')}</Button></div>
                </div>
            ) : null}
        </Modal>
    );
}

export default function Translations({ rows, filters, others, contribute, page, lastPage }: { rows: Line[]; filters: Filters; others: Record<string, string>; contribute: boolean; page: number; lastPage: number }) {
    const [sending, setSending] = useState(false);
    const [term, setTerm] = useState(filters.search);
    const [editing, setEditing] = useState<Line | null>(null);
    const [adding, setAdding] = useState(false);
    const [busy, setBusy] = useState(false);
    const added = useForm({ english: '' });
    const statuses = { done: __('Done'), missing: __('Missing'), outdated: __('English changed') };

    const show = (change: Partial<Filters>) => router.get('/admin/translations',
        Object.fromEntries(Object.entries({ ...filters, ...change }).filter(([, value]) => value !== '')), { preserveState: true });

    return (
        <>
            <Head title={__('Translations')} />
            <div className="flex flex-wrap items-center gap-2">
                <h1 className="me-auto text-2xl font-bold">{__('Translations')}</h1>
                {contribute && <Button variant="outline" onClick={() => setSending(true)}>{__('Send fixes to GitHub')}</Button>}
                <Button variant="outline" onClick={() => setAdding(true)}>{__('Add string')}</Button>
                {Object.keys(others).length > 0 && (
                    <Button disabled={busy} onClick={() => router.post('/admin/translations/missing', {}, { preserveScroll: true, onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>
                        <Sparkles /> {__('Translate what is missing')}
                    </Button>
                )}
            </div>
            <div className="mt-4 flex flex-wrap gap-2">
                <form onSubmit={(e) => { e.preventDefault(); show({ search: term }); }}>
                    <Input type="search" value={term} onChange={(e) => setTerm(e.target.value)} placeholder={__('Search')} aria-label={__('Search')} />
                </form>
                <select className={boxed + ' !w-auto'} aria-label={__('Language')} value={filters.language} onChange={(e) => show({ language: e.target.value })}>
                    <option value="en">{__('English')}</option>
                    {Object.entries(others).map(([code, name]) => <option key={code} value={code}>{name}</option>)}
                </select>
                <select className={boxed + ' !w-auto'} aria-label={__('Status')} value={filters.status} onChange={(e) => show({ status: e.target.value })}>
                    <option value="">{__('Any status')}</option>
                    {Object.entries(statuses).map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                </select>
                <select className={boxed + ' !w-auto'} aria-label={__('From')} value={filters.source} onChange={(e) => show({ source: e.target.value })}>
                    <option value="">{__('From anywhere')}</option>
                    <option value="site">{__('This site')}</option>
                    <option value="content">{__('Your own wording')}</option>
                    <option value="software">{__('Built-in messages')}</option>
                    <option value="added">{__('Added by hand')}</option>
                </select>
            </div>
            <ul className="bg-card mt-4 divide-y rounded-xl border">
                {rows.map((line) => (
                    <li key={line.id} className="flex flex-wrap items-start gap-2 p-3 text-sm sm:flex-nowrap">
                        <span className="min-w-0 flex-1">
                            <span className="block break-words">{line.english}</span>
                            <span className="text-muted-foreground block break-words">{line.value || __('Not translated')}</span>
                        </span>
                        <Badge variant={line.status === 'done' ? 'secondary' : line.status === 'missing' ? 'destructive' : 'outline'}>{statuses[line.status]}</Badge>
                        <Button variant="ghost" size="sm" onClick={() => setEditing(line)}>{__('Edit')}</Button>
                    </li>
                ))}
                {rows.length === 0 && <li className="text-muted-foreground p-6 text-center text-sm">{__('Nothing here yet.')}</li>}
            </ul>
            <Pager page={page} lastPage={lastPage} />
            {sending && <SendFixes onClose={() => setSending(false)} />}
            {editing && <Edit key={editing.id} line={editing} others={others} onClose={() => setEditing(null)} />}
            <Modal open={adding} onClose={() => setAdding(false)} title={__('Add string')}>
                <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); added.post('/admin/translations', { onSuccess: () => { setAdding(false); added.reset(); } }); }}>
                    <Row label={__('English')} htmlFor="english" error={added.errors.english}>
                        <textarea id="english" className={boxed} rows={2} required value={added.data.english} onChange={(e) => added.setData('english', e.target.value)} />
                    </Row>
                    <div className="flex justify-end"><Button type="submit" disabled={added.processing}>{__('Save')}</Button></div>
                </form>
            </Modal>
        </>
    );
}
