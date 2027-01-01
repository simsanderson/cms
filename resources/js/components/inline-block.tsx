import { registerOverlayPortal } from '@puckeditor/core';
import { Bold, Heading2, Heading3, Image as ImageIcon, Italic, Link2, List, ListOrdered, Underline } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { MediaPicker } from '@/components/media-picker';
import { Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { LinkInput } from '@/components/link-input';
import { plainTags } from '@/lib/paste';
import { __ } from '@/lib/words';

// Lives inside the preview, which is a page of its own with the site's styles, not ours.
export const inlineStyles = `
.builder-block { pointer-events: none; }
.builder-block [data-edit] { pointer-events: auto; cursor: text; min-width: 2ch; outline-offset: 3px; }
.builder-block [data-edit]:hover { outline: 1px dashed currentColor; }
.builder-block [data-edit]:focus { outline: 2px solid currentColor; }
.builder-block [data-edit]:empty::before { content: attr(data-label); opacity: .5; }
.builder-block:not(.selected) [data-edit]:empty { display: none; }
.builder-tools { position: sticky; top: 4px; z-index: 5; display: flex; flex-wrap: wrap; gap: 2px; width: max-content; max-width: 100%; margin: 0 auto 4px; padding: 3px; border: 1px solid var(--color-line); border-radius: 8px; background: Canvas; color: CanvasText; pointer-events: auto; }
.builder-tools button { display: grid; place-items: center; width: 30px; height: 30px; border: 0; border-radius: 5px; background: none; color: inherit; cursor: pointer; }
.builder-block [data-picture] { pointer-events: auto; cursor: pointer; }
.builder-block [data-picture]:hover { outline: 3px dashed var(--color-accent); outline-offset: -3px; }
.builder-tools button:hover { background: color-mix(in srgb, currentColor 12%, transparent); }
`;

type Props = {
    html: string | null; label: string; selected: boolean;
    onSelect: () => void; onWrite: (path: string, value: string) => void;
};

/** What is in one marked place, as it should be kept. */
function read(el: HTMLElement): string {
    if (el.dataset.rich !== undefined) return el.textContent?.trim() || el.querySelector('img, hr') ? el.innerHTML : '';

    return el.innerText.replace(/\n$/, '');
}

export function InlineBlock({ html, label, selected, onSelect, onWrite }: Props) {
    const box = useRef<HTMLDivElement>(null);
    const [rich, setRich] = useState<HTMLElement | null>(null);
    const [link, setLink] = useState<{ url: string; range: Range; in: HTMLElement } | null>(null);
    const [left, setLeft] = useState(0);
    const [empty, setEmpty] = useState(false);
    // Where the picture being changed is kept, and the first one this block has.
    const [picking, setPicking] = useState<string | null>(null);
    const [picture, setPicture] = useState<string | null>(null);
    // The newest handlers, for listeners that stay on the same element.
    const does = useRef({ onSelect, onWrite });
    const off = useRef<(() => void)[]>([]);
    does.current = { onSelect, onWrite };

    useEffect(() => {
        const holder = box.current;
        // While someone is typing here, what the server sends back would move their cursor.
        if (!holder || html === null || holder.contains(holder.ownerDocument.activeElement)) return;

        off.current.splice(0).forEach((release) => release());
        holder.innerHTML = html;
        setEmpty(!holder.textContent?.trim() && !holder.querySelector('img, iframe, hr, form, svg, input, button'));

        setPicture(holder.querySelector<HTMLElement>('[data-picture]')?.dataset.picture ?? null);
        holder.querySelectorAll<HTMLElement>('[data-picture]').forEach((el) => {
            const release = registerOverlayPortal(el, { disableDrag: true });
            el.onclick = (e) => { e.preventDefault(); e.stopPropagation(); does.current.onSelect(); setPicking(el.dataset.picture!); };

            if (release) off.current.push(release);
        });

        holder.querySelectorAll<HTMLElement>('[data-edit]').forEach((el) => {
            const isRich = el.dataset.rich !== undefined;
            el.contentEditable = isRich ? 'true' : 'plaintext-only';
            const release = registerOverlayPortal(el, { disableDrag: true });

            el.onclick = (e) => { e.preventDefault(); e.stopPropagation(); does.current.onSelect(); };
            el.oninput = () => does.current.onWrite(el.dataset.edit!, read(el));
            el.onkeydown = (e) => {
                e.stopPropagation();
                if (e.key === 'Escape') el.blur();
                if (e.key === 'Enter' && !isRich && !el.classList.contains('lines')) e.preventDefault();
                // A space on a question would close it rather than type.
                if (e.key === ' ' && el.closest('summary')) { e.preventDefault(); el.ownerDocument.execCommand('insertText', false, ' '); }
            };
            el.onkeyup = (e) => { e.stopPropagation(); e.preventDefault(); };
            // Headings, lists and links come along; another page's styling does not.
            el.onpaste = isRich ? (e) => {
                e.preventDefault();
                const html = e.clipboardData?.getData('text/html');
                if (html) el.ownerDocument.execCommand('insertHTML', false, plainTags(html));
                else el.ownerDocument.execCommand('insertText', false, e.clipboardData?.getData('text/plain') ?? '');
            } : null;
            el.onfocus = () => { if (isRich) { el.ownerDocument.execCommand('defaultParagraphSeparator', false, 'p'); setRich(el); } };
            el.onblur = (e) => {
                if (holder.parentElement?.contains(e.relatedTarget as Node)) return;
                setRich(null);
                setLeft((n) => n + 1);
            };

            if (release) off.current.push(release);
        });
    }, [html, left]);

    const run = (command: string, value?: string) => {
        if (!rich) return;
        rich.ownerDocument.execCommand(command, false, value);
        onWrite(rich.dataset.edit!, read(rich));
    };

    const askLink = () => {
        const range = rich?.ownerDocument.getSelection()?.rangeCount ? rich.ownerDocument.getSelection()!.getRangeAt(0).cloneRange() : null;
        const anchor = range?.startContainer.parentElement?.closest('a');
        if (rich && range) setLink({ url: anchor?.getAttribute('href') ?? '', range, in: rich });
    };

    const saveLink = (event: React.FormEvent) => {
        event.preventDefault();
        event.stopPropagation();
        if (!link) return;

        const doc = link.in.ownerDocument;
        link.in.focus();
        doc.getSelection()?.removeAllRanges();
        doc.getSelection()?.addRange(link.range);
        doc.execCommand(link.url ? 'createLink' : 'unlink', false, link.url);
        onWrite(link.in.dataset.edit!, read(link.in));
        setLink(null);
    };

    const tools: [string, React.ComponentType<{ size?: number }>, () => void][] = [
        [__('Bold'), Bold, () => run('bold')],
        [__('Italic'), Italic, () => run('italic')],
        [__('Underline'), Underline, () => run('underline')],
        [__('Heading'), Heading2, () => run('formatBlock', 'h2')],
        [__('Subheading'), Heading3, () => run('formatBlock', 'h3')],
        [__('Bulleted list'), List, () => run('insertUnorderedList')],
        [__('Numbered list'), ListOrdered, () => run('insertOrderedList')],
        [__('Link'), Link2, askLink],
    ];

    return (
        <div>
            {rich && (
                <div className="builder-tools" ref={(el) => { registerOverlayPortal(el, { disableDrag: true }); }} onMouseDown={(e) => e.preventDefault()} onClick={(e) => e.stopPropagation()}>
                    {tools.map(([name, Icon, action]) => <button key={name} type="button" title={name} aria-label={name} onClick={action}><Icon size={16} /></button>)}
                </div>
            )}
            {/* For a picture that words or other blocks lie over. */}
            {selected && picture && !rich && (
                <div className="builder-tools" ref={(el) => { registerOverlayPortal(el, { disableDrag: true }); }} onClick={(e) => e.stopPropagation()}>
                    <button type="button" title={__('Change picture')} aria-label={__('Change picture')} onClick={() => setPicking(picture)}><ImageIcon size={16} /></button>
                </div>
            )}
            {picking && <MediaPicker onClose={() => setPicking(null)} onPick={(file) => { onWrite(picking, file.url); setPicking(null); }} />}
            {/* Until it has something to show, its name keeps a place that can be clicked. */}
            {(!html || (empty && !selected)) && <div className="builder-empty">{label}</div>}
            <div ref={box} className={`builder-block ${selected ? 'selected' : ''}`} style={!html || (empty && !selected) ? { display: 'none' } : undefined} />
            {link && (
                <Modal open onClose={() => setLink(null)} title={__('Link')}>
                    <form onSubmit={saveLink} className="grid gap-4">
                        <LinkInput value={link.url} autoFocus aria-label={__('Address')} onChange={(url) => setLink({ ...link, url })} />
                        <p className="text-muted-foreground text-xs">{__('Leave empty to remove the link.')}</p>
                        <div className="flex justify-end"><Button type="submit">{__('Save')}</Button></div>
                    </form>
                </Modal>
            )}
        </div>
    );
}
