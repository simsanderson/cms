import { ChevronDown, ChevronUp, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { boxed, Row } from '@/components/field';
import { LinkInput } from '@/components/link-input';
import { MediaPicker } from '@/components/media-picker';
import { RichText } from '@/components/rich-text';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { type BlockField, type BlockStyle, type Device, devices, newItem, styleChoices } from '@/lib/blocks';
import { Sortable } from '@/components/sortable';
import { __ } from '@/lib/words';

export type FormChoice = { name: string; slug: string };

function ImageInput({ value, onChange }: { value: string; onChange: (url: string) => void }) {
    const [picking, setPicking] = useState(false);

    return (
        <div className="flex flex-wrap items-center gap-2">
            {value && <img src={value} alt="" className="size-16 rounded-md object-cover" />}
            <Button type="button" variant="outline" size="sm" onClick={() => setPicking(true)}>{__('Choose image')}</Button>
            {value && <Button type="button" variant="ghost" size="sm" onClick={() => onChange('')}>{__('Remove')}</Button>}
            {picking && <MediaPicker onClose={() => setPicking(false)} onPick={(file) => { onChange(file.url); setPicking(false); }} />}
        </div>
    );
}

function FileInput({ id, value, onChange }: { id: string; value: string; onChange: (url: string) => void }) {
    const [picking, setPicking] = useState(false);

    return (
        <div className="flex flex-wrap items-center gap-2">
            <Input id={id} className="min-w-0 flex-1" value={value} placeholder="https://" onChange={(e) => onChange(e.target.value)} />
            <Button type="button" variant="outline" size="sm" onClick={() => setPicking(true)}>{__('Choose a file')}</Button>
            {picking && <MediaPicker any onClose={() => setPicking(false)} onPick={(file) => { onChange(file.url); setPicking(false); }} />}
        </div>
    );
}

/** A list of like things inside one block, such as the steps or the people. */
function Items({ field, value, onChange, id, forms }: { field: BlockField; value: Record<string, any>[]; onChange: (items: Record<string, any>[]) => void; id: string; forms: FormChoice[] }) {
    const move = (from: number, to: number) => {
        const next = [...value];
        next.splice(to, 0, ...next.splice(from, 1));
        onChange(next);
    };

    return (
        <fieldset className="grid gap-2">
            <legend className="mb-1.5 text-sm font-medium">{field.label}</legend>
            <Sortable ids={value.map((_, i) => String(i))} onMove={move}>
                {(i) => { const item = value[i]; return (
                <div className="grid gap-3">
                    <div className="flex items-center gap-1">
                        <span className="text-muted-foreground me-auto text-sm">{i + 1}</span>
                        <Button type="button" variant="ghost" size="icon" className="size-8" disabled={i === 0} aria-label={__('Move up')} title={__('Move up')} onClick={() => move(i, i - 1)}><ChevronUp /></Button>
                        <Button type="button" variant="ghost" size="icon" className="size-8" disabled={i === value.length - 1} aria-label={__('Move down')} title={__('Move down')} onClick={() => move(i, i + 1)}><ChevronDown /></Button>
                        <Button type="button" variant="ghost" size="icon" className="size-8" aria-label={__('Remove')} title={__('Remove')} onClick={() => onChange(value.filter((_, at) => at !== i))}><Trash2 /></Button>
                    </div>
                    <BlockFields fields={field.fields!} props={item} forms={forms} id={`${id}-${i}`}
                        onChange={(props) => onChange(value.map((one, at) => (at === i ? props : one)))} />
                </div>
                ); }}
            </Sortable>
            <div><Button type="button" variant="outline" size="sm" disabled={value.length >= 30} onClick={() => onChange([...value, newItem(field.fields!)])}><Plus />{__('Add')}</Button></div>
        </fieldset>
    );
}

export function BlockFields({ fields, props, onChange, id, forms }: {
    fields: BlockField[]; props: Record<string, any>; onChange: (props: Record<string, any>) => void; id: string; forms: FormChoice[];
}) {
    return (
        <div className="grid gap-3">
            {fields.map((field) => {
                const name = `${id}-${field.name}`;
                const value = props[field.name] ?? '';
                const set = (next: unknown) => onChange({ ...props, [field.name]: next });

                if (field.type === 'items') return <Items key={field.name} field={field} value={props[field.name] ?? []} onChange={set} id={name} forms={forms} />;

                return (
                    <Row key={field.name} label={field.label} htmlFor={name}>
                        {field.type === 'select' ? (
                            <select id={name} className={boxed} value={value} onChange={(e) => set(e.target.value)}>
                                {Object.entries(field.options!).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                            </select>
                        ) : field.type === 'form' ? (
                            <select id={name} className={boxed} value={value} onChange={(e) => set(e.target.value)}>
                                <option value="">{__('Choose a form')}</option>
                                {forms.map((form) => <option key={form.slug} value={form.slug}>{form.name}</option>)}
                            </select>
                        ) : field.type === 'textarea' ? (
                            <textarea id={name} className={boxed} rows={3} value={value} onChange={(e) => set(e.target.value)} />
                        ) : field.type === 'rich' ? (
                            <RichText forms={forms} value={value} onChange={set} />
                        ) : field.type === 'image' ? (
                            <ImageInput value={value} onChange={set} />
                        ) : field.type === 'file' ? (
                            <FileInput id={name} value={value} onChange={set} />
                        ) : (
                            field.type === 'url' ? <LinkInput id={name} value={value} onChange={set} /> : <Input id={name} value={value} onChange={(e) => set(e.target.value)} />
                        )}
                    </Row>
                );
            })}
        </div>
    );
}

/** Spacing and looks, set apart for each screen size. A smaller screen follows the larger one until told otherwise. */
export function StyleFields({ type, style, onChange, id, device: fixed }: { type: string; style: BlockStyle; onChange: (style: BlockStyle) => void; id: string; device?: Device }) {
    const [chosen, setChosen] = useState<Device>('desktop');
    const device = fixed ?? chosen;
    const set = (name: string, value: string) => {
        const next = { ...style?.[device], [name]: value };
        if (!value) delete next[name];
        onChange({ ...style, [device]: next });
    };

    return (
        <div className="grid gap-3">
            {!fixed && (
                <div className="flex flex-wrap gap-1" role="group" aria-label={__('Screen size')}>
                    {devices().map(([key, label]) => <Button key={key} type="button" size="sm" variant={device === key ? 'default' : 'outline'} aria-pressed={device === key} onClick={() => setChosen(key)}>{label}</Button>)}
                </div>
            )}
            {styleChoices(type).map((choice) => (
                <Row key={choice.name} label={choice.label} htmlFor={`${id}-${choice.name}`}>
                    <select id={`${id}-${choice.name}`} className={boxed} value={style?.[device]?.[choice.name] ?? ''} onChange={(e) => set(choice.name, e.target.value)}>
                        <option value="">{device === 'desktop' ? __('As usual') : __('Same as the larger screen')}</option>
                        {choice.options.map(([key, label]) => <option key={key} value={key}>{label}</option>)}
                    </select>
                </Row>
            ))}
        </div>
    );
}
