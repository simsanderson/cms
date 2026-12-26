{{-- Light and dark. Shares the 'theme' choice with the admin, and follows the device until one is chosen. --}}
<script>
    (() => {
        const apply = () => {
            const chosen = localStorage.getItem('theme');
            const dark = chosen === 'dark' || ((! chosen || chosen === 'system') && matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        };
        apply();
        matchMedia('(prefers-color-scheme: dark)').addEventListener('change', apply);
        window.toggleTheme = () => {
            localStorage.setItem('theme', document.documentElement.style.colorScheme === 'dark' ? 'light' : 'dark');
            apply();
        };
    })();
</script>
