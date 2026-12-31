import { useState } from 'react';
import { boxed, Row } from '@/components/field';
import { Confirm } from '@/components/modal';
import { RichText } from '@/components/rich-text';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { api } from '@/lib/api';
import { __ } from '@/lib/words';

export type Words = { title: string; excerpt: string; body: string };

/** The buttons that pick which language is being written. */
export function LanguageTabs({ languages, value, onChange }: { languages: Record<string, string>; value: string; onChange: (code: string) => void }) {
    if (!Object.keys(languages).length) return null;

    return (
        <div className="flex flex-wrap gap-1" role="group" aria-label={__('Language')}>
            {[['en', __('Original')], ...Object.entries(languages)].map(([code, name]) => (
                <Button key={code} type="button" size="sm" variant={value === code ? 'default' : 'outline'} aria-pressed={value === code} onClick={() => onChange(code)}>{name}</Button>
            ))}
        </div>
    );
}

/** A title, perhaps a summary, and the writing, in one other language. */
export function Translated({ language, words, original, summary, machine, errors, onChange, label }: {
    /** What the writing is called on this screen. */
    label?: string;
    language: string; words: Words; original: { title: string; excerpt?: string; body: string }; summary?: boolean; machine: boolean;
    errors: Record<string, string>; onChange: (change: Partial<Words>) => void;
}) {
    const [translating, setTranslating] = useState(false);
    const [problem, setProblem] = useState('');
    const [round, setRound] = useState(0);
    const [replacing, setReplacing] = useState(false);

    const translate = async () => {
        setTranslating(true);
        setProblem('');
        try {
            onChange(await api<Partial<Words>>('/admin/pages/translate', { method: 'POST', body: JSON.stringify({ locale: language, title: original.title, excerpt: original.excerpt ?? '', body: original.body }) }));
            setRound((n) => n + 1);
        } catch (error) {
            setProblem((error as Error).message);
        } finally {
            setTranslating(false);
        }
    };

    return (
        <>
            <p className="text-muted-foreground text-sm">{__('What you leave empty is shown as written in the original.')}</p>
            {machine && <div><Button type="button" variant="outline" onClick={() => (words.title || words.excerpt || words.body ? setReplacing(true) : translate())} disabled={translating || !original.title}>{translating ? __('Translating…') : __('Translate from the original')}</Button></div>}
            {problem && <p role="alert" className="text-destructive text-sm">{problem}</p>}
            <Row label={__('Title')} htmlFor="title-translated" error={errors[`translations.${language}.title`]}>
                <Input id="title-translated" value={words.title} placeholder={original.title} onChange={(e) => onChange({ title: e.target.value })} />
            </Row>
            {summary && (
                <Row label={__('Summary')} htmlFor="excerpt-translated" error={errors[`translations.${language}.excerpt`]}>
                    <textarea id="excerpt-translated" className={boxed} rows={2} maxLength={500} value={words.excerpt} placeholder={original.excerpt} onChange={(e) => onChange({ excerpt: e.target.value })} />
                </Row>
            )}
            <Row label={label ?? __('Description')} error={errors[`translations.${language}.body`]}>
                <RichText key={`${language}-${round}`} value={words.body} onChange={(body) => onChange({ body })} />
            </Row>
            <Confirm open={replacing} title={__('Translate from the original')} question={__('This replaces what is written for this language. Nothing is kept until you save.')}
                onClose={() => setReplacing(false)} onYes={translate} />
        </>
    );
}
