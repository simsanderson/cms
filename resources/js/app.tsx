import { createInertiaApp, router } from '@inertiajs/react';
import { createRoot } from 'react-dom/client';
import AdminLayout from '@/layouts/admin';
import AuthLayout from '@/layouts/auth';
import { setWords } from '@/lib/words';

const pages = import.meta.glob<{ default: any }>('./pages/**/*.tsx');

createInertiaApp({
    title: (title) => title,
    resolve: async (name) => (await pages[`./pages/${name}.tsx`]()).default,
    // The page builder has the whole screen to itself.
    layout: (name) => (name === 'builder' || name === 'companion-panel' ? undefined : name.startsWith('auth/') ? AuthLayout : AdminLayout),
    setup({ el, App, props }) {
        setWords((props.initialPage.props as any).words ?? {});
        router.on('navigate', (event) => setWords((event.detail.page.props as any).words ?? {}));
        createRoot(el!).render(<App {...props} />);
    },
    progress: { color: '#b45309' },
});
