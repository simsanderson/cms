import { Head, Link, router, useForm } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { boxed, Row } from '@/components/field';
import { Confirm } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

type Pending = { id: string; path: string; contents: string; why: string; before: string | null; site_name?: string; action?: object };
type Conversation = { id: number; circle: number | null; lines: { who: string; text: string }[]; working: boolean; stopped: boolean; changed: number | null; pending: Pending[] };
type Props = {
    ready: boolean; twoStep: boolean; model: string;
    conversations: { id: number; title: string }[];
    conversation: Conversation | null;
    custom: { exists: boolean; off: string | null };
    circles: { id: number; name: string }[];
    on?: string;
    panel?: boolean;
};

export default function Companion({ ready, twoStep, model, conversations, conversation, custom, circles, on, panel }: Props) {
    const [talk, setTalk] = useState(conversation);
    const [words, setWords] = useState('');
    const [circle, setCircle] = useState(String(conversation?.circle ?? ''));
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState('');
    const [asking, setAsking] = useState<Pending | null>(null);
    const [removing, setRemoving] = useState(false);
    const stop = useRef(false);
    const end = useRef<HTMLDivElement>(null);
    const chosen = useForm({ model });

    useEffect(() => { setTalk(conversation); setCircle(String(conversation?.circle ?? '')); setProblem(''); }, [conversation?.id]);
    useEffect(() => { end.current?.scrollIntoView({ block: 'nearest' }); }, [talk?.lines.length, busy]);
    // Leaving the screen stops asking for more.
    useEffect(() => () => { stop.current = true; }, []);

    // One step at a time until the answer is finished.
    const carryOn = async (from: Conversation) => {
        let now = from;
        stop.current = false;
        setBusy(true);
        setProblem('');
        try {
            while (now.working && !stop.current) {
                now = await api<Conversation>(`/admin/companion/${now.id}/step`, { method: 'POST' });
                setTalk(now);
            }
        } catch (error) {
            setProblem((error as Error).message);
        } finally {
            setBusy(false);
        }
    };

    const send = async (event: React.FormEvent) => {
        event.preventDefault();
        if (!words.trim() || busy) return;
        setBusy(true);
        setProblem('');
        try {
            const said = await api<Conversation>('/admin/companion', { method: 'POST', body: JSON.stringify({ message: words, conversation: talk?.id, circle: circle ? Number(circle) : null, on: on || null }) });
            setTalk(said);
            setWords('');
            await carryOn(said);
        } catch (error) {
            setProblem((error as Error).message);
            setBusy(false);
        }
    };

    const decide = async (file: Pending, apply: boolean) => {
        setAsking(null);
        setProblem('');
        try {
            setTalk(await api<Conversation>(`/admin/companion/${talk!.id}/decide`, { method: 'POST', body: JSON.stringify({ file: file.id, apply }) }));
        } catch (error) {
            setProblem((error as Error).message);
        }
    };

    return (
        <div className={'grid max-w-3xl gap-4' + (panel ? ' p-3' : '')}>
            <Head title={__('Companion')} />
            <div className="flex flex-wrap items-center gap-2">
                <h1 className="me-auto text-2xl font-bold">{__('Companion')}</h1>
                {conversations.length > 0 && (
                    <select className={boxed + ' !w-auto max-w-56'} aria-label={__('Earlier conversations')} value={talk?.id ?? ''}
                        onChange={(e) => router.get('/admin/companion', { ...(panel ? { panel: 1, on } : {}), conversation: e.target.value })}>
                        <option value="">{__('New conversation')}</option>
                        {conversations.map((one) => <option key={one.id} value={one.id}>{one.title}</option>)}
                        {talk && !conversations.some((one) => one.id === talk.id) && <option value={talk.id}>{__('This conversation')}</option>}
                    </select>
                )}
                {talk && <Button type="button" variant="ghost" onClick={() => setRemoving(true)}>{__('Delete')}</Button>}
            </div>

            {!ready && <p className="border-input rounded-md border p-3 text-sm"><Link className="underline" href="/admin/settings?tab=languages">{__('Add your OpenRouter key first: Settings, Languages, Translation service.')}</Link></p>}
            {!twoStep && <p className="border-input rounded-md border p-3 text-sm">{__('The companion can change your whole site, so turn on two-step sign-in first.')} <Link className="underline" href="/admin/profile">{__('Sign-in and security')}</Link></p>}
            {custom.off !== null && (
                <div className="border-destructive grid gap-2 rounded-md border p-3 text-sm">
                    <p>{__('The site’s own code is turned off.')} {custom.off}</p>
                    <div><Button type="button" size="sm" variant="outline" onClick={() => router.post('/admin/companion/custom', { on: true })}>{__('Turn it on')}</Button></div>
                </div>
            )}

            {!talk && <p className="text-muted-foreground text-sm">{__('Ask for a change in your own words: write a page, fix a menu, restyle the site, add something it does not do yet. It can change content, design and translations, which can be undone. Anything to do with people, orders, publishing or code waits for your yes. It never sees passwords or keys.')}</p>}

            <div className="grid gap-2" aria-live="polite">
                {talk?.lines.map((line, i) => line.who === 'tool'
                    ? <p key={i} className="text-muted-foreground text-xs">{line.text}</p>
                    : <div key={i} className={'rounded-lg border p-3 text-sm break-words whitespace-pre-wrap ' + (line.who === 'user' ? 'bg-muted ms-8' : 'me-8')}>{line.text}</div>)}
                {busy && <p className="text-muted-foreground text-sm">{__('Working…')}</p>}
                <div ref={end} />
            </div>

            {talk?.pending.map((file) => (
                <div key={file.id} className="border-primary grid gap-2 rounded-lg border p-3">
                    <p className="text-sm font-medium break-all">{file.site_name ? `${file.site_name}: ` : ''}{file.path}</p>
                    <p className="text-sm">{file.why}</p>
                    {!file.action && <pre className="bg-muted max-h-72 overflow-auto rounded-md p-2 text-xs">{file.contents}</pre>}
                    {file.before !== null && (
                        <details className="text-sm"><summary className="cursor-pointer">{__('What is there now')}</summary><pre className="bg-muted mt-2 max-h-72 overflow-auto rounded-md p-2 text-xs">{file.before}</pre></details>
                    )}
                    <div className="flex gap-2">
                        <Button type="button" size="sm" disabled={busy} onClick={() => setAsking(file)}>{__('Apply')}</Button>
                        <Button type="button" size="sm" variant="outline" disabled={busy} onClick={() => decide(file, false)}>{__('Leave it out')}</Button>
                    </div>
                </div>
            ))}

            {problem && <p className="text-destructive text-sm">{problem}</p>}
            {talk?.stopped && <p className="text-sm">{__('It has taken many steps. Say “go on” if you want it to continue.')}</p>}
            {talk?.changed && !busy && <p className="text-sm"><a className="underline" href="/admin/ai-changes" target={panel ? '_parent' : undefined}>{__('See or undo what changed')}</a></p>}
            {panel && talk && !busy && <div><Button type="button" size="sm" variant="outline" onClick={() => window.parent.location.reload()}>{__('Reload this page')}</Button></div>}
            {talk?.circle && !busy && <p className="text-muted-foreground text-sm">{__('What it changed on another site is listed, and undone, under AI changes there.')}</p>}

            <form onSubmit={send} className="grid gap-2">
                {circles.length > 0 && (
                    <Row label={__('Works on')} htmlFor="circle">
                        <select id="circle" className={boxed} value={circle} onChange={(e) => setCircle(e.target.value)}>
                            <option value="">{__('This site only')}</option>
                            {circles.map((one) => <option key={one.id} value={String(one.id)}>{__('This site and the circle :name', { name: one.name })}</option>)}
                        </select>
                    </Row>
                )}
                <textarea className={boxed} rows={3} value={words} onChange={(e) => setWords(e.target.value)} placeholder={__('What would you like done?')} aria-label={__('What would you like done?')} maxLength={20000} />
                <div className="flex gap-2">
                    <Button type="submit" disabled={busy || !ready || !twoStep || !words.trim()}>{__('Send')}</Button>
                    {busy && <Button type="button" variant="outline" onClick={() => { stop.current = true; }}>{__('Stop')}</Button>}
                    {!busy && talk?.working && <Button type="button" variant="outline" onClick={() => carryOn(talk)}>{__('Continue')}</Button>}
                </div>
            </form>

            <details className="text-sm">
                <summary className="cursor-pointer">{__('Options')}</summary>
                <form className="mt-2 grid gap-3" onSubmit={(e) => { e.preventDefault(); chosen.post('/admin/companion/model', { preserveScroll: true }); }}>
                    <Row label={__('AI model')} htmlFor="model" help={__('A model name from OpenRouter.')} error={chosen.errors.model}><Input id="model" value={chosen.data.model} onChange={(e) => chosen.setData('model', e.target.value)} /></Row>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" size="sm" disabled={chosen.processing}>{__('Save')}</Button>
                        {custom.exists && custom.off === null && <Button type="button" size="sm" variant="outline" onClick={() => router.post('/admin/companion/custom', { on: false })}>{__('Turn the site’s own code off')}</Button>}
                    </div>
                </form>
            </details>

            <Confirm open={asking !== null} title={__('Apply')} question={asking?.action ? __('Do this now: :what', { what: asking.path }) : __('Use this file on your site: :path? You can undo it under AI changes.', { path: asking?.path ?? '' })} onClose={() => setAsking(null)} onYes={() => asking && decide(asking, true)} />
            <Confirm open={removing} danger title={__('Delete')} question={__('Delete this conversation? What it changed stays, and stays listed under AI changes.')} onClose={() => setRemoving(false)} onYes={() => { setRemoving(false); router.delete(`/admin/companion/${talk!.id}${panel ? '?panel=1' : ''}`, { onSuccess: () => setTalk(null) }); }} />
        </div>
    );
}
