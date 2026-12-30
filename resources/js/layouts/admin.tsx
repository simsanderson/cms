import { Link, router, usePage } from '@inertiajs/react';
import { Sparkles, ArrowRightLeft, PenLine, Calendar, Mic, Award, Video, BadgeCheck, Building2, CircleDot, ClipboardCheck, ClipboardList, File, Globe, GraduationCap, Home, Image, Inbox, Languages, Layers, Lock, Megaphone, Menu as MenuIcon, Newspaper, Settings, User, Users, Package, Receipt, Percent } from 'lucide-react';
import { useState } from 'react';
import { CompanionButton } from '@/components/companion-button';
import { Notices } from '@/components/notice';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { LanguageMenu } from '@/layouts/languages';
import { ThemeButton } from '@/layouts/theme';
import { __, setWords } from '@/lib/words';
import type { Shared } from '@/types';

const icons = { sparkles: Sparkles, pen: PenLine, mic: Mic, calendar: Calendar, check: ClipboardCheck, layers: Layers, graduation: GraduationCap, megaphone: Megaphone, inbox: Inbox, home: Home, menu: MenuIcon, file: File, newspaper: Newspaper, image: Image, languages: Languages, users: Users, building: Building2, badge: BadgeCheck, award: Award, video: Video, globe: Globe, circles: CircleDot, package: Package, receipt: Receipt, percent: Percent, clipboard: ClipboardList, lock: Lock, settings: Settings };

function Nav({ onGo }: { onGo?: () => void }) {
    const { menu } = usePage<Shared>().props;
    const path = usePage().url.split('?')[0];

    return (
        <nav className="grid gap-4 p-3">
            {menu.map((group, index) => (
                <div key={index} className="grid gap-0.5">
                    {group.label && <p className="text-muted-foreground px-2 py-1 text-xs font-medium">{group.label}</p>}
                    {group.items.map((item) => {
                        const Icon = icons[item.icon as keyof typeof icons] ?? File;
                        const active = item.url === '/admin' ? path === '/admin' : path === item.url || path.startsWith(item.url + '/');

                        return (
                            <Link key={item.label} href={item.url} onClick={onGo} aria-current={active ? 'page' : undefined}
                                className={'flex items-center gap-2 rounded-md px-2 py-2 text-sm ' + (active ? 'bg-accent text-primary font-medium' : 'hover:bg-accent')}>
                                <Icon className="size-4 shrink-0" /> {item.label}
                            </Link>
                        );
                    })}
                </div>
            ))}
        </nav>
    );
}

export default function AdminLayout({ children }: { children: React.ReactNode }) {
    const { appName, user, sites, words, copy } = usePage<Shared>().props;
    const [open, setOpen] = useState(false);
    setWords(words);

    return (
        <div className="md:grid md:min-h-screen md:grid-cols-[15rem_1fr]">
            <aside className="bg-card hidden border-e md:block">
                <p className="text-primary border-b px-4 py-4 font-bold">{appName}</p>
                <Nav />
            </aside>
            <Sheet open={open} onOpenChange={setOpen}>
                <SheetContent side="left" className="w-64 overflow-y-auto">
                    <SheetTitle className="text-primary px-4 pt-4">{appName}</SheetTitle>
                    <SheetDescription className="sr-only">{__('Menu')}</SheetDescription>
                    <Nav onGo={() => setOpen(false)} />
                </SheetContent>
            </Sheet>
            <div className="min-w-0">
                <header className="flex items-center gap-1 border-b px-3 py-2">
                    <Button variant="ghost" size="icon" className="md:hidden" onClick={() => setOpen(true)} aria-label={__('Menu')}><MenuIcon /></Button>
                    <span className="me-auto truncate font-bold md:invisible">{appName}</span>
                    {sites.length > 0 && (
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild><Button variant="ghost" size="sm"><ArrowRightLeft /> {__('Sites')}</Button></DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                {/* Opens the other site's admin, signed in where that site allows it. */}
                                {sites.map((site) => <DropdownMenuItem key={site.url} asChild><a href={'/admin/connected-sites/' + site.id + '/open'}><Globe /> {site.name}</a></DropdownMenuItem>)}
                            </DropdownMenuContent>
                        </DropdownMenu>
                    )}
                    <LanguageMenu />
                    <ThemeButton />
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild><Button variant="ghost" size="icon" aria-label={__('Your account')}><User /></Button></DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem disabled>{user?.name}</DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem asChild><Link href="/admin/profile">{__('Profile')}</Link></DropdownMenuItem>
                            <DropdownMenuItem asChild><a href="/account">{__('My account')}</a></DropdownMenuItem>
                            <DropdownMenuItem onSelect={() => router.post('/admin/logout')}>{__('Sign out')}</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </header>
                {copy && <p className="border-primary bg-primary/10 border-b px-4 py-2 text-center text-sm font-medium">{__('Test site: only staff get email, and search engines are asked not to list it.')}</p>}
                <main className="mx-auto max-w-6xl p-4 md:p-6">{children}</main>
            </div>
            <CompanionButton />
            <Notices />
        </div>
    );
}
