import { usePage } from '@inertiajs/react';
import { Languages } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { __ } from '@/lib/words';
import type { Shared } from '@/types';

export function LanguageMenu() {
    const { languages, locale } = usePage<Shared>().props;

    if (Object.keys(languages).length < 2) return null;

    return (
        <DropdownMenu>
            <DropdownMenuTrigger asChild>
                <Button variant="ghost" size="sm" aria-label={__('Language')}><Languages /> {languages[locale]}</Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {Object.entries(languages).map(([code, name]) => (
                    <DropdownMenuItem key={code} asChild><a href={'/language/' + code}>{name}</a></DropdownMenuItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
