import { Head, Link, useForm } from '@inertiajs/react';
import { boxed, Row } from '@/components/field';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

type Props = {
    title: string; id: number; course: string; lesson: string | null; email: string | null;
    said: { id: number; name: string; staff: boolean; body: string; at: string }[];
};

export default function Question({ title, id, course, lesson, email, said }: Props) {
    const form = useForm({ answer: '' });

    return (
        <div className="grid max-w-3xl gap-4">
            <Head title={title} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href="/admin/questions">{__('All questions')}</Link></Button>
            </div>
            <p className="text-muted-foreground text-sm">{[course, lesson, email].filter(Boolean).join(' · ')}</p>
            <ol className="grid gap-2">
                {said.map((one) => (
                    <li key={one.id} className={`grid gap-1 rounded-md border p-3 ${one.staff ? 'bg-muted ms-6' : ''}`}>
                        <p className="text-muted-foreground text-sm">{one.name}{one.staff ? ` (${__('staff')})` : ''} · {one.at}</p>
                        <p className="whitespace-pre-wrap">{one.body}</p>
                    </li>
                ))}
            </ol>
            <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.post(`/admin/questions/${id}`, { onSuccess: () => form.reset() }); }}>
                <Row label={__('Your answer')} htmlFor="answer" error={form.errors.answer}>
                    <textarea id="answer" className={boxed} rows={6} maxLength={5000} required value={form.data.answer} onChange={(e) => form.setData('answer', e.target.value)} />
                </Row>
                <div><Button type="submit" disabled={form.processing}>{__('Send the answer')}</Button></div>
            </form>
        </div>
    );
}
