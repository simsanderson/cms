import { Moon, Sun } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { __ } from '@/lib/words';

/** The same 'theme' choice as the public site. */
export function ThemeButton() {
    const toggle = () => {
        const dark = document.documentElement.classList.toggle('dark');
        localStorage.setItem('theme', dark ? 'dark' : 'light');
    };

    return (
        <Button variant="ghost" size="icon" onClick={toggle} title={__('Light or dark')} aria-label={__('Light or dark')}>
            <Sun className="hidden dark:block" />
            <Moon className="dark:hidden" />
        </Button>
    );
}
