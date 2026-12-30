import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { ActionButton } from '@/components/actions';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';
import type { Action } from '@/types';

type Answer = { label: string; value: string; url: string | null };
type Props = {
    title: string; applied: string; status: string; at: string; note: string | null;
    person: { name: string; email: string; since: string };
    answers: Answer[];
    forms: { id: number; name: string; at: string; answers: Answer[] }[];
    courses: string[];
    actions: Action[];
};

function Card({ title, children }: { title: string; children: React.ReactNode }) {
    return (
        <section className="bg-card grid gap-2 rounded-xl border p-4">
            <h2 className="font-semibold">{title}</h2>
            {children}
        </section>
    );
}

function Answers({ answers }: { answers: Answer[] }) {
    return (
        <dl className="grid gap-x-4 gap-y-2 sm:grid-cols-[minmax(0,14rem)_1fr]">
            {answers.map((answer, index) => (
                <div key={index} className="contents">
                    <dt className="text-muted-foreground text-sm">{answer.label}</dt>
                    <dd className="break-words whitespace-pre-wrap">{answer.url ? <a className="underline" href={answer.url}>{answer.value}</a> : answer.value}</dd>
                </div>
            ))}
        </dl>
    );
}

export default function Application({ title, applied, status, at, note, person, answers, forms, courses, actions }: Props) {
    return (
        <div className="grid max-w-3xl gap-4">
            <Head title={title} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                {actions.map((action) => <ActionButton key={action.label} action={action} size="default" variant={action.url?.endsWith('/approve') ? 'default' : 'outline'} />)}
                <Button asChild variant="ghost"><Link href="/admin/applications">{__('All applications')}</Link></Button>
            </div>
            <p className="text-muted-foreground text-sm">{[applied, at, status].join(' · ')}</p>
            <Card title={person.name}>
                <p className="break-all"><a className="underline" href={`mailto:${person.email}`}>{person.email}</a></p>
                <p className="text-muted-foreground text-sm">{person.since}</p>
                {courses.length > 0 && <p className="text-sm">{__('Already enrolled in: :list', { list: courses.join(', ') })}</p>}
            </Card>
            {note && <Card title={__('What they wrote')}><p className="whitespace-pre-wrap">{note}</p></Card>}
            {answers.length > 0 && <Card title={__('Sign-up answers')}><Answers answers={answers} /></Card>}
            {forms.map((form) => (
                <Card key={form.id} title={`${form.name} · ${form.at}`}><Answers answers={form.answers} /></Card>
            ))}
            {!note && answers.length === 0 && forms.length === 0 && <p className="text-muted-foreground">{__('They sent nothing with this application.')}</p>}
        </div>
    );
}
