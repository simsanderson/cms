import { Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

export function pageUrl(page: number): string {
    const url = new URL(window.location.href);
    url.searchParams.set('page', String(page));

    return url.pathname + url.search;
}

export function Pager({ page, lastPage }: { page: number; lastPage: number }) {
    if (lastPage <= 1) return null;

    return (
        <div className="mt-4 flex items-center justify-end gap-3 text-sm">
            <Button asChild variant="outline" size="sm" className={page <= 1 ? 'pointer-events-none opacity-50' : ''}>
                <Link href={pageUrl(page - 1)} preserveScroll>{__('Previous')}</Link>
            </Button>
            <span className="text-muted-foreground">{page} / {lastPage}</span>
            <Button asChild variant="outline" size="sm" className={page >= lastPage ? 'pointer-events-none opacity-50' : ''}>
                <Link href={pageUrl(page + 1)} preserveScroll>{__('Next')}</Link>
            </Button>
        </div>
    );
}
