import { Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

type Props = {
    back: string; donations: string | null;
    person: { name: string; email: string; facts: [string, string][] };
    parts: { label: string; rows: { text: string; note: string; url: string | null }[] }[];
};

export default function Person({ back, donations, person, parts }: Props) {
    return (
        <div className="grid gap-6">
            <Head title={person.name} />
            <div className="flex flex-wrap items-center gap-2">
                <div className="me-auto min-w-0">
                    <h1 className="text-2xl font-bold break-words">{person.name}</h1>
                    <a className="text-primary break-all underline" href={`mailto:${person.email}`}>{person.email}</a>
                </div>
                {donations && <Button asChild variant="outline"><a href={donations} target="_blank" rel="noreferrer">{__('Donations this year')}</a></Button>}
                <Button asChild variant="outline"><Link href={back}>{__('Back to Users')}</Link></Button>
            </div>
            <dl className="bg-card flex flex-wrap gap-x-8 gap-y-2 rounded-xl border p-4">
                {person.facts.map(([label, value]) => (
                    <div key={label + value}><dt className="text-muted-foreground text-xs">{label}</dt><dd className="font-medium">{value}</dd></div>
                ))}
            </dl>
            <div className="grid items-start gap-4 lg:grid-cols-2">
                {parts.map((part) => (
                    <section key={part.label} className="bg-card grid gap-1 rounded-xl border p-4">
                        <h2 className="text-lg font-semibold">{part.label}</h2>
                        {part.rows.length === 0 ? <p className="text-muted-foreground text-sm">{__('Nothing yet.')}</p> : (
                            <ul className="divide-y">
                                {part.rows.map((row, index) => (
                                    <li key={index} className="flex flex-wrap justify-between gap-2 py-2 text-sm">
                                        {row.url ? <Link href={row.url} className="text-primary font-medium underline">{row.text}</Link> : <span className="font-medium">{row.text}</span>}
                                        <span className="text-muted-foreground">{row.note}</span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                ))}
            </div>
        </div>
    );
}
