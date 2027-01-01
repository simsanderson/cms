import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { ActionButton } from '@/components/actions';
import { Confirm } from '@/components/modal';
import { Pager } from '@/components/pager';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

type Entry = {
    id: number; when: string; unread: boolean; answers: { label: string; value: string; url: string | null }[];
    standing: 'no' | 'invited' | 'in' | null;
    payment: { amount: string; status: string; label: string; test: boolean; every: string | null; stoppable: boolean } | null;
};

export default function FormEntries({ code, form, group, entries, page, lastPage }: { form: { id: number; name: string }; group: string | null; entries: Entry[]; page: number; lastPage: number; code: { label: string; copy: string } }) {
    const [joining, setJoining] = useState<number | null>(null);
    const [removing, setRemoving] = useState<number | null>(null);
    const [stopping, setStopping] = useState<number | null>(null);

    return (
        <div className="grid max-w-2xl gap-4">
            <Head title={form.name} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{form.name}</h1>
                <Button asChild variant="ghost"><Link href="/admin/forms">{__('All forms')}</Link></Button>
                {entries.length > 0 && <Button asChild variant="outline"><a href={`/admin/forms/${form.id}/export`} download>{__('Download spreadsheet')}</a></Button>}
            </div>
            {entries.length === 0 && (
                <div className="grid justify-items-start gap-2">
                    <p className="text-muted-foreground">{__('Nothing here yet. What people send shows here. Put the form on a page with its code, or share the page it already has.')}</p>
                    <ActionButton action={code} />
                </div>
            )}
            {entries.map((entry) => (
                <article key={entry.id} className="bg-card grid gap-2 rounded-xl border p-4 text-sm">
                    <header className="flex items-center gap-2">
                        <span className="text-muted-foreground me-auto">{entry.when}</span>
                        {entry.unread && <Badge>{__('New')}</Badge>}
                        <Button variant="ghost" size="sm" className="text-destructive" onClick={() => setRemoving(entry.id)}>{__('Delete')}</Button>
                    </header>
                    {entry.payment && (
                        <p className="flex flex-wrap items-center gap-2">
                            <strong>{entry.payment.amount}</strong>
                            {entry.payment.every && <span>{entry.payment.every}</span>}
                            <Badge variant={entry.payment.status === 'paid' ? 'default' : 'outline'}>{entry.payment.label}</Badge>
                            {entry.payment.test && <Badge variant="secondary">{__('Test')}</Badge>}
                            {entry.payment.status !== 'paid' && (
                                <Button variant="outline" size="sm" onClick={() => router.post(`/admin/forms/${form.id}/entries/${entry.id}/payment`, {}, { preserveScroll: true })}>{__('Ask PayPal')}</Button>
                            )}
                            {entry.payment.stoppable && <Button variant="outline" size="sm" onClick={() => setStopping(entry.id)}>{__('Stop taking payments')}</Button>}
                        </p>
                    )}
                    <dl className="grid gap-2">
                        {entry.answers.map((answer, index) => (
                            <div key={index}>
                                <dt className="font-medium">{answer.label}</dt>
                                <dd className="break-words whitespace-pre-wrap">
                                    {answer.url ? <a className="underline" href={answer.url} download>{answer.value}</a> : answer.value || '—'}
                                </dd>
                            </div>
                        ))}
                    </dl>
                    {group && entry.standing && (
                        <div className="flex flex-wrap items-center gap-2">
                            {entry.standing === 'in' && <Badge>{__('In :group', { group })}</Badge>}
                            {entry.standing === 'invited' && <Badge variant="outline">{__('Invited to :group', { group })}</Badge>}
                            {entry.standing !== 'in' && (
                                <Button variant="outline" size="sm" onClick={() => setJoining(entry.id)}>
                                    {entry.standing === 'invited' ? __('Send the invitation again') : __('Approve for :group', { group })}
                                </Button>
                            )}
                        </div>
                    )}
                </article>
            ))}
            <Pager page={page} lastPage={lastPage} />
            <Confirm open={joining !== null} title={__('Add the sender to a group')} question={__('Let them into :group? Someone with no account is emailed an invitation.', { group: group ?? '' })}
                onClose={() => setJoining(null)} onYes={() => router.post(`/admin/forms/${form.id}/entries/${joining}/join`, {}, { preserveScroll: true })} />
            <Confirm open={stopping !== null} danger title={__('Stop taking payments')} question={__('No more will be taken. This cannot be started again from here.')}
                onClose={() => setStopping(null)} onYes={() => router.post(`/admin/forms/${form.id}/entries/${stopping}/stop`, {}, { preserveScroll: true })} />
            <Confirm open={removing !== null} danger title={__('Delete')} question={__('Delete this entry?')}
                onClose={() => setRemoving(null)} onYes={() => router.delete(`/admin/forms/${form.id}/entries/${removing}`, { preserveScroll: true })} />
        </div>
    );
}
