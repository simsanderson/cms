import { Link, router, usePage } from '@inertiajs/react';
import { Unlink, ChevronDown, ExternalLink, Sparkles, ArrowRightLeft, PenLine, Calendar, Mic, Award, Video, BadgeCheck, Building2, CircleDot, ClipboardCheck, ClipboardList, File, Globe, GraduationCap, Home, Image, Inbox, Languages, Layers, Lock, Megaphone, Menu as MenuIcon, Newspaper, Settings, User, Users, Package, Receipt, Percent, Activity, BadgeDollarSign, BedDouble, Bot, CalendarClock, CalendarRange, CircleHelp, Library, Mail, Presentation, Repeat, Rss, Signature, UserCheck, UserPlus, Wallet, Trash2, CalendarCheck, Gift, Star, MessageSquare } from 'lucide-react';
import { useState } from 'react';
import { AdminSearch } from '@/components/admin-search';
import { CompanionButton } from '@/components/companion-button';
import { Notices } from '@/components/notice';
import { Button } from '@/components/ui/button';
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu';
import { Sheet, SheetContent, SheetDescription, SheetTitle } from '@/components/ui/sheet';
import { LanguageMenu } from '@/layouts/languages';
import { ThemeButton } from '@/layouts/theme';
import { __, setWords } from '@/lib/words';
import type { Shared } from '@/types';

const icons = { sparkles: Sparkles, pen: PenLine, mic: Mic, calendar: Calendar, check: ClipboardCheck, layers: Layers, graduation: GraduationCap, megaphone: Megaphone, inbox: Inbox, home: Home, menu: MenuIcon, file: File, newspaper: Newspaper, image: Image, languages: Languages, users: Users, building: Building2, badge: BadgeCheck, award: Award, video: Video, globe: Globe, circles: CircleDot, package: Package, receipt: Receipt, percent: Percent, clipboard: ClipboardList, lock: Lock, settings: Settings, activity: Activity, ad: BadgeDollarSign, bed: BedDouble, bot: Bot, due: CalendarClock, terms: CalendarRange, help: CircleHelp, library: Library, mail: Mail, class: Presentation, repeat: Repeat, rss: Rss, signature: Signature, enrolled: UserCheck, applicant: UserPlus, wallet: Wallet, trash: Trash2, unlink: Unlink, booking: CalendarCheck, gift: Gift, star: Star, comment: MessageSquare };

const stored = (): Record<string, boolean> => {
    try { return JSON.parse(localStorage.getItem('menu-groups') ?? '{}'); } catch { return {}; }
};

function Nav({ onGo }: { onGo?: () => void }) {
    const { menu } = usePage<Shared>().props;
    const path = usePage().url.split('?')[0];
    const [chosen, setChosen] = useState(stored);
    const here = (url: string) => (url === '/admin' ? path === '/admin' : path === url || path.startsWith(url + '/'));
    const toggle = (label: string, open: boolean) => {
        const next = { ...chosen, [label]: open };
        setChosen(next);
        localStorage.setItem('menu-groups', JSON.stringify(next));
    };

    return (
        <nav className="grid content-start gap-1 p-3">
            {menu.map((group, index) => {
                // Folded unless opened here before; the one holding this screen is always open.
                const open = !group.label || group.items.some((item) => here(item.url)) || (chosen[group.label] ?? false);

                return (
                    <div key={index} className="grid gap-0.5">
                        {group.label && (
                            <button type="button" aria-expanded={open} onClick={() => toggle(group.label!, !open)}
                                className="text-muted-foreground hover:bg-accent flex items-center justify-between rounded-md px-2 py-2 text-xs font-semibold tracking-wide uppercase">
                                {group.label}
                                <ChevronDown className={'size-4 transition-transform ' + (open ? '' : '-rotate-90')} />
                            </button>
                        )}
                        {open && group.items.map((item) => {
                            const Icon = icons[item.icon as keyof typeof icons] ?? File;

                            return (
                                <Link key={item.label} href={item.url} onClick={onGo} aria-current={here(item.url) ? 'page' : undefined}
                                    className={'flex items-center gap-2 rounded-md px-2 py-2 text-sm ' + (here(item.url) ? 'bg-accent text-primary font-medium' : 'hover:bg-accent')}>
                                    <Icon className="size-4 shrink-0" /> {item.label}
                                </Link>
                            );
                        })}
                    </div>
                );
            })}
        </nav>
    );
}

export default function AdminLayout({ children }: { children: React.ReactNode }) {
    const { appName, user, sites, words, copy, owner } = usePage<Shared>().props;
    const [open, setOpen] = useState(false);
    setWords(words);

    return (
        <div className="md:grid md:min-h-screen md:grid-cols-[15rem_1fr]">
            {/* Stays put and scrolls on its own; the page beside it scrolls separately. */}
            <aside className="bg-card sticky top-0 hidden h-screen flex-col border-e md:flex">
                <p className="text-primary border-b px-4 py-4 font-bold">{appName}</p>
                <div className="min-h-0 flex-1 overflow-y-auto overscroll-contain"><Nav /></div>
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
                    <AdminSearch />
                    <Button asChild variant="ghost" size="sm"><a href="/" target="_blank" rel="noopener" aria-label={__('View website')}><ExternalLink /> <span className="hidden sm:inline">{__('View website')}</span></a></Button>
                    <LanguageMenu />
                    <ThemeButton />
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild><Button variant="ghost" size="icon" aria-label={__('Your account')}><User /></Button></DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem disabled>{user?.name}</DropdownMenuItem>
                            <DropdownMenuSeparator />
                            <DropdownMenuItem asChild><Link href="/admin/profile">{__('Sign-in and security')}</Link></DropdownMenuItem>
                            <DropdownMenuItem asChild><a href="/account">{__('My member page')}</a></DropdownMenuItem>
                            <DropdownMenuItem onSelect={() => router.post('/admin/logout')}>{__('Sign out')}</DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </header>
                {copy && <p className="border-primary bg-primary/10 border-b px-4 py-2 text-center text-sm font-medium">{owner
                    ? <Link className="underline" href="/admin/settings?tab=testsite">{__('Test site: only staff get email, and search engines are asked not to list it.')}</Link>
                    : __('Test site: only staff get email, and search engines are asked not to list it.')}</p>}
                <main className="mx-auto max-w-6xl p-4 md:p-6">{children}</main>
            </div>
            <CompanionButton />
            <Notices />
        </div>
    );
}
