import { usePage } from '@inertiajs/react';
import { Notices } from '@/components/notice';
import { LanguageMenu } from '@/layouts/languages';
import { ThemeButton } from '@/layouts/theme';
import { setWords } from '@/lib/words';
import type { Shared } from '@/types';

export default function AuthLayout({ children }: { children: React.ReactNode }) {
    const { appName, words, status } = usePage<Shared>().props;
    setWords(words);

    return (
        <div className="flex min-h-screen flex-col items-center justify-center gap-4 p-4">
            <div className="flex w-full max-w-sm items-center justify-between">
                <span className="text-primary font-bold">{appName}</span>
                <span className="flex items-center"><LanguageMenu /><ThemeButton /></span>
            </div>
            <main className="bg-card w-full max-w-sm rounded-xl border p-6 shadow-sm">
                {status && <p className="mb-4 text-sm font-medium text-green-600">{status}</p>}
                {children}
            </main>
            <Notices />
        </div>
    );
}
