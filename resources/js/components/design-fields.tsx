import { boxed, Row } from '@/components/field';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { __ } from '@/lib/words';

export type Design = Record<string, Record<string, any>>;
export type DesignField = { group: string; key: string; label: string };

const FONTS = () => [
    ['system-ui, sans-serif', __('Plain (no serifs)')],
    ['Georgia, "Times New Roman", serif', __('Bookish (serifs)')],
    ['"Trebuchet MS", "Segoe UI", sans-serif', __('Friendly')],
    ['ui-monospace, Consolas, monospace', __('Typewriter')],
];

/** Colours people must be able to read against each other: [words, what is behind them]. */
const READ = [['text', 'background'], ['muted', 'background'], ['link', 'background'], ['on-accent', 'accent']];

/** #rgb, #rrggbb or #rrggbbaa as the #rrggbb a colour picker takes. */
const six = (hex: string) => /^#[0-9a-f]{3,4}$/i.test(hex) ? '#' + [...hex.slice(1, 4)].map((c) => c + c).join('') : hex.slice(0, 7);

const light = (hex: string) => {
    const [r, g, b] = [1, 3, 5].map((at) => parseInt(six(hex).slice(at, at + 2), 16) / 255).map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
    return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

const contrast = (one: string, other: string) => {
    const [high, low] = [light(one), light(other)].sort((a, b) => b - a);
    return (high + 0.05) / (low + 0.05);
};

export function DesignFields({ fields, inherited, value, errors, onChange }: {
    fields: DesignField[]; inherited: Design; value: Design; errors: Record<string, string>; onChange: (value: Design) => void;
}) {
    // Groups and whole layers with nothing in them are left out, so "no changes" is {}.
    const set = (group: string, key: string, next: any) => {
        const values = { ...value[group], [key]: next };
        if (next === null) delete values[key];
        const all = { ...value, [group]: values };
        if (Object.keys(values).length === 0) delete all[group];
        onChange(all);
    };
    const colour = (key: string, mode: number): string => value.color?.[key]?.[mode] || inherited.color[key][mode];
    const setColour = (key: string, mode: number, next: string) => {
        const pair = [value.color?.[key]?.[0] ?? null, value.color?.[key]?.[1] ?? null];
        pair[mode] = next || null;
        set('color', key, pair[0] || pair[1] ? pair : null);
    };
    const label = (key: string) => fields.find((field) => field.group === 'color' && field.key === key)?.label ?? key;
    const modes = [__('Light'), __('Dark')];
    const hard = [0, 1].flatMap((mode) => READ
        .filter(([words, behind]) => [words, behind].every((key) => /^#([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i.test(colour(key, mode))) && contrast(colour(words, mode), colour(behind, mode)) < 4.5)
        .map(([words, behind]) => __('“:words” on “:behind” is hard to read (:mode).', { words: label(words), behind: label(behind), mode: modes[mode] })));

    return (
        <div className="grid gap-4">
            <fieldset className="grid gap-3">
                <legend className="mb-2 text-sm font-medium">{__('Colours')}</legend>
                {fields.filter((field) => field.group === 'color').map((field) => (
                    <div key={field.key} className="grid gap-1">
                        <div className="flex flex-wrap items-center gap-x-4 gap-y-1">
                            <span className="min-w-36 text-sm">{field.label}</span>
                            {modes.map((mode, i) => (
                                <span key={mode} className="flex items-center gap-1">
                                    <input type="color" className="h-8 w-10 cursor-pointer rounded border bg-transparent" aria-label={`${field.label}: ${mode}`} value={six(colour(field.key, i))} onChange={(e) => setColour(field.key, i, e.target.value)} />
                                    <Input className="w-28" aria-label={`${field.label}: ${mode}`} placeholder={inherited.color[field.key][i]} value={value.color?.[field.key]?.[i] ?? ''} onChange={(e) => setColour(field.key, i, e.target.value.trim())} />
                                    <span className="text-muted-foreground text-xs">{mode}</span>
                                </span>
                            ))}
                            {value.color?.[field.key] && <Button type="button" variant="ghost" size="sm" onClick={() => set('color', field.key, null)}>{__('Reset')}</Button>}
                        </div>
                        {errors[`design.color.${field.key}`] && <p className="text-destructive text-sm">{errors[`design.color.${field.key}`]}</p>}
                    </div>
                ))}
                {hard.map((warning) => <p key={warning} role="status" className="text-sm text-amber-700 dark:text-amber-400">{warning}</p>)}
            </fieldset>
            <div className="grid gap-3 sm:grid-cols-2">
                {fields.filter((field) => field.group !== 'color').map((field) => {
                    const name = `design.${field.group}.${field.key}`;
                    const now: string = value[field.group]?.[field.key] ?? '';

                    return (
                        <Row key={name} label={field.label} htmlFor={name} error={errors[name]}>
                            {field.group === 'font' ? (
                                <select id={name} className={boxed} value={now} onChange={(e) => set(field.group, field.key, e.target.value || null)}>
                                    <option value="">{__('As the style has it')}</option>
                                    {FONTS().map(([stack, title]) => <option key={stack} value={stack}>{title}</option>)}
                                    {now && !FONTS().some(([stack]) => stack === now) && <option value={now}>{now}</option>}
                                </select>
                            ) : (
                                <Input id={name} placeholder={inherited[field.group][field.key]} value={now} onChange={(e) => set(field.group, field.key, e.target.value.trim() || null)} />
                            )}
                        </Row>
                    );
                })}
            </div>
        </div>
    );
}
