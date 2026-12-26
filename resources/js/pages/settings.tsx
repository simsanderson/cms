import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import { DeviceNotifications } from '@/components/device-notifications';
import { boxed, Row, Toggle } from '@/components/field';
import { Confirm } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

type Mail = Record<'host' | 'port' | 'username' | 'password' | 'from_address' | 'from_name', string | number>;
type Props = {
    tab: string;
    devices: number;
    mail: Mail | null;
    languageChoices: { added: Record<string, string>; available: Record<string, string> } | null;
    translator: { model: string } | null;
    accounts: { registration: string; notify: number[]; emails: string; people: { id: number; name: string }[] } | null;
    paypal: { client_id: string; mode: string; saved: boolean } | null;
    updates: { installed: string; latest: string | null; available: boolean; problem: string | null } | null;
};

const Card = ({ children }: { children: React.ReactNode }) => <div className="bg-card grid gap-4 rounded-xl border p-5">{children}</div>;

function MailTab({ mail }: { mail: Mail }) {
    const form = useForm({ ...mail });
    const fields: [keyof Mail, string, string, string?][] = [
        ['host', __('SMTP server'), 'text'],
        ['port', __('Port'), 'number'],
        ['username', __('User name'), 'text'],
        ['password', __('Password'), 'password', __('Leave empty to keep the saved password.')],
        ['from_address', __('Send from (email)'), 'email'],
        ['from_name', __('Send from (name)'), 'text'],
    ];

    return (
        <Card>
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/mail', { preserveScroll: true }); }}>
                {fields.map(([name, label, type, help]) => (
                    <Row key={name} label={label} htmlFor={name} help={help} error={form.errors[name]}>
                        <Input id={name} type={type} autoComplete="off" value={form.data[name] ?? ''} onChange={(e) => form.setData(name, e.target.value)} />
                    </Row>
                ))}
                <div className="flex flex-wrap gap-2">
                    <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
                    <Button type="button" variant="outline" disabled={form.processing} onClick={() => form.post('/admin/settings/mail/test', { preserveScroll: true })}>{__('Send a test email to me')}</Button>
                </div>
            </form>
        </Card>
    );
}

function AccountsTab({ accounts }: { accounts: NonNullable<Props['accounts']> }) {
    const form = useForm({ registration: accounts.registration, notify: accounts.notify, emails: accounts.emails });
    const errors = form.errors as Record<string, string>;

    return (
        <Card>
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/accounts', { preserveScroll: true }); }}>
                <Row label={__('Who can make an account')} htmlFor="registration" error={form.errors.registration}>
                    <select id="registration" className={boxed} value={form.data.registration} onChange={(e) => form.setData('registration', e.target.value)}>
                        <option value="closed">{__('Only people you add under Users')}</option>
                        <option value="open">{__('Anyone, once they confirm their email')}</option>
                        <option value="approval">{__('Anyone can ask, and you approve each one')}</option>
                    </select>
                </Row>
                <p className="text-muted-foreground text-sm">{__('Sign-up needs email to be set up. New accounts are members: they see member links, not this admin.')}</p>
                {form.data.registration === 'approval' && (
                    <>
                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm font-medium">{__('Tell these people when someone is waiting')}</legend>
                            {accounts.people.map((person) => (
                                <Toggle key={person.id} label={person.name} checked={form.data.notify.includes(person.id)}
                                    onChange={(on) => form.setData('notify', on ? [...form.data.notify, person.id] : form.data.notify.filter((other) => other !== person.id))} />
                            ))}
                        </fieldset>
                        <Row label={__('Also email these addresses')} htmlFor="emails" help={__('One on each line. With nobody chosen, owners and admins are told.')} error={errors.emails}>
                            <textarea id="emails" className={boxed} rows={2} maxLength={2000} value={form.data.emails} onChange={(e) => form.setData('emails', e.target.value)} />
                        </Row>
                    </>
                )}
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

function PaymentsTab({ paypal }: { paypal: NonNullable<Props['paypal']> }) {
    const form = useForm({ client_id: paypal.client_id, secret: '', mode: paypal.mode });

    return (
        <Card>
            <p className="text-sm">{__('Payments go to your PayPal account. Make an app at developer.paypal.com and copy its two keys here.')}</p>
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/paypal', { preserveScroll: true, onSuccess: () => form.setData('secret', '') }); }}>
                <Row label={__('Kind')} htmlFor="mode" help={__('Test keys take no real money.')} error={form.errors.mode}>
                    <select id="mode" className={boxed} value={form.data.mode} onChange={(e) => form.setData('mode', e.target.value)}>
                        <option value="sandbox">{__('Test')}</option>
                        <option value="live">{__('Live')}</option>
                    </select>
                </Row>
                <Row label={__('Client ID')} htmlFor="client_id" error={form.errors.client_id}>
                    <Input id="client_id" required autoComplete="off" value={form.data.client_id} onChange={(e) => form.setData('client_id', e.target.value)} />
                </Row>
                <Row label={__('Secret')} htmlFor="secret" help={paypal.saved ? __('Leave empty to keep the saved key.') : undefined} error={form.errors.secret}>
                    <Input id="secret" type="password" autoComplete="off" required={!paypal.saved} value={form.data.secret} onChange={(e) => form.setData('secret', e.target.value)} />
                </Row>
                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
                    {paypal.saved && <Button type="button" variant="outline" onClick={() => router.post('/admin/settings/paypal/check', {}, { preserveScroll: true })}>{__('Check the keys')}</Button>}
                </div>
            </form>
        </Card>
    );
}

function LanguagesTab({ choices, translator }: { choices: NonNullable<Props['languageChoices']>; translator: Props['translator'] }) {
    const [code, setCode] = useState('');
    const [removing, setRemoving] = useState<string | null>(null);
    const service = useForm({ key: '', model: translator?.model ?? '' });

    return (
        <>
            <Card>
                <p className="text-sm">{__('The wording itself is edited under Translations.')}</p>
                <ul className="divide-y text-sm">
                    <li className="py-2">English</li>
                    {Object.entries(choices.added).map(([added, name]) => (
                        <li key={added} className="flex items-center justify-between py-1">
                            {name} <Button variant="ghost" size="sm" onClick={() => setRemoving(added)}>{__('Remove')}</Button>
                        </li>
                    ))}
                </ul>
                <div className="flex gap-2">
                    <select className={boxed} aria-label={__('Language')} value={code} onChange={(e) => setCode(e.target.value)}>
                        <option value="">{__('Choose a language')}</option>
                        {Object.entries(choices.available).map(([value, name]) => <option key={value} value={value}>{name}</option>)}
                    </select>
                    <Button disabled={!code} onClick={() => router.post('/admin/settings/languages', { code }, { preserveScroll: true, onSuccess: () => setCode('') })}>{__('Add language')}</Button>
                </div>
                <Confirm open={removing !== null} title={__('Remove language')} question={__('Its translations are kept, and come back if you add it again.')}
                    onClose={() => setRemoving(null)} onYes={() => router.delete('/admin/settings/languages/' + removing, { preserveScroll: true })} />
            </Card>
            {translator && (
                <Card>
                    <h2 className="font-bold">{__('Translation service')}</h2>
                    <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); service.post('/admin/settings/translator', { preserveScroll: true, onSuccess: () => service.setData('key', '') }); }}>
                        <Row label={__('OpenRouter key')} htmlFor="key" help={__('Leave empty to keep the saved key.')} error={service.errors.key}>
                            <Input id="key" type="password" autoComplete="off" value={service.data.key} onChange={(e) => service.setData('key', e.target.value)} />
                        </Row>
                        <Row label={__('Model')} htmlFor="model" error={service.errors.model}>
                            <Input id="model" required value={service.data.model} onChange={(e) => service.setData('model', e.target.value)} />
                        </Row>
                        <div><Button type="submit" disabled={service.processing}>{__('Save')}</Button></div>
                    </form>
                </Card>
            )}
        </>
    );
}

function UpdatesTab({ updates }: { updates: NonNullable<Props['updates']> }) {
    const [asking, setAsking] = useState(false);
    const [busy, setBusy] = useState(false);

    return (
        <Card>
            <p>{__('Installed:')} {updates.installed || __('unknown (not installed from a download)')}</p>
            <p>{updates.problem ?? __('Latest:') + ' ' + updates.latest}</p>
            {updates.latest && <p className="font-bold">{updates.available ? __('An update is available.') : __('This site is up to date.')}</p>}
            <div className="flex gap-2">
                <Button variant="outline" onClick={() => router.post('/admin/settings/updates/check', {}, { preserveScroll: true })}>{__('Check again')}</Button>
                {updates.available && (
                    <Button disabled={busy} onClick={() => setAsking(true)}>{__('Update now')}</Button>
                )}
            </div>
            <Confirm open={asking} title={__('Update now')}
                question={__('This replaces the program files. Your settings, database and uploads are kept. A MySQL database is not backed up here, so back it up in your host panel first.')}
                onClose={() => setAsking(false)}
                onYes={() => router.post('/admin/settings/updates/install', {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })} />
        </Card>
    );
}

export default function Settings({ tab, devices, mail, languageChoices, translator, paypal, accounts, updates }: Props) {
    const tabs = [
        ['notifications', __('Notifications'), true],
        ['mail', __('Mail'), mail !== null],
        ['accounts', __('Accounts'), accounts !== null],
        ['payments', __('Payments'), paypal !== null],
        ['languages', __('Languages'), languageChoices !== null],
        ['updates', __('Updates'), updates !== null],
    ] as const;
    const shown = tabs.filter(([, , allowed]) => allowed);
    const current = shown.some(([key]) => key === tab) ? tab : 'notifications';

    return (
        <div className="grid max-w-2xl gap-4">
            <Head title={__('Settings')} />
            <h1 className="text-2xl font-bold">{__('Settings')}</h1>
            <nav className="flex gap-1 overflow-x-auto border-b">
                {shown.map(([key, label]) => (
                    <Link key={key} href={'/admin/settings?tab=' + key} preserveScroll aria-current={current === key ? 'page' : undefined}
                        className={'-mb-px border-b-2 px-3 py-2 text-sm whitespace-nowrap ' + (current === key ? 'border-primary text-primary font-medium' : 'border-transparent')}>
                        {label}
                    </Link>
                ))}
            </nav>
            {current === 'notifications' && (
                <Card>
                    <DeviceNotifications />
                    <p className="text-sm">{__('Devices receiving your notifications: :count', { count: devices })}</p>
                    <p className="text-muted-foreground text-sm">{__('On an iPhone or iPad, install the app first; notifications work from the installed app.')}</p>
                    <div><Button variant="outline" onClick={() => router.post('/admin/settings/test-notification', {}, { preserveScroll: true })}>{__('Send me a test')}</Button></div>
                </Card>
            )}
            {current === 'mail' && mail && <MailTab mail={mail} />}
            {current === 'accounts' && accounts && <AccountsTab accounts={accounts} />}
            {current === 'payments' && paypal && <PaymentsTab paypal={paypal} />}
            {current === 'languages' && languageChoices && <LanguagesTab choices={languageChoices} translator={translator} />}
            {current === 'updates' && updates && <UpdatesTab updates={updates} />}
        </div>
    );
}
