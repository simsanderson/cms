import Image from '@tiptap/extension-image';
import { EditorContent, useEditor, useEditorState } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { Bold, Heading2, Heading3, ImagePlus, Inbox, Italic, Link2, List, ListOrdered, Quote, Redo2, Underline, Undo2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { MediaPicker } from '@/components/media-picker';
import { Modal } from '@/components/modal';
import { Button } from '@/components/ui/button';
import { LinkInput } from '@/components/link-input';
import { tidyPaste } from '@/lib/paste';
import { __ } from '@/lib/words';

type Choice = { name: string; slug: string };

export function RichText({ value, onChange, forms = [], images = true }: { value: string; onChange: (html: string) => void; forms?: Choice[]; images?: boolean }) {
    const [adding, setAdding] = useState(false);
    const [picking, setPicking] = useState(false);
    const [link, setLink] = useState<string | null>(null);

    const editor = useEditor({
        extensions: [StarterKit.configure({ link: { openOnClick: false } }), Image],
        content: value,
        editorProps: { attributes: { class: 'rich min-h-64 px-3 py-2 outline-none', 'aria-label': __('Body') }, transformPastedHTML: tidyPaste },
        onUpdate: ({ editor }) => onChange(editor.isEmpty ? '' : editor.getHTML()),
    });

    // Follow what was typed elsewhere, such as straight onto the page in the builder.
    useEffect(() => {
        if (editor && !editor.isFocused && value !== (editor.isEmpty ? '' : editor.getHTML())) editor.commands.setContent(value, { emitUpdate: false });
    }, [value]);

    const on = useEditorState({
        editor,
        selector: ({ editor }) => ({
            bold: editor.isActive('bold'), italic: editor.isActive('italic'), underline: editor.isActive('underline'),
            h2: editor.isActive('heading', { level: 2 }), h3: editor.isActive('heading', { level: 3 }),
            bullet: editor.isActive('bulletList'), ordered: editor.isActive('orderedList'),
            quote: editor.isActive('blockquote'), link: editor.isActive('link'),
        }),
    });

    const run = () => editor.chain().focus();
    const tools: [string, React.ComponentType, () => void, boolean?][] = [
        [__('Bold'), Bold, () => run().toggleBold().run(), on.bold],
        [__('Italic'), Italic, () => run().toggleItalic().run(), on.italic],
        [__('Underline'), Underline, () => run().toggleUnderline().run(), on.underline],
        [__('Heading'), Heading2, () => run().toggleHeading({ level: 2 }).run(), on.h2],
        [__('Subheading'), Heading3, () => run().toggleHeading({ level: 3 }).run(), on.h3],
        [__('Bulleted list'), List, () => run().toggleBulletList().run(), on.bullet],
        [__('Numbered list'), ListOrdered, () => run().toggleOrderedList().run(), on.ordered],
        [__('Quote'), Quote, () => run().toggleBlockquote().run(), on.quote],
        [__('Link'), Link2, () => setLink(editor.getAttributes('link').href ?? ''), on.link],
        ...(images ? [[__('Image from the library'), ImagePlus, () => setPicking(true)] as [string, React.ComponentType, () => void]] : []),
        ...(forms.length ? [[__('Add a form'), Inbox, () => setAdding(true)] as [string, React.ComponentType, () => void]] : []),
        [__('Undo'), Undo2, () => run().undo().run()],
        [__('Redo'), Redo2, () => run().redo().run()],
    ];

    const saveLink = (event: React.FormEvent) => {
        event.preventDefault();
        event.stopPropagation();
        if (link) run().extendMarkRange('link').setLink({ href: link }).run();
        else run().extendMarkRange('link').unsetLink().run();
        setLink(null);
    };

    return (
        <div className="border-input rounded-md border">
            <div className="flex flex-wrap gap-0.5 border-b p-1">
                {tools.map(([label, Icon, action, active]) => (
                    <Button key={label} type="button" variant={active ? 'secondary' : 'ghost'} size="icon" className="size-8"
                        title={label} aria-label={label} aria-pressed={active} onClick={action}><Icon /></Button>
                ))}
            </div>
            <EditorContent editor={editor} />
            {picking && <MediaPicker onClose={() => setPicking(false)} onPick={(file) => { run().setImage({ src: file.url, alt: file.alt ?? '' }).run(); setPicking(false); }} />}
            {adding && (
                <Modal open onClose={() => setAdding(false)} title={__('Add a form')}>
                    <div className="grid gap-2">
                        {forms.map((form) => (
                            // The code goes on a line of its own, where the site puts the form.
                            <Button key={form.slug} type="button" variant="outline" onClick={() => {
                                run().insertContent({ type: 'paragraph', content: [{ type: 'text', text: `[form:${form.slug}]` }] }).run();
                                setAdding(false);
                            }}>{form.name}</Button>
                        ))}
                    </div>
                </Modal>
            )}
            {link !== null && (
                <Modal open onClose={() => setLink(null)} title={__('Link')}>
                    <form onSubmit={saveLink} className="grid gap-4">
                        <LinkInput value={link} autoFocus aria-label={__('Address')} onChange={setLink} />
                        <p className="text-muted-foreground text-xs">{__('Leave empty to remove the link.')}</p>
                        <div className="flex justify-end"><Button type="submit">{__('Save')}</Button></div>
                    </form>
                </Modal>
            )}
        </div>
    );
}
