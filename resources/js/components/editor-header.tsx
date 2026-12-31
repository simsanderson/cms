import { Link, usePage } from '@inertiajs/react';
import { OthersEditing } from '@/components/others-editing';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

/** What the pressed button asks: true to publish, false to unpublish, nothing to keep it as ticked. */
export function publishing(event: React.FormEvent): boolean | undefined {
    const asked = (event.nativeEvent as SubmitEvent).submitter?.dataset.publish;

    return asked === undefined ? undefined : asked === 'yes';
}

/** The bar that stays at the top of every editor: title, the way back, history, view and save. */
export function EditorHeader({ title, kicker, back, history, view, published, scheduled, saving, save = true, children }: {
    title: string;
    kicker?: string;
    back: { href: string; label: string };
    history?: string | null;
    view?: string | null;
    /** As saved. Leave out where the screen has no publish buttons. */
    published?: boolean;
    scheduled?: boolean;
    saving: boolean;
    save?: boolean;
    children?: React.ReactNode;
}) {
    const publishes = published !== undefined && save;
    const at = usePage().url;

    return (
        <div className="bg-background sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-2 border-b px-1 py-2">
            <div className="me-auto min-w-0">
                {kicker && <p className="text-muted-foreground text-sm">{kicker}</p>}
                <div className="flex flex-wrap items-center gap-2">
                    <h1 className="text-2xl font-bold">{title}</h1>
                    {publishes && <Badge variant={published ? 'default' : 'outline'}>{published ? (scheduled ? __('Scheduled') : __('Published')) : __('Draft')}</Badge>}
                </div>
            </div>
            <Button asChild variant="ghost"><Link href={back.href}>{back.label}</Link></Button>
            {history && <Button asChild variant="ghost"><Link href={history}>{__('History')}</Link></Button>}
            {children}
            {view && <Button asChild variant="outline"><a href={view} target="_blank" rel="noopener">{__('View')}</a></Button>}
            {/* Save comes first, so the Enter key saves and never publishes. */}
            {save && <Button type="submit" variant={publishes && !published ? 'outline' : 'default'} disabled={saving}>{__('Save')}</Button>}
            {publishes && (published
                ? <Button type="submit" data-publish="no" variant="ghost" disabled={saving}>{__('Unpublish')}</Button>
                : <Button type="submit" data-publish="yes" disabled={saving}>{__('Publish')}</Button>)}
            <OthersEditing at={at} />
        </div>
    );
}
