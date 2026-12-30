import { Head, Link, useForm } from '@inertiajs/react';
import { boxed, Row } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

type Props = {
    title: string; id: number; kind: string; course: string; instructions: string; student: { name: string; email: string }; handed: string; current: string;
    text: string | null; file: { name: string; url: string } | null;
    answers: { q: string; ok: boolean | null; given: string; right: string }[];
    record: { status: string; score: number | string; comment: string };
};

export default function Mark({ title, id, kind, course, instructions, student, handed, current, text, file, answers, record }: Props) {
    const form = useForm(record);

    return (
        <div className="grid max-w-3xl gap-4">
            <Head title={title} />
            <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
                <h1 className="me-auto text-2xl font-bold">{title}</h1>
                <Button asChild variant="ghost"><Link href="/admin/marking">{__('All grading')}</Link></Button>
            </div>
            <p className="text-muted-foreground text-sm">{student.name} ({student.email}) · {course} · {handed} · {current}</p>
            {instructions && <div className="rich bg-muted rounded-md p-3 text-sm" dangerouslySetInnerHTML={{ __html: instructions }} />}
            {text && <div className="rounded-md border p-3 whitespace-pre-wrap">{text}</div>}
            {file && <p><a className="underline" href={file.url}>{file.name}</a></p>}
            {answers.length > 0 && (
                <ol className="grid gap-2">
                    {answers.map((one, i) => (
                        <li key={i} className="grid gap-1 rounded-md border p-3">
                            <p className="font-medium">{i + 1}. {one.q}</p>
                            <p className="whitespace-pre-wrap">{one.given}</p>
                            {one.ok !== null && <p className="text-muted-foreground text-sm">{one.ok ? __('Right') : __('Wrong')} · {__('Right answer: :answer').replace(':answer', one.right)}</p>}
                        </li>
                    ))}
                </ol>
            )}
            <form className="grid gap-4" onSubmit={(event) => { event.preventDefault(); form.put(`/admin/marking/${id}`); }}>
                <Row label={__('Result')} htmlFor="status" error={form.errors.status}>
                    <select id="status" className={boxed} value={form.data.status} onChange={(e) => form.setData('status', e.target.value)}>
                        <option value="passed">{__('Passed')}</option>
                        <option value="redo">{kind === 'test' ? __('Not passed') : __('Needs more work')}</option>
                    </select>
                </Row>
                <Row label={__('Score out of 100')} htmlFor="score" help={__('Optional.')} error={form.errors.score}>
                    <Input id="score" type="number" min={0} max={100} className="max-w-32" value={form.data.score} onChange={(e) => form.setData('score', e.target.value)} />
                </Row>
                <Row label={__('Comment for the student')} htmlFor="comment" error={form.errors.comment}>
                    <textarea id="comment" className={boxed} rows={5} maxLength={5000} value={form.data.comment} onChange={(e) => form.setData('comment', e.target.value)} />
                </Row>
                <div><Button type="submit" disabled={form.processing}>{__('Save and tell the student')}</Button></div>
            </form>
        </div>
    );
}
