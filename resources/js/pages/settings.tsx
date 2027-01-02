import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState, useEffect } from 'react';
import { type Design, type DesignField, DesignFields } from '@/components/design-fields';
import { DesignHistory, type Version } from '@/components/design-history';
import { DesignPreview, layer } from '@/components/design-preview';
import { DeviceNotifications } from '@/components/device-notifications';
import { boxed, Row, Toggle } from '@/components/field';
import { QuestionList, type FieldRow } from '@/components/questions';
import { MediaPicker, type Media } from '@/components/media-picker';
import { PictureMaker } from '@/components/picture-maker';
import { Confirm } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { arrayMove } from '@dnd-kit/sortable';
import { Sortable } from '@/components/sortable';
import { LeaveGuard } from '@/components/leave-guard';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

type Mail = Record<'host' | 'port' | 'username' | 'password' | 'from_address' | 'from_name', string | number>;
type Picture = { id: number; thumb_url: string | null } | null;

type CertificateWords = {
    organization: string; heading: string; statement: string; signer: string; signer_title: string; logo: Picture; signature: Picture;
    defaults: { organization: string; heading: string; statement: string };
};

type Props = {
    copy: boolean;
    certificate: CertificateWords | null;
    library: LibraryValues | null;
    sermons: SermonValues | null; community: Community | null;
    tab: string;
    academy: AcademyValues | null;
    templates: { key: string; label: string; changed: boolean; drafted: boolean; history: Version[]; at: string | null }[] | null;
    stickyHeader: boolean;
    statistics: { number: string; cookies: { on: boolean; text: string; link: string } } | null;
    backup: boolean;
    store: {
        currency: string; currencies: string[]; priced: boolean; people: { id: number; name: string }[]; notify: number[]; emails: string;
        shipping: { name: string; price: string; extra: string; free_over: string; countries: string; only: string }[];
        tax_rates: string; tax_name: string; tax_shipping: boolean;
        reminders: { cart: boolean; low_stock: number } | null;
        usps: { origin: string; services: string[]; abroad: string[]; length: number | string; width: number | string; height: number | string; packing: number | string };
        services: Record<string, string>; abroad: Record<string, string>; taxFiles: { state: string; fetched: string; areas: number }[]; taxStates: string[]; keys: { client_id: string; saved: boolean } | null;
        pirate: { url: string; made: { key: string; secret: string } | null; keys: { id: number; name: string; used: string | null }[]; calls: { at: string; method: string; path: string; status: number }[] } | null;
    } | null;
    icon: Icon | null;
    appearance: Appearance | null; ads: Ads | null; newsletter: NewsletterSetup | null;
    exposed: boolean;
    devices: number;
    mail: Mail | null;
    languageChoices: { added: Record<string, string>; site: string; available: Record<string, string> } | null;
    github: { saved: boolean; repository: string } | null;
    translator: { model: string } | null;
    migration: { address: string; user: string; lines: string[]; left: string[]; running: boolean; testSite: boolean; limit: number } | null;
    redirects: { list: string } | null;
    told: { people: { id: number; name: string }[]; kinds: Record<string, { notify: number[]; emails: string }> } | null;
    accounts: { registration: string; notify: number[]; emails: string; copies: string; people: { id: number; name: string }[]; questions: FieldRow[]; numbers: Numbers; messages: Record<string, string>; defaults: Record<string, string>; duplicates: { compare: string[]; ignore: string } } | null;
    paypal: { client_id: string; mode: string; saved: boolean } | null;
    updates: { installed: string; latest: string | null; available: boolean; problem: string | null } | null;
};

const Card = ({ children }: { children: React.ReactNode }) => <div className="bg-card grid gap-4 rounded-xl border p-5">{children}</div>;

/** For a copy being moved or tried out, so that real people are left alone. */
function CopyCard({ on }: { on: boolean }) {
    const [asking, setAsking] = useState(false);
    const set = (next: boolean) => router.post('/admin/settings/copy', { on: next }, { preserveScroll: true });

    return (
        <Card>
            <h2 className="font-bold">{__('Test site')}</h2>
            <p className="text-sm">{__('For a site being moved here or tried out before it opens. Search engines are told to leave it alone, and email and notifications reach staff accounts only. Members hear nothing, password links included.')}</p>
            <Toggle label={__('This is a test site')} checked={on} onChange={(next) => (next ? set(true) : setAsking(true))} />
            <Confirm open={asking} title={__('Open the site')} question={__('From now on this site emails its members and search engines may list it. Open it?')}
                onClose={() => setAsking(false)} onYes={() => set(false)} />
        </Card>
    );
}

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
            <LeaveGuard dirty={form.isDirty} />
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

type NewsletterSetup = { name: string; key: string; saved: boolean; connected: boolean; returnTo: string; list: string; from: string; fromName: string; lists: { id: string; name: string }[]; senders: string[]; problem: string | null };
type Ads = { head: string; codes: Record<string, string>; spots: { key: string; name: string }[] };
type Appearance = { style: string; design: Design; drafted: boolean; history: Version[]; fields: DesignField[]; theme: string; fresh: boolean; waiting: number; sites: { id: number; name: string }[]; circles: { id: number; name: string }[]; starters: { key: string; name: string; description: string }[]; themes: { key: string; name: string; description: string; styles: { key: string; name: string; tokens: Design }[] }[] };

function ToldTab({ told }: { told: NonNullable<Props['told']> }) {
    const form = useForm({ kinds: told.kinds });
    const errors = form.errors as Record<string, string>;
    const names: Record<string, string> = { applications: __('Someone applies to a course or program'), questions: __('A question is asked about a course'), marking: __('Work is handed in to grade, where the course names no one'), payments: __('A payment is missed, or a subscription starts') };
    const set = (kind: string, change: Partial<(typeof told.kinds)[string]>) => form.setData('kinds', { ...form.data.kinds, [kind]: { ...form.data.kinds[kind], ...change } });

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-6" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/told', { preserveScroll: true }); }}>
                <p className="text-muted-foreground text-sm">{__('Where you choose nobody and give no address, everyone whose job covers it is told. Forms, sign-ups, events and orders each have their own list.')}</p>
                {Object.entries(form.data.kinds).map(([kind, one]) => (
                    <fieldset key={kind} className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">{names[kind]}</legend>
                        {told.people.map((person) => (
                            <Toggle key={person.id} label={person.name} checked={one.notify.includes(person.id)}
                                onChange={(on) => set(kind, { notify: on ? [...one.notify, person.id] : one.notify.filter((other) => other !== person.id) })} />
                        ))}
                        <Row label={__('Other email addresses, one on each line')} htmlFor={`told-${kind}`} error={errors[`kinds.${kind}.emails`]}>
                            <textarea id={`told-${kind}`} className={boxed} rows={2} value={one.emails} onChange={(e) => set(kind, { emails: e.target.value })} />
                        </Row>
                    </fieldset>
                ))}
                <div><Button disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

function RedirectsTab({ redirects }: { redirects: NonNullable<Props['redirects']> }) {
    const form = useForm({ list: redirects.list });

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/redirects', { preserveScroll: true }); }}>
                <p className="text-muted-foreground text-sm">{__('Links and search results still point at the addresses of the site this one replaced. Addresses of pages, posts, products, events and uploaded files are matched by their names without help. Add the rest here.')}</p>
                <Row label={__('One on each line: the old address, a space, the new one')} htmlFor="redirects" help={__('For example: /about-us/our-team /team')} error={form.errors.list}>
                    <textarea id="redirects" className={boxed} rows={10} value={form.data.list} onChange={(e) => form.setData('list', e.target.value)} />
                </Row>
                <p className="text-sm"><a className="underline" href="/sitemap.xml" target="_blank" rel="noreferrer">{__('The list of pages given to search engines')}</a></p>
                <div><Button disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

function ImportFiles({ migration }: { migration: NonNullable<Props['migration']> }) {
    const form = useForm<{ kind: string; file: File | null; plan: File | null; timezone: string; password: string }>({ kind: 'courses', file: null, plan: null, timezone: Intl.DateTimeFormat().resolvedOptions().timeZone, password: '' });
    const errors = form.errors as Record<string, string>;
    const kinds: [string, string, string][] = [
        ['courses', __('Courses and students (Tutor LMS)'), __('The zip made by Tutor LMS, and the plan file that names the site, programs, levels and accounts.')],
        ['history', __('Past form entries and lesson notes'), __('A zip holding plan.json and the exports it names.')],
        ['payments', __('Payments (Paid Memberships Pro)'), __('The orders file exported there.')],
        ['final', __('The last copy before switching'), __('A zip holding final.json and the exports it names.')],
    ];
    const kind = kinds.find(([key]) => key === form.data.kind) ?? kinds[0];

    return (
        <Card>
            <form key={form.data.kind} className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/migration/upload', { preserveScroll: true, onSuccess: () => form.setData('password', '') }); }}>
                <h3 className="font-semibold">{__('From export files')}</h3>
                {!migration.testSite && <p className="border-destructive text-destructive rounded-md border p-3 text-sm"><Link className="underline" href="/admin/settings?tab=testsite">{__('Turn on "This is a test site" first (Settings, Test site).')}</Link></p>}
                <Row label={__('What the files hold')} htmlFor="import-kind" help={kind[2]}>
                    <select id="import-kind" className={boxed} value={form.data.kind} onChange={(e) => form.setData((data) => ({ ...data, kind: e.target.value, file: null, plan: null }))}>
                        {kinds.map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                    </select>
                </Row>
                <Row label={__('Export file')} htmlFor="import-file" help={__('Up to :size MB, the most this host takes.', { size: migration.limit })} error={errors.file}>
                    <input id="import-file" type="file" required accept={form.data.kind === 'payments' ? '.csv' : '.zip'} onChange={(e) => form.setData('file', e.target.files?.[0] ?? null)} />
                </Row>
                {form.data.kind === 'courses' && <Row label={__('Plan file')} htmlFor="import-plan" error={errors.plan}><input id="import-plan" type="file" required accept=".json" onChange={(e) => form.setData('plan', e.target.files?.[0] ?? null)} /></Row>}
                {form.data.kind === 'payments' && <Row label={__('Time zone of the old site')} htmlFor="import-zone" error={errors.timezone}><Input id="import-zone" value={form.data.timezone} onChange={(e) => form.setData('timezone', e.target.value.trim())} /></Row>}
                {form.data.kind === 'final' && <Row label={__('Application password on the old site')} htmlFor="import-password" help={__('Made under that user’s profile there. It is used now and not kept.')} error={errors.password}><Input id="import-password" type="password" required value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} autoComplete="new-password" /></Row>}
                <p className="text-muted-foreground text-sm">{__('The files are removed from this site as soon as the import ends.')}</p>
                <div><Button disabled={form.processing || migration.running || !migration.testSite}>{__('Bring it over')}</Button></div>
            </form>
        </Card>
    );
}

function MigrationTab({ migration }: { migration: NonNullable<Props['migration']> }) {
    const form = useForm({ address: migration.address, user: migration.user, password: '', parts: ['media', 'pages', 'menus', 'posts'] as string[], numberField: '' });
    const errors = form.errors as Record<string, string>;
    const parts: [string, string][] = [['media', __('Files')], ['pages', __('Pages')], ['menus', __('Menus')], ['posts', __('Posts')], ['products', __('Products')], ['orders', __('Past orders')], ['events', __('Events')], ['members', __('Members')], ['questions', __('Questions and answers')]];

    useEffect(() => {
        if (!migration.running) return;
        const timer = setInterval(() => router.reload({ only: ['migration'] }), 5000);

        return () => clearInterval(timer);
    }, [migration.running]);

    return (
        <>
            <Card>
                <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/migration', { preserveScroll: true, onSuccess: () => form.setData('password', '') }); }}>
                    <p className="text-muted-foreground text-sm">{__('Brings the parts you choose from a WordPress site. It only reads there. Run again, it adds what is new and leaves what is already here.')}</p>
                    <Row label={__('Address of the old site')} htmlFor="old-address" error={errors.address}><Input id="old-address" type="url" required placeholder="https://" value={form.data.address} onChange={(e) => form.setData('address', e.target.value.trim())} /></Row>
                    <Row label={__('A user there who is an administrator')} htmlFor="old-user" help={__('Needed for members, orders, menus and pages kept for members.')} error={errors.user}><Input id="old-user" value={form.data.user} onChange={(e) => form.setData('user', e.target.value)} autoComplete="off" /></Row>
                    <Row label={__('Application password on the old site')} htmlFor="old-password" help={__('Made under that user’s profile there. It is used now and not kept.')} error={errors.password}><Input id="old-password" type="password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} autoComplete="new-password" /></Row>
                    <fieldset className="grid gap-2">
                        <legend className="mb-1 text-sm font-medium">{__('What to bring')}</legend>
                        {parts.map(([key, label]) => <Toggle key={key} label={label} checked={form.data.parts.includes(key)} onChange={(on) => form.setData('parts', on ? [...form.data.parts, key] : form.data.parts.filter((other) => other !== key))} />)}
                        {errors.parts && <p role="alert" className="text-destructive text-sm">{errors.parts}</p>}
                    </fieldset>
                    {form.data.parts.includes('members') && <Row label={__('Account field there that holds each member number')} htmlFor="old-number" help={__('Leave empty if members have no numbers.')} error={errors.numberField}><Input id="old-number" value={form.data.numberField} onChange={(e) => form.setData('numberField', e.target.value.trim())} /></Row>}
                    <div><Button disabled={form.processing || migration.running}>{__('Bring it over')}</Button></div>
                </form>
            </Card>
            <ImportFiles migration={migration} />
            {(migration.running || migration.lines.length > 0) && (
                <Card>
                    <div aria-live="polite" className="grid gap-1 text-sm">
                        {migration.lines.map((line, i) => <p key={i}>{line}</p>)}
                        {migration.running && <p className="text-muted-foreground">{__('Still working. You may leave this screen and come back.')}</p>}
                    </div>
                    {migration.left.length > 0 && <details className="text-sm"><summary>{__('Not brought')}</summary>{migration.left.map((one) => <p key={one} className="break-all">{one}</p>)}</details>}
                </Card>
            )}
        </>
    );
}

function RemindersCard({ reminders }: { reminders: { cart: boolean; low_stock: number } }) {
    const form = useForm(reminders);

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/reminders', { preserveScroll: true }); }}>
                <Toggle label={__('Remind people of what they left in the cart')} help={__('One message, a day later, to people who were signed in. They can turn it off under their notices.')} checked={form.data.cart} onChange={(on) => form.setData('cart', on)} />
                <Row label={__('Warn staff when stock drops to')} htmlFor="low_stock" help={__('0 for no warning.')} error={form.errors.low_stock}>
                    <Input id="low_stock" type="number" min={0} max={10000} value={form.data.low_stock} onChange={(e) => form.setData('low_stock', Number(e.target.value))} />
                </Row>
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

function StoreTab({ store }: { store: NonNullable<Props['store']> }) {
    const form = useForm({ currency: store.currency, notify: store.notify, emails: store.emails, shipping: store.shipping, tax_rates: store.tax_rates, tax_name: store.tax_name, tax_shipping: store.tax_shipping, usps: store.usps });
    const usps = form.data.usps;
    const setUsps = (change: Partial<typeof usps>) => form.setData('usps', { ...usps, ...change });
    const errors = form.errors as Record<string, string>;
    const ways = form.data.shipping;
    const setWay = (at: number, change: Partial<(typeof ways)[number]>) => form.setData('shipping', ways.map((one, i) => (i === at ? { ...one, ...change } : one)));

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/store', { preserveScroll: true }); }}>
                <Row label={__('Currency of your prices')} htmlFor="currency" error={errors.currency}>
                    <select id="currency" className={boxed} value={form.data.currency} onChange={(e) => form.setData('currency', e.target.value)}>
                        {store.currencies.map((code) => <option key={code} value={code}>{code}</option>)}
                    </select>
                </Row>
                {store.priced && <p className="text-muted-foreground text-sm">{__('Changing the currency does not convert your prices: check each one afterwards.')}</p>}
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">{__('Shipping')}</legend>
                    <p className="text-muted-foreground text-sm">{__('Each way of sending, and what it costs. Give two-letter country codes (such as US, CA) to offer it only there; leave them empty for everywhere else. With none set up and no USPS service chosen, nothing is charged for sending.')}</p>
                    <Sortable ids={ways.map((_, i) => String(i))} onMove={(from, to) => form.setData('shipping', arrayMove(ways, from, to))}>
                        {(i) => { const one = ways[i]; return (
                        <div className="grid gap-2 sm:grid-cols-2">
                            <Input aria-label={__('Name, such as Standard post')} placeholder={__('Name, such as Standard post')} required value={one.name} onChange={(e) => setWay(i, { name: e.target.value })} />
                            <Input inputMode="decimal" aria-label={__('Price')} placeholder={__('Price')} required value={one.price} onChange={(e) => setWay(i, { price: e.target.value.trim() })} />
                            <Input inputMode="decimal" aria-label={__('Added for each further item')} placeholder={__('Added for each further item')} value={one.extra} onChange={(e) => setWay(i, { extra: e.target.value.trim() })} />
                            <Input inputMode="decimal" aria-label={__('Free for orders of at least')} placeholder={__('Free for orders of at least')} value={one.free_over} onChange={(e) => setWay(i, { free_over: e.target.value.trim() })} />
                            <Input aria-label={__('Country codes')} placeholder={__('Country codes')} value={one.countries} onChange={(e) => setWay(i, { countries: e.target.value })} />
                            <Input aria-label={__('Only for this shipping class')} placeholder={__('Only for this shipping class')} maxLength={60} value={one.only} onChange={(e) => setWay(i, { only: e.target.value })} />
                            <div><Button type="button" variant="ghost" size="sm" onClick={() => form.setData('shipping', ways.filter((_, at) => at !== i))}>{__('Remove')}</Button></div>
                            {['name', 'price', 'extra', 'free_over', 'countries'].map((key) => errors[`shipping.${i}.${key}`]).filter(Boolean).map((message) => <p key={message} className="text-destructive text-sm sm:col-span-2">{message}</p>)}
                        </div>
                        ); }}
                    </Sortable>
                    <div><Button type="button" variant="outline" size="sm" onClick={() => form.setData('shipping', [...ways, { name: '', price: '', extra: '', free_over: '', countries: '', only: '' }])}>{__('Add a way of sending')}</Button></div>
                </fieldset>
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">{__('USPS prices at checkout')}</legend>
                    <p className="text-muted-foreground text-sm">{__('When prices are in USD and every item has a weight. For addresses in the United States:')}</p>
                    {Object.entries(store.services).map(([code, name]) => (
                        <Toggle key={code} label={name} checked={usps.services.includes(code)}
                            onChange={(on) => setUsps({ services: on ? [...usps.services, code] : usps.services.filter((other) => other !== code) })} />
                    ))}
                    <p className="text-muted-foreground mt-2 text-sm">{__('For other countries:')}</p>
                    {Object.entries(store.abroad).map(([code, name]) => (
                        <Toggle key={code} label={name} checked={usps.abroad.includes(code)}
                            onChange={(on) => setUsps({ abroad: on ? [...usps.abroad, code] : usps.abroad.filter((other) => other !== code) })} />
                    ))}
                    <div className="grid items-start gap-4 sm:grid-cols-2">
                        {errors['usps.services'] && <p role="alert" className="text-destructive text-sm">{errors['usps.services']}</p>}
                        <Row label={__('ZIP code you send from')} htmlFor="usps-origin" error={errors['usps.origin']}>
                            <Input id="usps-origin" inputMode="numeric" maxLength={5} value={usps.origin} onChange={(e) => setUsps({ origin: e.target.value })} />
                        </Row>
                        {([['length', __('Box length (inches)')], ['width', __('Box width (inches)')], ['height', __('Box height (inches)')], ['packing', __('Weight of packing (ounces)')]] as const).map(([key, label]) => (
                            <Row key={key} label={label} htmlFor={`usps-${key}`} error={errors[`usps.${key}`]}>
                                <Input id={`usps-${key}`} type="number" step="any" min={0} value={usps[key]} onChange={(e) => setUsps({ [key]: e.target.value })} />
                            </Row>
                        ))}
                    </div>
                </fieldset>
                <Row label={__('Sales tax rates')} htmlFor="tax-rates" help={__('One on each line: country, state, start of postal code, percent. Leave the state or postal code empty to cover the whole of it, such as “US, TX, , 6.25”. Where no line fits, no tax is charged. You are responsible for where you collect and at what rate.')} error={errors.tax_rates}>
                    <textarea id="tax-rates" className={`${boxed} font-mono`} rows={5} placeholder={'US, TX, , 6.25\nUS, TX, 750, 8.25'} value={form.data.tax_rates} onChange={(e) => form.setData('tax_rates', e.target.value)} />
                </Row>
                <Row label={__('What the tax is called')} htmlFor="tax-name" error={errors.tax_name}>
                    <Input id="tax-name" placeholder={__('Sales tax')} value={form.data.tax_name} onChange={(e) => form.setData('tax_name', e.target.value)} />
                </Row>
                <Toggle label={__('Charge tax on shipping too')} checked={form.data.tax_shipping} onChange={(value) => form.setData('tax_shipping', value)} />
                <fieldset className="grid gap-2">
                    <legend className="mb-1 text-sm font-medium">{__('Tell these people about new orders')}</legend>
                    {store.people.map((person) => (
                        <Toggle key={person.id} label={person.name} checked={form.data.notify.includes(person.id)}
                            onChange={(on) => form.setData('notify', on ? [...form.data.notify, person.id] : form.data.notify.filter((other) => other !== person.id))} />
                    ))}
                </fieldset>
                <Row label={__('Also email these addresses')} htmlFor="store-emails" help={__('One on each line. With nobody chosen, owners and admins are told.')} error={errors.emails}>
                    <textarea id="store-emails" className={boxed} rows={3} value={form.data.emails} onChange={(e) => form.setData('emails', e.target.value)} />
                </Row>
                <div><Button type="submit" disabled={form.processing || !form.isDirty}>{__('Save')}</Button></div>
            </form>
            <TaxLookup held={store.taxFiles} states={store.taxStates} />
            {store.keys && <UspsKeys keys={store.keys} />}
            {store.pirate && <PirateShip pirate={store.pirate} />}
        </Card>
    );
}

function TaxLookup({ held, states }: { held: { state: string; fetched: string; areas: number }[]; states: string[] }) {
    const form = useForm({ state: '' });
    const [stopping, setStopping] = useState<string | null>(null);

    return (
        <form className="grid gap-3 border-t pt-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/tax-files', { preserveScroll: true }); }}>
            <p className="text-sm font-medium">{__('Sales tax for any address')}</p>
            <p className="text-muted-foreground text-sm">{__('Choose a state where you collect sales tax. Its own rate files are fetched free and kept here, and fetched again each quarter. A rate written above for a postal code still wins. With USPS keys saved, the exact city and county rate is found; without them, the lowest rate in the ZIP code is charged. You are responsible for where you collect.')}</p>
            {held.map((one) => (
                <div key={one.state} className="flex flex-wrap items-center gap-2 text-sm">
                    <span>{__(':state: fetched :date', { state: one.state, date: one.fetched })}</span>
                    <Button type="button" variant="outline" size="sm" onClick={() => router.post('/admin/settings/tax-files', { state: one.state }, { preserveScroll: true })}>{__('Fetch again')}</Button>
                    <Button type="button" variant="outline" size="sm" onClick={() => setStopping(one.state)}>{__('Stop using')}</Button>
                </div>
            ))}
            <div className="flex flex-wrap items-center gap-2">
                <select aria-label={__('State')} className={`${boxed} w-auto`} value={form.data.state} onChange={(e) => form.setData('state', e.target.value)}>
                    <option value="">{__('Choose a state')}</option>
                    {states.map((state) => <option key={state} value={state}>{state}</option>)}
                </select>
                <Button type="submit" disabled={form.processing || !form.data.state}>{form.processing ? __('Fetching…') : __('Fetch the files')}</Button>
            </div>
            <Confirm open={stopping !== null} danger title={__('Stop using')} question={__('The rate files for :state are removed, and its exact tax is no longer worked out. You can fetch them again later.', { state: stopping ?? '' })}
                onClose={() => setStopping(null)} onYes={() => router.delete(`/admin/settings/tax-files/${stopping}`, { preserveScroll: true })} />
        </form>
    );
}

function UspsKeys({ keys }: { keys: { client_id: string; saved: boolean } }) {
    const form = useForm({ client_id: keys.client_id, secret: '' });

    return (
        <form className="grid gap-4 border-t pt-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/usps', { preserveScroll: true, onSuccess: () => form.setData('secret', '') }); }}>
            <LeaveGuard dirty={form.isDirty} />
            <p className="text-muted-foreground text-sm">{__('USPS keys, from an app you make at developers.usps.com.')}</p>
            <Row label={__('Consumer key')} htmlFor="usps-key" error={form.errors.client_id}>
                <Input id="usps-key" autoComplete="off" value={form.data.client_id} onChange={(e) => form.setData('client_id', e.target.value)} />
            </Row>
            <Row label={__('Consumer secret')} htmlFor="usps-secret" help={keys.saved ? __('Saved. Leave empty to keep it.') : undefined} error={form.errors.secret}>
                <Input id="usps-secret" type="password" autoComplete="new-password" value={form.data.secret} onChange={(e) => form.setData('secret', e.target.value)} />
            </Row>
            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={form.processing}>{__('Save keys')}</Button>
                {keys.saved && <Button type="button" variant="outline" onClick={() => router.post('/admin/settings/usps/check', {}, { preserveScroll: true })}>{__('Ask USPS for a test price')}</Button>}
            </div>
        </form>
    );
}

function PirateShip({ pirate }: { pirate: NonNullable<NonNullable<Props['store']>['pirate']> }) {
    const [removing, setRemoving] = useState<number | null>(null);

    return (
        <div className="grid gap-3 border-t pt-4">
            <p className="text-sm font-medium">Pirate Ship</p>
            <p className="text-muted-foreground text-sm">{__('In Pirate Ship, open Settings, Integrations, choose WooCommerce, and give this address. Sign in here when asked and choose Allow. Paid orders then appear there, and tracking numbers come back by themselves.')}</p>
            <p className="bg-muted rounded-md p-2 font-mono text-sm break-all">{pirate.url}</p>
            {pirate.keys.map((key) => (
                <div key={key.id} className="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <span>{key.name} · {key.used ? __('Last used :when').replace(':when', key.used) : __('Not used yet')}</span>
                    <Button type="button" variant="ghost" size="sm" onClick={() => setRemoving(key.id)}>{__('Disconnect')}</Button>
                </div>
            ))}
            {pirate.made && (
                <div className="bg-muted grid gap-1 rounded-md p-3 text-sm break-all">
                    <p>{__('Copy these now. They are not shown again.')}</p>
                    <p>{__('Consumer key')}: <span className="font-mono">{pirate.made.key}</span></p>
                    <p>{__('Consumer secret')}: <span className="font-mono">{pirate.made.secret}</span></p>
                </div>
            )}
            <div><Button type="button" variant="outline" size="sm" onClick={() => router.post('/admin/settings/shop-keys', {}, { preserveScroll: true })}>{__('Make keys by hand')}</Button></div>
            {pirate.calls.length > 0 && (
                <details className="text-sm">
                    <summary className="cursor-pointer">{__('What was asked for lately')}</summary>
                    <ul className="mt-2 grid gap-1 font-mono text-xs break-all">
                        {pirate.calls.map((call, i) => <li key={i}>{new Date(call.at).toLocaleString()} · {call.status} · {call.method} {call.path}</li>)}
                    </ul>
                </details>
            )}
            <Confirm open={removing !== null} danger title={__('Disconnect')} question={__('It can no longer see orders or mark them as sent.')}
                onClose={() => setRemoving(null)} onYes={() => router.delete(`/admin/settings/shop-keys/${removing}`, { preserveScroll: true })} />
        </div>
    );
}

function TemplatesTab({ templates, stickyHeader }: { templates: NonNullable<Props['templates']>; stickyHeader: boolean }) {
    const [resetting, setResetting] = useState<{ key: string; label: string } | null>(null);
    const [dropping, setDropping] = useState<{ key: string; label: string } | null>(null);
    const [looking, setLooking] = useState<string | null>(null);

    return (
        <Card>
            <p className="text-muted-foreground text-sm">{__('How each kind of page is laid out. Changing one changes every page of that kind.')}</p>
            <ul className="grid gap-2">
                {templates.map((one) => (
                    <li key={one.key} className="flex flex-wrap items-center gap-2 border-b pb-2 last:border-0 last:pb-0">
                        <span className="me-auto text-sm font-medium">{one.label}{one.drafted && <span className="text-muted-foreground font-normal"> · {__('Unpublished draft')}</span>}</span>
                        {one.drafted && <Button asChild variant="ghost" size="sm"><a href={`/admin/templates/${one.key}/preview`} target="_blank" rel="noopener">{__('Preview')}</a></Button>}
                        {one.drafted && <Button type="button" size="sm" onClick={() => router.post(`/admin/templates/${one.key}/publish`, {}, { preserveScroll: true })}>{__('Publish')}</Button>}
                        {one.drafted && <Button type="button" variant="ghost" size="sm" className="text-destructive" onClick={() => setDropping(one)}>{__('Discard draft')}</Button>}
                        {one.history.length > 0 && <Button type="button" variant="ghost" size="sm" onClick={() => setLooking(one.key)}>{__('History')}</Button>}
                        {one.changed && <Button type="button" variant="ghost" size="sm" onClick={() => setResetting(one)}>{__('Reset')}</Button>}
                        <Button asChild variant="outline" size="sm"><Link href={`/admin/templates/${one.key}/builder`}>{__('Edit')}</Link></Button>
                    </li>
                ))}
            </ul>
            <Toggle label={__('Keep the header at the top while scrolling')} checked={stickyHeader} onChange={(sticky) => router.post('/admin/templates/options', { sticky }, { preserveScroll: true })} />
            <DesignHistory open={looking !== null} versions={templates.find((one) => one.key === looking)?.history ?? []} to={templates.find((one) => one.key === looking)?.at ?? null} onClose={() => setLooking(null)} />
            <Confirm open={dropping !== null} danger title={__('Discard draft')} question={__('The unpublished changes to “:name” are thrown away. The public site stays as it is.', { name: dropping?.label ?? '' })}
                onClose={() => setDropping(null)} onYes={() => router.delete(`/admin/templates/${dropping!.key}/draft`, { preserveScroll: true })} />
            <Confirm open={resetting !== null} danger title={__('Reset')} question={__('Go back to the built-in layout for “:name”? You can bring yours back from History.', { name: resetting?.label ?? '' })}
                onClose={() => setResetting(null)} onYes={() => router.delete(`/admin/templates/${resetting!.key}`, { preserveScroll: true })} />
        </Card>
    );
}

function NewsletterTab({ newsletter }: { newsletter: NewsletterSetup }) {
    const key = useForm({ key: newsletter.key, secret: '' });
    const chosen = useForm({ list: newsletter.list, from: newsletter.from, fromName: newsletter.fromName });
    const [leaving, setLeaving] = useState(false);

    return (
        <>
            <LeaveGuard dirty={key.isDirty || (newsletter.connected && chosen.isDirty)} />
            <form onSubmit={(e) => { e.preventDefault(); key.post('/admin/settings/newsletter/key', { preserveScroll: true, onSuccess: () => key.setData('secret', '') }); }}>
                <Card>
                    <p className="text-muted-foreground text-sm">{__('Your readers’ list is kept at :service, which sends the email and handles leaving the list. There, make an application under your own account (developer.constantcontact.com), give it this redirect address, and copy its key and secret here.', { service: newsletter.name })}</p>
                    <p className="text-sm break-all select-all">{newsletter.returnTo}</p>
                    <Row label={__('API key')} htmlFor="nl-key" error={key.errors.key}><Input id="nl-key" value={key.data.key} onChange={(e) => key.setData('key', e.target.value)} autoComplete="off" /></Row>
                    <Row label={__('Secret')} htmlFor="nl-secret" help={newsletter.saved ? __('Saved. Leave empty to keep it.') : undefined} error={key.errors.secret}><Input id="nl-secret" type="password" value={key.data.secret} onChange={(e) => key.setData('secret', e.target.value)} autoComplete="new-password" /></Row>
                    <div className="flex flex-wrap gap-2">
                        <Button type="submit" disabled={key.processing}>{__('Save')}</Button>
                        {newsletter.saved && <Button asChild variant="outline"><a href="/admin/settings/newsletter/connect">{newsletter.connected ? __('Sign in again') : __('Sign in to :service', { service: newsletter.name })}</a></Button>}
                        {newsletter.connected && <Button type="button" variant="ghost" onClick={() => setLeaving(true)}>{__('Disconnect')}</Button>}
                    </div>
                </Card>
            </form>
            {newsletter.connected && (
                <form onSubmit={(e) => { e.preventDefault(); chosen.post('/admin/settings/newsletter/choose', { preserveScroll: true }); }}>
                    <Card>
                        {newsletter.problem && <p className="text-destructive text-sm">{newsletter.problem}</p>}
                        <Row label={__('List readers join')} htmlFor="nl-list" error={chosen.errors.list}>
                            <select id="nl-list" className={boxed} value={chosen.data.list} onChange={(e) => chosen.setData('list', e.target.value)}>
                                <option value="">{__('None')}</option>
                                {newsletter.lists.map((one) => <option key={one.id} value={one.id}>{one.name}</option>)}
                            </select>
                        </Row>
                        <Row label={__('Send from')} htmlFor="nl-from" help={__('An address confirmed at your email service.')} error={chosen.errors.from}>
                            <select id="nl-from" className={boxed} value={chosen.data.from} onChange={(e) => chosen.setData('from', e.target.value)}>
                                <option value="">{__('None')}</option>
                                {newsletter.senders.map((one) => <option key={one} value={one}>{one}</option>)}
                            </select>
                        </Row>
                        <Row label={__('Sender name')} htmlFor="nl-name" error={chosen.errors.fromName}><Input id="nl-name" maxLength={80} value={chosen.data.fromName} onChange={(e) => chosen.setData('fromName', e.target.value)} /></Row>
                        <div><Button type="submit" disabled={chosen.processing}>{__('Save')}</Button></div>
                    </Card>
                </form>
            )}
            <Confirm open={leaving} danger title={__('Disconnect')} question={__('Disconnect :service? Sign-ups and sending stop until you sign in again.', { service: newsletter.name })} onClose={() => setLeaving(false)} onYes={() => { setLeaving(false); router.post('/admin/settings/newsletter/disconnect', {}, { preserveScroll: true }); }} />
        </>
    );
}

function AdsTab({ ads }: { ads: Ads }) {
    const form = useForm({ head: ads.head, codes: ads.codes });

    return (
        <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/ads', { preserveScroll: true }); }}>
            <LeaveGuard dirty={form.isDirty} />
            <Card>
                <p className="text-muted-foreground text-sm">{__('For an ad network such as Google AdSense. Ads you sell yourself are under Ads in the menu, and show first. This code runs on your visitors’ pages, so paste only what your network gave you.')}</p>
                <Row label={__('Loading code, on every page')} htmlFor="ads-head">
                    <textarea id="ads-head" className={boxed + ' font-mono text-xs'} rows={3} value={form.data.head} onChange={(e) => form.setData('head', e.target.value)} />
                </Row>
                {ads.spots.map((spot) => (
                    <Row key={spot.key} label={spot.name} htmlFor={'ads-' + spot.key}>
                        <textarea id={'ads-' + spot.key} className={boxed + ' font-mono text-xs'} rows={3} value={form.data.codes[spot.key] ?? ''} onChange={(e) => form.setData('codes', { ...form.data.codes, [spot.key]: e.target.value })} />
                    </Row>
                ))}
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </Card>
        </form>
    );
}

/** Outside the look's own form: each of these acts at once. */
function ThemeShare({ appearance }: { appearance: Appearance }) {
    const [sites, setSites] = useState<number[]>([]);
    const [circles, setCircles] = useState<number[]>([]);
    const [asking, setAsking] = useState<'publish' | 'discard' | 'send' | null>(null);
    const [file, setFile] = useState<File | null>(null);
    const flip = (list: number[], id: number) => list.includes(id) ? list.filter((one) => one !== id) : [...list, id];
    const after = { preserveState: false, preserveScroll: true, onFinish: () => setAsking(null) };

    return (
        <Card>
            <h2 className="font-semibold">{__('Move or share this theme')}</h2>
            <p className="text-muted-foreground text-sm">{__('The theme, colours, fonts, headers, footers and page layouts, with their pictures. Your pages and words stay here. A theme that arrives waits as a draft until you publish it.')}</p>
            {appearance.waiting > 0 && (
                <div className="flex flex-wrap items-center gap-2 rounded-lg border p-3">
                    <span className="me-auto text-sm">{__('Drafts of the look waiting: :count', { count: String(appearance.waiting) })}</span>
                    <Button asChild variant="outline" size="sm"><a href="/admin/design/preview?to=/" target="_blank" rel="noopener">{__('Preview the whole site')}</a></Button>
                    <Button type="button" size="sm" onClick={() => setAsking('publish')}>{__('Publish all drafts')}</Button>
                    <Button type="button" variant="ghost" size="sm" onClick={() => setAsking('discard')}>{__('Discard all drafts')}</Button>
                </div>
            )}
            <div className="flex flex-wrap items-center gap-2">
                <Button asChild variant="outline" size="sm"><a href="/admin/settings/theme/export">{__('Download as a file')}</a></Button>
                <label className="text-sm">
                    <span className="sr-only">{__('Theme file')}</span>
                    <input type="file" accept=".zip" onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
                </label>
                <Button type="button" variant="outline" size="sm" disabled={!file} onClick={() => router.post('/admin/settings/theme/import', { file }, { preserveState: false, preserveScroll: true })}>{__('Load the file')}</Button>
            </div>
            {appearance.sites.length > 0 && (
                <fieldset className="flex flex-wrap items-center gap-3">
                    <legend className="mb-1 text-sm font-medium">{__('Send to sites')}</legend>
                    {appearance.circles.map((one) => <Toggle key={'c' + one.id} label={__('Circle: :name', { name: one.name })} checked={circles.includes(one.id)} onChange={() => setCircles(flip(circles, one.id))} />)}
                    {appearance.sites.map((one) => <Toggle key={one.id} label={one.name} checked={sites.includes(one.id)} onChange={() => setSites(flip(sites, one.id))} />)}
                    <Button type="button" size="sm" disabled={!sites.length && !circles.length} onClick={() => setAsking('send')}>{__('Send')}</Button>
                </fieldset>
            )}
            <Confirm open={asking === 'publish'} title={__('Publish all drafts')} question={__('Every waiting draft of the look goes public, including any you made yourself.')}
                onClose={() => setAsking(null)} onYes={() => router.post('/admin/settings/theme/publish', {}, after)} />
            <Confirm open={asking === 'discard'} danger title={__('Discard all drafts')} question={__('The unpublished changes are thrown away and the site stays as it is now public.')}
                onClose={() => setAsking(null)} onYes={() => router.delete('/admin/settings/theme/drafts', after)} />
            <Confirm open={asking === 'send'} title={__('Send')} question={__('Send this theme? It replaces any drafts of the look waiting there, and changes nothing public until published there.')}
                onClose={() => setAsking(null)} onYes={() => router.post('/admin/settings/theme/send', { sites, circles }, after)} />
        </Card>
    );
}

function AppearanceTab({ appearance }: { appearance: Appearance }) {
    const form = useForm({ theme: appearance.theme, style: appearance.style, design: appearance.design, draft: false });
    const [looking, setLooking] = useState(false);
    const [discarding, setDiscarding] = useState(false);
    const [starting, setStarting] = useState<{ key: string; name: string } | null>(null);
    const styles = appearance.themes.find((theme) => theme.key === form.data.theme)!.styles;
    const chosen = (styles.find((style) => style.key === form.data.style) ?? styles[0]).tokens;
    const send = (draft: boolean) => {
        form.transform((data) => ({ ...data, draft }));
        form.post('/admin/settings/look', { preserveScroll: true, onSuccess: () => form.setDefaults() });
    };

    return (
        <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); send(false); }}>
            <LeaveGuard dirty={form.isDirty} />
            <div className="bg-card flex flex-wrap items-center gap-2 rounded-xl border p-3">
                <span className="text-muted-foreground me-auto text-sm">{appearance.drafted ? __('There is a draft. The public site does not show it yet.') : ''}</span>
                {appearance.history.length > 0 && <Button type="button" variant="ghost" size="sm" onClick={() => setLooking(true)}>{__('History')}</Button>}
                {appearance.drafted && <Button type="button" variant="ghost" size="sm" onClick={() => setDiscarding(true)}>{__('Discard draft')}</Button>}
                {appearance.drafted && !form.isDirty && <Button asChild variant="outline" size="sm"><a href="/admin/design/preview?to=/" target="_blank" rel="noopener">{__('Preview the whole site')}</a></Button>}
                <Button type="button" variant="outline" size="sm" disabled={form.processing || !form.isDirty} onClick={() => send(true)}>{__('Save draft')}</Button>
                <Button type="submit" size="sm" disabled={form.processing || (!form.isDirty && !appearance.drafted)}>{__('Publish')}</Button>
            </div>
            <Card>
                <h2 className="font-semibold">{__('Theme')}</h2>
                <p className="text-muted-foreground text-sm">{__('A theme sets the look and layout. Your pages and words stay the same whichever you wear. Each theme also offers ready-made pages in the builder.')}</p>
                <fieldset className="grid gap-3 sm:grid-cols-2">
                    <legend className="sr-only">{__('Theme')}</legend>
                    {appearance.themes.map((theme) => (
                        <label key={theme.key} className={'flex cursor-pointer gap-2 rounded-lg border p-3 ' + (form.data.theme === theme.key ? 'border-primary ring-primary ring-1' : '')}>
                            <input type="radio" name="theme" value={theme.key} checked={form.data.theme === theme.key} className="mt-1"
                                onChange={() => form.setData((data) => ({ ...data, theme: theme.key, style: 'plain' }))} />
                            <span className="grid gap-1">
                                <span className="text-sm font-medium">{theme.name}</span>
                                <span className="text-muted-foreground text-xs">{theme.description}</span>
                                <span className="flex gap-1" aria-hidden="true">
                                    {(['background', 'accent', 'link', 'text'] as const).map((name) => <span key={name} className="size-4 rounded-full border" style={{ background: theme.styles[0].tokens.color[name][0] }} />)}
                                </span>
                            </span>
                        </label>
                    ))}
                </fieldset>
            </Card>
            <Card>
                <p className="text-muted-foreground text-sm">{__('The colours and fonts of your public pages and emails. This admin keeps its own look.')}</p>
                <fieldset className="grid gap-3 sm:grid-cols-2">
                    <legend className="sr-only">{__('Style')}</legend>
                    {styles.map((style) => (
                        <label key={style.key} className={'grid cursor-pointer gap-2 rounded-lg border p-3 ' + (form.data.style === style.key ? 'border-primary ring-primary ring-1' : '')}>
                            <span className="flex items-center gap-2 text-sm font-medium">
                                <input type="radio" name="style" value={style.key} checked={form.data.style === style.key} onChange={() => form.setData('style', style.key)} />
                                {style.name}
                            </span>
                            <span className="grid grid-cols-2 overflow-hidden rounded-md border">
                                {([0, 1] as const).map((mode) => (
                                    <span key={mode} className="grid justify-items-start gap-1 p-2" style={{ background: style.tokens.color.background[mode], color: style.tokens.color.text[mode], fontFamily: style.tokens.font.heading }}>
                                        <span className="text-lg font-bold">{mode === 0 ? __('Light') : __('Dark')}</span>
                                        <span className="text-xs underline" style={{ color: style.tokens.color.link[mode] }}>{__('Link')}</span>
                                        <span className="rounded px-2 py-0.5 text-xs" style={{ background: style.tokens.color.accent[mode], color: style.tokens.color['on-accent'][mode] }}>{__('Button')}</span>
                                    </span>
                                ))}
                            </span>
                        </label>
                    ))}
                </fieldset>
                {form.errors.style && <p className="text-destructive text-sm">{form.errors.style}</p>}
            </Card>
            {/* Stays in sight while the values under it are changed. */}
            <div className="sticky top-2 z-10"><DesignPreview url="/" tokens={layer(chosen, form.data.design)} /></div>
            <Card>
                <h2 className="font-semibold">{__('Your own changes')}</h2>
                <p className="text-muted-foreground text-sm">{__('These are laid over whichever style you choose. What you leave empty follows the style, and updates never overwrite them.')}</p>
                <DesignFields fields={appearance.fields} inherited={chosen} value={form.data.design} errors={form.errors as Record<string, string>} onChange={(design) => form.setData('design', design)} />
            </Card>
            <Card>
                <h2 className="font-semibold">{__('Starter sites')}</h2>
                <p className="text-muted-foreground text-sm">{appearance.fresh
                    ? __('Your site is empty. A starter site gives it a theme, pages, menus, a contact form and a few sample entries to change or delete.')
                    : __('Your site has content, so a starter site only changes the theme and adds its pages as drafts. Nothing you have is changed or removed.')}</p>
                <div className="flex flex-wrap gap-2">
                    {appearance.starters.map((one) => <Button key={one.key} type="button" variant="outline" size="sm" title={one.description} onClick={() => setStarting(one)}>{one.name}</Button>)}
                </div>
            </Card>
            <DesignHistory open={looking} versions={appearance.history} to="/" onClose={() => setLooking(false)} />
            <Confirm open={starting !== null} title={__('Add starter site')} question={appearance.fresh
                ? __('Add the “:name” starter site? Its pages, menus and sample entries are published.', { name: starting?.name ?? '' })
                : __('Add the “:name” starter site? The theme changes at once and its pages arrive as drafts.', { name: starting?.name ?? '' })}
                onClose={() => setStarting(null)} onYes={() => router.post('/admin/settings/starter', { starter: starting!.key }, { preserveState: false, preserveScroll: true, onFinish: () => setStarting(null) })} />
            <Confirm open={discarding} danger title={__('Discard draft')} question={__('The unpublished changes are thrown away and the site stays as it is now public.')}
                onClose={() => setDiscarding(false)} onYes={() => router.delete('/admin/settings/look/draft', { preserveState: false, preserveScroll: true })} />
        </form>
    );
}

type Numbers = { on: boolean; pattern: string; start: number; when: string };

function AccountsTab({ accounts }: { accounts: NonNullable<Props['accounts']> }) {
    const form = useForm({ registration: accounts.registration, notify: accounts.notify, emails: accounts.emails, copies: accounts.copies, questions: accounts.questions, numbers: accounts.numbers, messages: accounts.messages, duplicates: accounts.duplicates });
    const numbers = form.data.numbers;
    const setNumbers = (change: Partial<Numbers>) => form.setData('numbers', { ...numbers, ...change });
    const errors = form.errors as Record<string, string>;

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/accounts', { preserveScroll: true }); }}>
                <Row label={__('Who can make an account')} htmlFor="registration" error={form.errors.registration}>
                    <select id="registration" className={boxed} value={form.data.registration} onChange={(e) => form.setData('registration', e.target.value)}>
                        <option value="closed">{__('Only people you add under Users')}</option>
                        <option value="open">{__('Anyone, once they confirm their email')}</option>
                        <option value="approval">{__('Anyone can ask, and you approve each one')}</option>
                    </select>
                </Row>
                <p className="text-muted-foreground text-sm">{__('Sign-up needs email to be set up. New accounts are members: they see member links, not this admin.')}</p>
                {form.data.registration !== 'closed' && (
                    <>
                        <fieldset className="grid gap-2">
                            <legend className="mb-2 text-sm font-medium">{form.data.registration === 'open' ? __('Tell these people when someone makes an account') : __('Tell these people when someone is waiting')}</legend>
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
                {form.data.registration !== 'closed' && (
                    <>
                        <h2 className="font-bold">{__('Sign-up messages')}</h2>
                        <p className="text-muted-foreground text-sm">{__('Leave one empty to use the wording shown in it. :site is your site’s name. After the email is confirmed, :name and :number may be used too.')}</p>
                        {[
                            ['confirm', __('Email asking them to confirm')],
                            ...(form.data.registration === 'approval'
                                ? [['waiting', __('Shown while they wait for approval')], ['approved', __('Email when approved')], ['declined', __('Email when declined')]]
                                : [['ready', __('Shown when their account is ready')]]),
                        ].map(([key, label]) => (
                            <Row key={key} label={label} htmlFor={`message-${key}`} error={errors[`messages.${key}`]}>
                                <textarea id={`message-${key}`} className={boxed} rows={3} maxLength={2000} placeholder={accounts.defaults[key]}
                                    value={form.data.messages[key]} onChange={(e) => form.setData('messages', { ...form.data.messages, [key]: e.target.value })} />
                            </Row>
                        ))}
                        {form.data.registration === 'approval' && (
                            <Row label={__('Send a copy of the approved and declined messages to')} htmlFor="copies" help={__('One email address on each line.')} error={errors.copies}>
                                <textarea id="copies" className={boxed} rows={2} maxLength={2000} value={form.data.copies} onChange={(e) => form.setData('copies', e.target.value)} />
                            </Row>
                        )}
                    </>
                )}
                <h2 className="font-bold">{__('Questions at sign-up')}</h2>
                <p className="text-muted-foreground text-sm">{__('Name, email and password are always asked.')}</p>
                {(errors.questions || errors['questions.0.label']) && <p className="text-destructive text-sm">{errors.questions || errors['questions.0.label']}</p>}
                <QuestionList fields={form.data.questions} most={30} onChange={(questions) => form.setData('questions', questions)} />
                <h2 className="font-bold">{__('Likely duplicates')}</h2>
                <p className="text-muted-foreground text-sm">{__('Staff are warned when a new account matches one already here on any of these.')}</p>
                {[{ key: 'name', label: __('Name') }, { key: 'email', label: __('Email address') },
                    ...form.data.questions.filter((one) => one.key && !['checkbox', 'select'].includes(one.type)).map((one) => ({ key: one.key as string, label: one.label }))].map((one) => (
                    <Toggle key={one.key} label={one.label} checked={form.data.duplicates.compare.includes(one.key)}
                        onChange={(on) => form.setData('duplicates', { ...form.data.duplicates, compare: on ? [...form.data.duplicates.compare, one.key] : form.data.duplicates.compare.filter((other) => other !== one.key) })} />
                ))}
                <Row label={__('Words to ignore in names')} htmlFor="ignore" help={__('Such as Jr, Pastor or Dr, with spaces between.')}>
                    <Input id="ignore" maxLength={500} value={form.data.duplicates.ignore} onChange={(e) => form.setData('duplicates', { ...form.data.duplicates, ignore: e.target.value })} />
                </Row>
                <h2 className="font-bold">{__('Member numbers')}</h2>
                <Toggle label={__('Give members a number')} checked={numbers.on} onChange={(on) => setNumbers({ on })} />
                {numbers.on && (
                    <>
                        <Row label={__('Pattern')} htmlFor="pattern" error={errors['numbers.pattern']}
                            help={__('{number:3} is the count, {year} the year, and {Question} the answer to the question with that name. Put [ ] around a part to leave it out when its answer is empty.')}>
                            <Input id="pattern" required maxLength={100} value={numbers.pattern} onChange={(e) => setNumbers({ pattern: e.target.value })} />
                        </Row>
                        <p className="text-muted-foreground text-sm">{__('Example')}: <code>{'{Country}-[{State}|Country=US,CA]{number:3}'}</code></p>
                        <Row label={__('First number')} htmlFor="start" error={errors['numbers.start']} help={__('Each different beginning counts on its own. A number is never given twice.')}>
                            <Input id="start" type="number" min="1" value={numbers.start} onChange={(e) => setNumbers({ start: Number(e.target.value) })} />
                        </Row>
                        {form.data.registration === 'approval' && (
                            <Row label={__('Give the number')} htmlFor="when">
                                <select id="when" className={boxed} value={numbers.when} onChange={(e) => setNumbers({ when: e.target.value })}>
                                    <option value="approval">{__('When the account is approved')}</option>
                                    <option value="signup">{__('As soon as the email is confirmed')}</option>
                                </select>
                            </Row>
                        )}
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
            <LeaveGuard dirty={form.isDirty} />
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

function GitHubCard({ github }: { github: NonNullable<Props['github']> }) {
    const form = useForm({ token: '' });
    const [forgetting, setForgetting] = useState(false);

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <h2 className="font-bold">{__('Sending wording fixes to GitHub')}</h2>
            <p className="text-sm">{__('Only for those who maintain :repository. With their token, wording corrected here can be sent there from the Translations screen.', { repository: github.repository })}</p>
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/github', { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                <Row label={__('GitHub token')} htmlFor="github-token" help={github.saved ? __('A token is saved. Enter another to replace it.') : __('A fine-grained token for that repository, with write access to Contents and Pull requests.')} error={form.errors.token}>
                    <Input id="github-token" type="password" autoComplete="off" required value={form.data.token} onChange={(e) => form.setData('token', e.target.value)} />
                </Row>
                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing}>{__('Save')}</Button>
                    {github.saved && <Button type="button" variant="ghost" className="text-destructive" onClick={() => setForgetting(true)}>{__('Remove token')}</Button>}
                </div>
            </form>
            <Confirm open={forgetting} title={__('Remove token')} question={__('This site will no longer be able to send wording to GitHub.')}
                onClose={() => setForgetting(false)} onYes={() => router.delete('/admin/settings/github', { preserveScroll: true })} />
        </Card>
    );
}

function AiTab({ translator }: { translator: NonNullable<Props['translator']> }) {
    const service = useForm({ key: '', model: translator.model });

    return (
        <Card>
            <LeaveGuard dirty={service.isDirty} />
            <h2 className="font-bold">{__('Your AI key')}</h2>
            <p className="text-muted-foreground text-sm">{__('One key from openrouter.ai switches on the companion, making pictures and machine translation. OpenRouter charges you for what is used.')}</p>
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
    );
}

function LanguagesTab({ choices, github }: { choices: NonNullable<Props['languageChoices']>; github: Props['github'] }) {
    const [code, setCode] = useState('');
    const [removing, setRemoving] = useState<string | null>(null);

    return (
        <>
            <Card>
                <p className="text-sm">{__('The wording itself is edited under Translations.')}</p>
                <ul className="divide-y text-sm">
                    <li className="py-2">{__('English')}</li>
                    {Object.entries(choices.added).map(([added, name]) => (
                        <li key={added} className="flex items-center justify-between py-1">
                            {name} <Button variant="ghost" size="sm" onClick={() => setRemoving(added)}>{__('Remove')}</Button>
                        </li>
                    ))}
                </ul>
                {Object.keys(choices.added).length > 0 && (
                    <Row label={__('Site language')} htmlFor="site-language" help={__('For visitors who have not picked one, and for notices to staff.')}>
                        <select id="site-language" className={boxed} value={choices.site} onChange={(e) => router.put('/admin/settings/languages/site', { code: e.target.value }, { preserveScroll: true })}>
                            <option value="en">{__('English')}</option>
                            {Object.entries(choices.added).map(([value, name]) => <option key={value} value={value}>{name}</option>)}
                        </select>
                    </Row>
                )}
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
            {github && <GitHubCard github={github} />}
        </>
    );
}

type Icon = { name: string; timezone: string; preview: string; chosen: boolean; color: string; smallest: number; media: number | null };

type LibraryValues = { monthly: string; yearly: string; first_yearly: string; intro: string; currency: string; paypal: boolean };

function LibraryTab({ library }: { library: LibraryValues }) {
    const form = useForm({ monthly: library.monthly, yearly: library.yearly, first_yearly: library.first_yearly, intro: library.intro });
    const errors = form.errors as Record<string, string>;

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/library', { preserveScroll: true }); }}>
                <p className="text-muted-foreground text-sm">{__('What a subscription to the video library costs. It is charged again each month or year until it is stopped. Leave a price empty not to offer it.')}</p>
                {!library.paypal && <p className="border-destructive text-destructive rounded-md border p-3 text-sm"><Link className="underline" href="/admin/settings?tab=payments">{__('Nobody can subscribe until the PayPal keys are under Payments.')}</Link></p>}
                <Row label={__('Price a month (:currency)', { currency: library.currency })} htmlFor="monthly" error={errors.monthly}>
                    <Input id="monthly" inputMode="decimal" value={form.data.monthly} onChange={(e) => form.setData('monthly', e.target.value.trim())} />
                </Row>
                <Row label={__('Price a year (:currency)', { currency: library.currency })} htmlFor="yearly" error={errors.yearly}>
                    <Input id="yearly" inputMode="decimal" value={form.data.yearly} onChange={(e) => form.setData('yearly', e.target.value.trim())} />
                </Row>
                <Row label={__('Price for the first year, if different (:currency)', { currency: library.currency })} htmlFor="first_yearly" error={errors.first_yearly}>
                    <Input id="first_yearly" inputMode="decimal" value={form.data.first_yearly} onChange={(e) => form.setData('first_yearly', e.target.value.trim())} />
                </Row>
                <Row label={__('Words shown with the prices')} htmlFor="intro" error={errors.intro}>
                    <textarea id="intro" className={boxed} rows={3} maxLength={1000} value={form.data.intro} onChange={(e) => form.setData('intro', e.target.value)} />
                </Row>
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

type Community = { comments: boolean; guests: boolean; directory: boolean };
type SermonValues = {
    name: string; speaker: string; passage: string; series: string; service: string; path: string; passage_on: boolean; service_on: boolean; podcast_about: string; podcast_image: string;
    defaults: Record<'name' | 'speaker' | 'passage' | 'series' | 'service', string>; address: string;
};

type AcademyValues = {
    on: boolean; scale: string; pass: number; by: string; rate: string; fee: string; parts: string; remind: string; hold: boolean;
    programs: { id: number; title: string; by: string; rate: string }[];
};

function AcademyTab({ academy }: { academy: AcademyValues }) {
    const form = useForm({
        on: academy.on, scale: academy.scale, pass: String(academy.pass), by: academy.by, rate: academy.rate, fee: academy.fee,
        parts: academy.parts, remind: academy.remind, hold: academy.hold, programs: academy.programs,
    });
    const setProgram = (id: number, change: Partial<AcademyValues['programs'][number]>) =>
        form.setData('programs', form.data.programs.map((one) => (one.id === id ? { ...one, ...change } : one)));
    const charged = (id: string, value: string, onChange: (value: string) => void, none: string) => (
        <select id={id} aria-label={__('How tuition is charged')} className={boxed + ' max-w-56'} value={value} onChange={(e) => onChange(e.target.value)}>
            <option value="">{none}</option>
            <option value="credit">{__('For each credit')}</option>
            <option value="term">{__('One price for each term')}</option>
        </select>
    );

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/academy', { preserveScroll: true }); }}>
                <p className="text-muted-foreground text-sm">{__('For a site that runs a school: terms, classes, registration and attendance. It adds an Academy group to the menu, and students register at /academy.')}</p>
                <Toggle label={__('Use the academy')} help={__('Off hides it. Nothing already entered is lost.')} checked={form.data.on} onChange={(on) => form.setData('on', on)} />
                <Row label={__('Letter grades')} htmlFor="scale" help={__('One on each line: letter, lowest percent, grade points.')} error={form.errors.scale}>
                    <textarea id="scale" rows={6} className={boxed + ' h-auto font-mono'} value={form.data.scale} onChange={(e) => form.setData('scale', e.target.value)} />
                </Row>
                <Row label={__('Percent needed to pass')} htmlFor="pass" help={__('For classes graded pass or fail.')} error={form.errors.pass}>
                    <Input id="pass" type="number" min={0} max={100} step="any" className="max-w-32" value={form.data.pass} onChange={(e) => form.setData('pass', e.target.value)} />
                </Row>
                <h3 className="mt-2 font-semibold">{__('Tuition')}</h3>
                <Row label={__('How tuition is charged')} htmlFor="by" error={form.errors.by}>
                    {charged('by', form.data.by, (by) => form.setData('by', by), __('No tuition is charged'))}
                </Row>
                <Row label={__('Tuition rate')} htmlFor="rate" help={__('The price of one credit, or of one term.')} error={form.errors.rate}>
                    <Input id="rate" type="number" min={0} step="any" className="max-w-32" value={form.data.rate} onChange={(e) => form.setData('rate', e.target.value)} />
                </Row>
                <Row label={__('Fee each term')} htmlFor="fee" help={__('Charged once a term to everyone registered. Leave empty for none.')} error={form.errors.fee}>
                    <Input id="fee" type="number" min={0} step="any" className="max-w-32" value={form.data.fee} onChange={(e) => form.setData('fee', e.target.value)} />
                </Row>
                {form.data.programs.length > 0 && (
                    <Row label={__('Programs charged differently')} htmlFor="by" help={__('A student in one of these pays its rate instead.')}>
                        <div className="grid gap-2">
                            {form.data.programs.map((one) => (
                                <div key={one.id} className="flex flex-wrap items-center gap-2">
                                    <span className="min-w-40 flex-1 text-sm">{one.title}</span>
                                    {charged(`by-${one.id}`, one.by, (by) => setProgram(one.id, { by }), __('As above'))}
                                    {one.by && <Input aria-label={__('Tuition rate')} type="number" min={0} step="any" className="max-w-32" value={one.rate} onChange={(e) => setProgram(one.id, { rate: e.target.value })} />}
                                </div>
                            ))}
                        </div>
                    </Row>
                )}
                <Row label={__('Set payments')} htmlFor="parts" help={__('The number of monthly payments a student may choose, taken by PayPal. Leave empty to have it paid at once.')} error={form.errors.parts}>
                    <Input id="parts" type="number" min={0} max={36} className="max-w-32" value={form.data.parts} onChange={(e) => form.setData('parts', e.target.value)} />
                </Row>
                <Row label={__('Remind those who owe every')} htmlFor="remind" help={__('Days between reminders by email and app. 0 sends none.')} error={form.errors.remind}>
                    <Input id="remind" type="number" min={0} max={365} className="max-w-32" value={form.data.remind} onChange={(e) => form.setData('remind', e.target.value)} />
                </Row>
                <Toggle label={__('Hold while money is owed')} help={__('A student who owes cannot register for another term or print a transcript.')} checked={form.data.hold} onChange={(hold) => form.setData('hold', hold)} />
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

function CommunityTab({ community }: { community: Community }) {
    const form = useForm(community);

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/community', { preserveScroll: true }); }}>
                <Toggle label={__('Comments under posts')} help={__('Nothing shows until someone on staff approves it.')} checked={form.data.comments} onChange={(on) => form.setData('comments', on)} />
                {form.data.comments && <Toggle label={__('People without an account may comment')} checked={form.data.guests} onChange={(on) => form.setData('guests', on)} />}
                <Toggle label={__('Member directory')} help={__('At /member-directory, for signed-in people. Each person chooses under My account whether to be listed.')} checked={form.data.directory} onChange={(on) => form.setData('directory', on)} />
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

function SermonsTab({ sermons }: { sermons: SermonValues }) {
    const form = useForm({
        name: sermons.name, speaker: sermons.speaker, passage: sermons.passage, series: sermons.series, service: sermons.service,
        path: sermons.path, passage_on: sermons.passage_on, service_on: sermons.service_on,
        podcast_about: sermons.podcast_about, podcast_image: sermons.podcast_image,
    });
    const errors = form.errors as Record<string, string>;

    const word = (name: 'name' | 'speaker' | 'passage' | 'series' | 'service', label: string, help?: string) => (
        <Row label={label} htmlFor={name} help={help} error={errors[name]}>
            <Input id={name} maxLength={60} placeholder={sermons.defaults[name]} value={form.data[name]} onChange={(e) => form.setData(name, e.target.value)} />
        </Row>
    );

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/sermons', { preserveScroll: true }); }}>
                <p className="text-muted-foreground text-sm">{__('Call this section what your site calls it, such as episodes or talks. Leave a name empty to keep the usual one.')}</p>
                {word('name', __('Name of the section'))}
                <Row label={__('Web address')} htmlFor="path" help={sermons.address + '/' + (form.data.path || 'sermons')} error={errors.path}>
                    <Input id="path" maxLength={60} value={form.data.path} onChange={(e) => form.setData('path', e.target.value)} />
                </Row>
                {word('speaker', __('Name of the speaker field'), __('Such as Host or Presenter.'))}
                {word('series', __('Name of the series field'))}
                <Toggle label={__('Use a Bible passage')} help={__('Off hides the passage and the filter by Bible book.')} checked={form.data.passage_on} onChange={(on) => form.setData('passage_on', on)} />
                {form.data.passage_on && word('passage', __('Name of the passage field'))}
                <Toggle label={__('Use a service')} help={__('Off hides the service and its filter.')} checked={form.data.service_on} onChange={(on) => form.setData('service_on', on)} />
                {form.data.service_on && word('service', __('Name of the service field'))}
                <Row label={__('What the podcast is about')} htmlFor="podcast_about" help={__('Shown in podcast apps. The address to give them is the section’s, followed by /feed.')} error={errors.podcast_about}>
                    <textarea id="podcast_about" className={boxed} rows={2} maxLength={1000} value={form.data.podcast_about} onChange={(e) => form.setData('podcast_about', e.target.value)} />
                </Row>
                <Row label={__('Podcast picture address')} htmlFor="podcast_image" help={__('A square picture of at least 1400 × 1400. Copy its address from Media.')} error={errors.podcast_image}>
                    <Input id="podcast_image" maxLength={500} value={form.data.podcast_image} onChange={(e) => form.setData('podcast_image', e.target.value)} />
                </Row>
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

function CertificatesTab({ certificate }: { certificate: CertificateWords }) {
    const form = useForm({
        organization: certificate.organization, heading: certificate.heading, statement: certificate.statement, signer: certificate.signer,
        signer_title: certificate.signer_title, logo: certificate.logo?.id ?? null, signature: certificate.signature?.id ?? null,
    });
    const [pictures, setPictures] = useState({ logo: certificate.logo?.thumb_url ?? null, signature: certificate.signature?.thumb_url ?? null });
    const [picking, setPicking] = useState<'logo' | 'signature' | null>(null);
    const errors = form.errors as Record<string, string>;
    const words = [
        ['organization', __('Name of your organization'), certificate.defaults.organization],
        ['heading', __('Heading'), certificate.defaults.heading],
        ['statement', __('Words between the name and the course'), certificate.defaults.statement],
        ['signer', __('Who signs it'), ''],
        ['signer_title', __('Their title'), ''],
    ] as const;

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/certificate', { preserveScroll: true }); }}>
                <p className="text-muted-foreground text-sm">{__('What every certificate says. Leave a box empty to use the words shown in it. Turn certificates on in each course or program.')}</p>
                {words.map(([key, label, usual]) => (
                    <Row key={key} label={label} htmlFor={`certificate-${key}`} error={errors[key]}>
                        <Input id={`certificate-${key}`} placeholder={usual} value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} />
                    </Row>
                ))}
                {([['logo', __('Logo')], ['signature', __('Picture of the signature')]] as const).map(([key, label]) => (
                    <Row key={key} label={label} error={errors[key]}>
                        <div className="flex items-center gap-3">
                            {pictures[key] && <img src={pictures[key]} alt="" className="size-20 rounded-md border object-contain" />}
                            <Button type="button" variant="outline" onClick={() => setPicking(key)}>{__('Choose image')}</Button>
                            {form.data[key] && <Button type="button" variant="ghost" onClick={() => { form.setData(key, null); setPictures({ ...pictures, [key]: null }); }}>{__('Remove')}</Button>}
                        </div>
                    </Row>
                ))}
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
            {picking && <MediaPicker onClose={() => setPicking(null)} onPick={(file) => { form.setData(picking, file.id); setPictures({ ...pictures, [picking]: file.thumb_url }); setPicking(null); }} />}
        </Card>
    );
}

function IconTab({ icon }: { icon: Icon }) {
    const form = useForm<{ media: number | null; color: string }>({ media: icon.media, color: icon.color });
    const [picked, setPicked] = useState<Media | null>(null);
    const [picking, setPicking] = useState(false);
    const [removing, setRemoving] = useState(false);
    const [making, setMaking] = useState(false);
    const use = (file: Media) => { setPicked(file); form.setData('media', file.id); setPicking(false); setMaking(false); };
    const named = useForm({ name: icon.name, timezone: icon.timezone });

    return (
        <Card>
            <LeaveGuard dirty={named.isDirty || form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); named.post('/admin/settings/name', { preserveScroll: true }); }}>
                <Row label={__('Site name')} htmlFor="site-name" help={__('Shown on the browser tab, in emails and where the site is installed as an app.')} error={named.errors.name}>
                    <Input id="site-name" required maxLength={100} value={named.data.name} onChange={(e) => named.setData('name', e.target.value)} />
                </Row>
                <Row label={__('Time zone')} htmlFor="site-zone" help={__('Term dates, last days of discount codes and class registers go by the day here.')} error={named.errors.timezone}>
                    <Input id="site-zone" list="site-zones" value={named.data.timezone} onChange={(e) => named.setData('timezone', e.target.value)} />
                    <datalist id="site-zones">{Intl.supportedValuesOf('timeZone').map((zone) => <option key={zone} value={zone} />)}</datalist>
                </Row>
                <div><Button type="submit" disabled={named.processing || !named.isDirty}>{__('Save')}</Button></div>
            </form>
            <p className="text-sm">{__('Shown on the home screen where the site is installed as an app, on the browser tab and on notifications.')}</p>
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/icon', { preserveScroll: true, onSuccess: () => setPicked(null) }); }}>
                <Row label={__('Picture')} help={__('Square works best, at least :size pixels on each side.', { size: icon.smallest })} error={form.errors.media}>
                    <div className="flex flex-wrap items-center gap-3">
                        <img src={picked?.thumb_url ?? icon.preview} alt="" className="size-20 rounded-xl border object-contain" />
                        <Button type="button" variant="outline" onClick={() => setPicking(true)}>{__('Choose image')}</Button>
                        <Button type="button" variant="outline" onClick={() => setMaking(true)}>{__('Make with AI')}</Button>
                    </div>
                </Row>
                <Row label={__('Background colour')} htmlFor="icon-color" help={__('Fills the space around the picture where a phone needs a full square.')} error={form.errors.color}>
                    <input id="icon-color" type="color" className="h-9 w-16 cursor-pointer rounded border" value={form.data.color} onChange={(e) => form.setData('color', e.target.value)} />
                </Row>
                <div className="flex gap-2">
                    <Button type="submit" disabled={form.processing || !form.data.media || (icon.chosen && form.data.media === icon.media && form.data.color === icon.color)}>{__('Save')}</Button>
                    {icon.chosen && <Button type="button" variant="ghost" onClick={() => setRemoving(true)}>{__('Use the built-in icon')}</Button>}
                </div>
            </form>
            <p className="text-muted-foreground text-sm">{__('Where the app is already installed, the icon can take a day to change. On an iPhone or iPad, remove it and install it again.')}</p>
            {picking && <MediaPicker onClose={() => setPicking(false)} onPick={use} />}
            {making && <PictureMaker icon onClose={() => setMaking(false)} onKept={use} />}
            <Confirm open={removing} title={__('Use the built-in icon')} question={__('Your icon is no longer used. The picture stays in Media.')}
                onClose={() => setRemoving(false)} onYes={() => router.delete('/admin/settings/icon', { preserveScroll: true })} />
        </Card>
    );
}

function CookieCard({ cookies }: { cookies: { on: boolean; text: string; link: string } }) {
    const form = useForm(cookies);
    const errors = form.errors as Record<string, string>;

    return (
        <Card>
            <h3 className="font-semibold">{__('Cookie notice')}</h3>
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/cookies', { preserveScroll: true }); }}>
                <LeaveGuard dirty={form.isDirty} />
                <Toggle label={__('Ask visitors about cookies')} help={__('Statistics and advertising code then load only for those who agree.')} checked={form.data.on} onChange={(on) => form.setData('on', on)} />
                <Row label={__('What the notice says')} htmlFor="cookie-text" help={__('Leave empty for the usual words.')} error={errors.text}>
                    <textarea id="cookie-text" className={boxed} rows={2} maxLength={300} value={form.data.text} onChange={(e) => form.setData('text', e.target.value)} />
                </Row>
                <Row label={__('Privacy page address')} htmlFor="cookie-link" error={errors.link}>
                    <Input id="cookie-link" value={form.data.link} placeholder="/privacy" onChange={(e) => form.setData('link', e.target.value)} />
                </Row>
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
    );
}

function StatisticsTab({ statistics, copy }: { statistics: { number: string }; copy: boolean }) {
    const form = useForm({ ...statistics });

    return (
        <Card>
            <LeaveGuard dirty={form.isDirty} />
            <form className="grid gap-4" onSubmit={(e) => { e.preventDefault(); form.post('/admin/settings/statistics', { preserveScroll: true }); }}>
                <Row label={__('Google Analytics measurement number')} htmlFor="measurement" help={__('It starts with G-. Leave it empty to count nothing. Staff visits are not counted.')} error={form.errors.number}>
                    <Input id="measurement" maxLength={22} placeholder="G-XXXXXXXXXX" value={form.data.number} onChange={(e) => form.setData('number', e.target.value)} />
                </Row>
                {copy && <p className="text-sm">{__('This is a test site, so nothing is counted until it is opened.')}</p>}
                <div><Button type="submit" disabled={form.processing}>{__('Save')}</Button></div>
            </form>
        </Card>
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

function BackupTab() {
    const [password, setPassword] = useState('');
    const [busy, setBusy] = useState(false);
    const [problem, setProblem] = useState('');
    const fetchIt = async (what: 'database' | 'files') => {
        setProblem('');
        setBusy(true);

        try {
            const { url } = await api<{ url: string }>(`/admin/settings/backup/${what}`, { method: 'POST', body: JSON.stringify({ password }) });
            window.location.href = url;
        } catch (error) {
            setProblem((error as Error).message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <Card>
            <p className="text-sm">{__('Keep a copy of the site somewhere else. It holds everyone’s details, so store it safely.')}</p>
            <Row label={__('Your password')} htmlFor="backup-password">
                <Input id="backup-password" type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} />
            </Row>
            <div className="flex flex-wrap gap-2">
                <Button type="button" disabled={busy || !password} onClick={() => fetchIt('database')}>{__('Download the database')}</Button>
                <Button type="button" variant="outline" disabled={busy || !password} onClick={() => fetchIt('files')}>{__('Download pictures and files')}</Button>
            </div>
            <p className="text-muted-foreground text-xs">{__('Pictures and files can be large and take a while to start. Keep the file site.php from the site folder too, apart from these.')}</p>
            {problem && <p role="alert" className="text-destructive text-sm">{problem}</p>}
        </Card>
    );
}

export default function Settings({ community, migration, redirects, told, academy, backup, copy, sermons, library, certificate, store, stickyHeader, templates, appearance, ads, newsletter, icon, statistics, github, exposed, tab, devices, mail, languageChoices, translator, paypal, accounts, updates }: Props) {
    const tabs = [
        ['notifications', __('Notifications'), true],
        ['appearance', __('Appearance'), appearance !== null],
        ['templates', __('Templates'), templates !== null],
        ['store', __('Store'), store !== null],
        ['certificates', __('Certificates'), certificate !== null],
        ['library', __('Video library'), library !== null],
        ['sermons', sermons?.name || sermons?.defaults.name || '', sermons !== null],
        ['academy', __('Academy'), academy !== null],
        ['community', __('Community'), community !== null],
        ['ads', __('Ads'), ads !== null],
        ['newsletter', __('Newsletter'), newsletter !== null],
        ['icon', __('Name and icon'), icon !== null],
        ['statistics', __('Statistics'), statistics !== null],
        ['mail', __('Mail'), mail !== null],
        ['told', __('Who is told'), told !== null],
        ['redirects', __('Old addresses'), redirects !== null],
        ['accounts', __('Accounts'), accounts !== null],
        ['payments', __('Payments'), paypal !== null],
        ['languages', __('Languages'), languageChoices !== null],
        ['ai', __('AI'), translator !== null],
        ['migration', __('Bring a site over'), migration !== null],
        ['testsite', __('Test site'), mail !== null],
        ['updates', __('Updates'), updates !== null],
        ['backup', __('Backup'), backup],
    ] as const;
    const shown = tabs.filter(([, , allowed]) => allowed);
    const current = shown.some(([key]) => key === tab) ? tab : (shown.some(([key]) => key === 'appearance') ? 'appearance' : 'notifications');

    const groups: [string, string[]][] = [
        [__('Your site'), ['appearance', 'templates', 'icon', 'languages', 'redirects']],
        [__('What the site does'), ['ai', 'store', 'payments', 'certificates', 'academy', 'library', 'sermons', 'community', 'ads', 'newsletter', 'statistics']],
        [__('People and messages'), ['accounts', 'told', 'mail', 'notifications']],
        [__('System'), ['backup', 'migration', 'testsite', 'updates']],
    ];

    return (
        <div className="grid gap-4">
            <Head title={__('Settings')} />
            <h1 className="text-2xl font-bold">{__('Settings')}</h1>
            {exposed && <p className="border-destructive text-destructive rounded-md border p-3 text-sm">{__('This host lets anyone read the files in the site folder. Ask your host to point the site at the public folder.')}</p>}
            <select aria-label={__('Settings')} className={boxed + ' md:hidden'} value={current} onChange={(e) => router.get('/admin/settings', { tab: e.target.value })}>
                {groups.map(([name, keys]) => (
                    <optgroup key={name} label={name}>
                        {shown.filter(([key]) => keys.includes(key)).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                    </optgroup>
                ))}
            </select>
            <div className="grid items-start gap-6 md:grid-cols-[12rem_minmax(0,42rem)]">
                <nav className="hidden gap-4 md:grid">
                    {groups.map(([name, keys]) => shown.some(([key]) => keys.includes(key)) && (
                        <div key={name} className="grid gap-0.5">
                            <p className="text-muted-foreground px-2 text-xs font-semibold tracking-wide uppercase">{name}</p>
                            {shown.filter(([key]) => keys.includes(key)).map(([key, label]) => (
                                <Link key={key} href={'/admin/settings?tab=' + key} preserveScroll aria-current={current === key ? 'page' : undefined}
                                    className={'rounded-md px-2 py-1.5 text-sm ' + (current === key ? 'bg-accent text-primary font-medium' : 'hover:bg-accent')}>
                                    {label}
                                </Link>
                            ))}
                        </div>
                    ))}
                </nav>
                <div className="grid min-w-0 gap-4">
            <h2 className="text-lg font-semibold">{shown.find(([key]) => key === current)?.[1]}</h2>
            {current === 'notifications' && (
                <Card>
                    <DeviceNotifications />
                    <p className="text-sm">{__('Devices receiving your notifications: :count', { count: devices })}</p>
                    <p className="text-muted-foreground text-sm">{__('On an iPhone or iPad, install the app first; notifications work from the installed app.')}</p>
                    <div><Button variant="outline" onClick={() => router.post('/admin/settings/test-notification', {}, { preserveScroll: true })}>{__('Send me a test')}</Button></div>
                </Card>
            )}
            {current === 'appearance' && appearance && <><AppearanceTab appearance={appearance} /><ThemeShare appearance={appearance} /></>}
            {current === 'statistics' && statistics && <><StatisticsTab statistics={statistics} copy={copy} /><CookieCard cookies={statistics.cookies} /></>}
            {current === 'templates' && templates && <TemplatesTab templates={templates} stickyHeader={stickyHeader} />}
            {current === 'store' && store && <StoreTab store={store} />}
            {current === 'store' && store?.reminders && <RemindersCard reminders={store.reminders} />}
            {current === 'ads' && ads && <AdsTab ads={ads} />}
            {current === 'newsletter' && newsletter && <NewsletterTab newsletter={newsletter} />}
            {current === 'certificates' && certificate && <CertificatesTab certificate={certificate} />}
            {current === 'academy' && academy && <AcademyTab academy={academy} />}
            {current === 'library' && library && <LibraryTab library={library} />}
            {current === 'sermons' && sermons && <SermonsTab sermons={sermons} />}
            {current === 'community' && community && <CommunityTab community={community} />}
            {current === 'icon' && icon && <IconTab icon={icon} />}
            {current === 'mail' && mail && <MailTab mail={mail} />}
            {current === 'told' && told && <ToldTab told={told} />}
            {current === 'redirects' && redirects && <RedirectsTab redirects={redirects} />}
            {current === 'testsite' && mail && <CopyCard on={copy} />}
            {current === 'backup' && backup && <BackupTab />}
            {current === 'migration' && migration && <MigrationTab migration={migration} />}
            {current === 'accounts' && accounts && <AccountsTab accounts={accounts} />}
            {current === 'payments' && paypal && <PaymentsTab paypal={paypal} />}
            {current === 'languages' && languageChoices && <LanguagesTab github={github} choices={languageChoices} />}
                    {current === 'ai' && translator && <AiTab translator={translator} />}
            {current === 'updates' && updates && <UpdatesTab updates={updates} />}
                </div>
            </div>
        </div>
    );
}
