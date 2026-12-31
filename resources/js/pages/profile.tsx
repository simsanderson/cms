import { Head, router, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { boxed, Row, Toggle } from '@/components/field';
import { Confirm, Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';
import type { Shared } from '@/types';

const Card = ({ title, children }: { title: string; children: React.ReactNode }) => (
    <section className="bg-card grid gap-4 rounded-xl border p-5"><h2 className="font-bold">{title}</h2>{children}</section>
);

type Step = 'password' | 'scan' | 'codes';

/** Two-step sign-in: the password first, then the code to scan, then the backup codes. */
function TwoStep({ enabled }: { enabled: boolean }) {
    const [step, setStep] = useState<Step | null>(null);
    const [goal, setGoal] = useState<'enable' | 'codes' | 'disable'>('enable');
    const [password, setPassword] = useState('');
    const [code, setCode] = useState('');
    const [qr, setQr] = useState('');
    const [codes, setCodes] = useState<string[]>([]);
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    const start = (next: typeof goal) => { setGoal(next); setPassword(''); setCode(''); setError(''); setStep('password'); };
    const close = () => { setStep(null); router.reload(); };

    const attempt = async (work: () => Promise<void>) => {
        setBusy(true);
        setError('');
        try { await work(); } catch (e) { setError((e as Error).message); } finally { setBusy(false); }
    };

    const newCodes = async () => {
        await api('/admin/user/two-factor-recovery-codes', { method: 'POST' });
        setCodes(await api<string[]>('/admin/user/two-factor-recovery-codes'));
        setStep('codes');
    };

    const confirmPassword = (event: React.FormEvent) => {
        event.preventDefault();
        attempt(async () => {
            await api('/admin/user/confirm-password', { method: 'POST', body: JSON.stringify({ password }) });

            if (goal === 'disable') {
                await api('/admin/user/two-factor-authentication', { method: 'DELETE' });
                close();
            } else if (goal === 'codes') {
                await newCodes();
            } else {
                await api('/admin/user/two-factor-authentication', { method: 'POST' });
                setQr((await api<{ svg: string }>('/admin/user/two-factor-qr-code')).svg);
                setStep('scan');
            }
        });
    };

    const confirmCode = (event: React.FormEvent) => {
        event.preventDefault();
        attempt(async () => {
            await api('/admin/user/confirmed-two-factor-authentication', { method: 'POST', body: JSON.stringify({ code }) });
            setCodes(await api<string[]>('/admin/user/two-factor-recovery-codes'));
            setStep('codes');
        });
    };

    return (
        <Card title={__('Two-step sign-in')}>
            <p className="text-sm">{enabled ? __('On. Signing in asks for a code from your authenticator app.') : __('Off. Connected sites need it.')}</p>
            <div className="flex flex-wrap gap-2">
                {enabled ? (
                    <>
                        <Button variant="outline" onClick={() => start('codes')}>{__('Make new backup codes')}</Button>
                        <Button variant="ghost" className="text-destructive" onClick={() => start('disable')}>{__('Turn off')}</Button>
                    </>
                ) : <Button onClick={() => start('enable')}>{__('Turn on')}</Button>}
            </div>
            {step && (
                <Modal open onClose={close} title={__('Two-step sign-in')}>
                    {error && <p className="text-destructive text-sm">{error}</p>}
                    {step === 'password' && (
                        <form className="grid gap-4" onSubmit={confirmPassword}>
                            <Row label={__('Your password')} htmlFor="confirm-password">
                                <Input id="confirm-password" type="password" autoComplete="current-password" autoFocus required value={password} onChange={(e) => setPassword(e.target.value)} />
                            </Row>
                            <Button type="submit" disabled={busy}>{__('Confirm')}</Button>
                        </form>
                    )}
                    {step === 'scan' && (
                        <form className="grid justify-items-center gap-4" onSubmit={confirmCode}>
                            <p className="text-sm">{__('Scan this with your authenticator app, then enter the code it shows.')}</p>
                            <div className="rounded-md bg-white p-3" dangerouslySetInnerHTML={{ __html: qr }} />
                            <Input className="max-w-40 text-center" inputMode="numeric" autoComplete="one-time-code" autoFocus required aria-label={__('Code from your authenticator app')} value={code} onChange={(e) => setCode(e.target.value)} />
                            <Button type="submit" disabled={busy}>{__('Confirm')}</Button>
                        </form>
                    )}
                    {step === 'codes' && (
                        <div className="grid gap-4">
                            <p className="text-sm">{__('Keep these backup codes somewhere safe. Each works once, if you lose your phone. They are shown only now.')}</p>
                            <pre className="bg-muted rounded-md p-3 text-sm">{codes.join('\n')}</pre>
                            <Button onClick={close}>{__('I have saved them')}</Button>
                        </div>
                    )}
                </Modal>
            )}
        </Card>
    );
}

type Choice = { kind: string; label: string; mail: boolean; push: boolean };

/** What this person is told, and in which language. */
function Notices({ languages, language, notices }: { languages: Record<string, string>; language: string; notices: Choice[] }) {
    const form = useForm({ language, notices });
    const set = (kind: string, way: 'mail' | 'push', on: boolean) =>
        form.setData('notices', form.data.notices.map((one) => (one.kind === kind ? { ...one, [way]: on } : one)));

    return (
        <Card title={__('Language and notices')}>
            <form className="grid gap-4" onSubmit={(e) => {
                e.preventDefault();
                // The screens' own wording is read when the page loads, so a new language loads it again.
                form.put('/admin/profile/notices', { preserveScroll: true, onSuccess: () => { if (form.data.language !== language) window.location.reload(); } });
            }}>
                <Row label={__('Your language')} htmlFor="language" help={__('For these screens and for what is sent to you.')} error={form.errors.language}>
                    <select id="language" className={boxed} value={form.data.language} onChange={(e) => form.setData('language', e.target.value)}>
                        <option value="">{__('The site\'s language')}</option>
                        {Object.entries(languages).map(([code, name]) => <option key={code} value={code}>{name}</option>)}
                    </select>
                </Row>
                {form.data.notices.map((one) => (
                    <fieldset key={one.kind} className="grid gap-2">
                        <legend className="mb-2 text-sm font-medium">{one.label}</legend>
                        <Toggle label={__('By email')} checked={one.mail} onChange={(on) => set(one.kind, 'mail', on)} />
                        <Toggle label={__('On your devices')} checked={one.push} onChange={(on) => set(one.kind, 'push', on)} />
                    </fieldset>
                ))}
                <p className="text-muted-foreground text-sm">{__('Messages that protect your account are always sent.')}</p>
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

type Apps = { address: string; keys: { id: number; name: string; used: string | null }[]; fresh: string | null; all: boolean; twoStepWanted: boolean };

/** Keys for outside AI apps, which act as this person. */
function AiApps({ apps }: { apps: Apps }) {
    const form = useForm({ name: '', password: '' });
    const [revoking, setRevoking] = useState<number | null>(null);
    const command = `claude mcp add --transport http my-site ${apps.address} --header "Authorization: Bearer ${apps.fresh}"`;

    return (
        <Card title={__('AI apps')}>
            <p className="text-sm">{__('An AI app such as Claude can work on this site with a key of yours, over MCP. It can do only what you can, and what it changes is listed under AI changes.')}</p>
            {apps.all && <p className="text-muted-foreground text-sm">{__('Your key reaches the whole site, settings and its own code included. Keep it as you would your password.')}</p>}
            {apps.twoStepWanted && <p className="text-muted-foreground text-sm">{__('Turn on two-step sign-in to let your key reach settings and the look as well as content.')}</p>}
            <p className="text-sm">{__('Address')}: <code className="break-all">{apps.address}</code></p>
            {apps.fresh && (
                <div className="border-primary grid gap-2 rounded-md border p-3 text-sm" role="status">
                    <p className="font-medium">{__('Copy this key now. It is not shown again.')}</p>
                    <code className="break-all select-all">{apps.fresh}</code>
                    <p>{__('In Claude Code, this command adds the site:')}</p>
                    <code className="break-all select-all">{command}</code>
                </div>
            )}
            {apps.keys.map((key) => (
                <div key={key.id} className="flex items-center justify-between gap-2 text-sm">
                    <span><span className="font-medium">{key.name}</span> <span className="text-muted-foreground">{key.used ? __('last used :when', { when: key.used }) : __('never used')}</span></span>
                    <Button type="button" variant="ghost" size="sm" className="text-destructive" onClick={() => setRevoking(key.id)}>{__('Delete')}</Button>
                </div>
            ))}
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/profile/ai-keys', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                <Row label={__('Name for the new key')} htmlFor="key-name" help={__('Such as the app or computer that will use it.')} error={form.errors.name}>
                    <Input id="key-name" required maxLength={80} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                </Row>
                <Row label={__('Your password')} htmlFor="key-password" error={form.errors.password}>
                    <Input id="key-password" type="password" autoComplete="current-password" required value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                </Row>
                <div><Button type="submit" disabled={form.processing}>{__('Make a key')}</Button></div>
            </form>
            <Confirm open={revoking !== null} danger title={__('Delete')} question={__('Delete this key? Whatever uses it stops working at once.')}
                onClose={() => setRevoking(null)} onYes={() => router.delete('/admin/profile/ai-keys/' + revoking, { preserveScroll: true })} />
        </Card>
    );
}

export default function Profile(props: { languages: Record<string, string>; language: string; notices: Choice[]; apps: Apps | null }) {
    const { user } = usePage<Shared>().props;
    const details = useForm({ name: user!.name, email: user!.email, current_password: '' });
    const password = useForm({ current_password: '', password: '', password_confirmation: '' });

    return (
        <div className="grid max-w-xl gap-4">
            <Head title={__('Sign-in and security')} />
            <h1 className="text-2xl font-bold">{__('Sign-in and security')}</h1>
            <Card title={__('Your details')}>
                <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); details.put('/admin/user/profile-information', { preserveScroll: true, errorBag: 'updateProfileInformation' }); }}>
                    <Row label={__('Name')} htmlFor="name" error={details.errors.name}><Input id="name" required value={details.data.name} onChange={(e) => details.setData('name', e.target.value)} /></Row>
                    <Row label={__('Email')} htmlFor="email" error={details.errors.email}><Input id="email" type="email" required value={details.data.email} onChange={(e) => details.setData('email', e.target.value)} /></Row>
                    {details.data.email !== user!.email && (
                        <Row label={__('Your password')} htmlFor="email-password" error={details.errors.current_password}><Input id="email-password" type="password" autoComplete="current-password" required value={details.data.current_password} onChange={(e) => details.setData('current_password', e.target.value)} /></Row>
                    )}
                    <div><Button type="submit" disabled={details.processing}>{__('Save')}</Button></div>
                </form>
            </Card>
            <Card title={__('Password')}>
                <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); password.put('/admin/user/password', { preserveScroll: true, errorBag: 'updatePassword', onSuccess: () => password.reset() }); }}>
                    <Row label={__('Current password')} htmlFor="current" error={password.errors.current_password}><Input id="current" type="password" autoComplete="current-password" required value={password.data.current_password} onChange={(e) => password.setData('current_password', e.target.value)} /></Row>
                    <Row label={__('New password')} htmlFor="new" help={__('12 characters or more.')} error={password.errors.password}><Input id="new" type="password" autoComplete="new-password" required value={password.data.password} onChange={(e) => password.setData('password', e.target.value)} /></Row>
                    <Row label={__('The same password again')} htmlFor="again"><Input id="again" type="password" autoComplete="new-password" required value={password.data.password_confirmation} onChange={(e) => password.setData('password_confirmation', e.target.value)} /></Row>
                    <div><Button type="submit" disabled={password.processing}>{__('Save')}</Button></div>
                </form>
            </Card>
            <Notices {...props} />
            <TwoStep enabled={user!.twoStep} />
            {props.apps && <AiApps apps={props.apps} />}
        </div>
    );
}
