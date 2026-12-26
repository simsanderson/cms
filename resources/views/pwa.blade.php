{{-- What a browser needs to offer "Install app", and our own pop-ups that ask first. $manifest names which of the two apps this page belongs to. --}}
<link rel="manifest" href="{{ url($manifest) }}">
<link rel="apple-touch-icon" href="{{ asset('app-icons/apple-touch-icon.png') }}">
<meta name="theme-color" content="#b45309">
<meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
<style>
    dialog.cms-ask { position: fixed; inset: 0; margin: auto; height: fit-content; width: min(24rem, calc(100vw - 2rem)); padding: 1.25rem; border: 1px solid #8886; border-radius: 12px; background: #fff; color: #111; font: 1rem/1.5 system-ui, sans-serif; }
    dialog.cms-ask::backdrop { background: #0008; }
    dialog.cms-ask h2 { margin: 0 0 .5rem; font-size: 1.15rem; font-weight: 700; }
    dialog.cms-ask p { margin: 0; }
    dialog.cms-ask div { display: flex; justify-content: flex-end; gap: .5rem; margin-top: 1.25rem; }
    dialog.cms-ask button { font: inherit; padding: .45rem 1rem; border-radius: 8px; border: 1px solid #8886; background: transparent; color: inherit; cursor: pointer; }
    dialog.cms-ask button.go { background: #b45309; border-color: #b45309; color: #fff; }
    .dark dialog.cms-ask { background: #18181b; color: #f4f4f5; }
</style>
@php($pushKey = auth()->check() ? app(\App\Services\Push::class)->publicKey() : null)
{{-- The admin's sign-in, two-step and password screens ask nothing; public pages may offer to install. --}}
@php($askHere = auth()->check() || $manifest !== 'admin-manifest')
<script>
    (() => {
        if (! ('serviceWorker' in navigator)) {
            window.cmsAskForNotifications = () => {};
            return;
        }

        // Hosts and proxies cache scripts for a long time, so the address changes with the file.
        navigator.serviceWorker.register(@js(asset('sw.js') . '?v=' . substr(md5_file(public_path('sw.js')), 0, 8)));

        const key = @js($pushKey);
        const canPush = key && 'PushManager' in window && 'Notification' in window;
        const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
        const apple = /iphone|ipad|ipod/i.test(navigator.userAgent);
        let installEvent = null;
        const askHere = @js($askHere);

        // "Not now" is remembered for two weeks.
        const snoozed = (name) => Date.now() - Number(localStorage.getItem('cms-later-' + name) || 0) < 14 * 864e5;
        const snooze = (name) => localStorage.setItem('cms-later-' + name, Date.now());

        // A pop-up of our own, drawn in the page. The browser's own question only follows a "yes" here.
        const ask = (title, text, yes, onYes, onNo) => {
            if (document.querySelector('dialog.cms-ask')) return;

            const dialog = document.createElement('dialog');
            dialog.className = 'cms-ask';
            // In the admin, follow its dark mode; on public pages, the theme switch.
            const dark = document.documentElement.classList.contains('dark') || document.documentElement.style.colorScheme === 'dark';
            if (dark) Object.assign(dialog.style, { background: '#18181b', color: '#f4f4f5' });

            const make = (tag, content, parent) => parent.appendChild(Object.assign(document.createElement(tag), { textContent: content }));
            make('h2', title, dialog);
            make('p', text, dialog);
            const buttons = make('div', '', dialog);
            const close = () => { dialog.close(); dialog.remove(); };
            const no = make('button', yes ? @js(__('Not now')) : @js(__('OK')), buttons);
            no.type = 'button';
            no.onclick = () => { close(); onNo(); };

            if (yes) {
                const go = make('button', yes, buttons);
                go.type = 'button';
                go.className = 'go';
                go.onclick = () => { close(); onYes(); };
            }

            dialog.addEventListener('cancel', () => { dialog.remove(); onNo(); });
            document.body.appendChild(dialog);
            dialog.showModal();
        };

        const bytes = (base64) => Uint8Array.from(atob((base64 + '='.repeat((4 - base64.length % 4) % 4)).replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));

        const subscribe = async () => {
            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.getSubscription()
                ?? await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key) });

            await fetch(@js(url('push-subscription')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token()) },
                body: JSON.stringify(subscription.toJSON()),
            });
        };

        const askForNotifications = () => ask(
            @js(__('Turn on notifications?')),
            @js(__('Get told on this device when something needs you.')),
            @js(__('Turn on')),
            async () => { if (await Notification.requestPermission() === 'granted') await subscribe(); else snooze('notify'); },
            () => snooze('notify'),
        );

        const askToInstall = () => {
            if (! askHere || installed || snoozed('install')) return false;

            if (installEvent) {
                ask(@js(__('Install this app?')), @js(__('It opens from your home screen, full screen.')), @js(__('Install')),
                    () => installEvent.prompt(), () => snooze('install'));
                return true;
            }

            if (apple) {
                ask(@js(__('Install this app')), @js(__('Tap Share, then "Add to Home Screen".')), null, null, () => snooze('install'));
                return true;
            }

            return false;
        };

        // The button on the Notifications screen: always answers, whatever was said before.
        window.cmsAskForNotifications = () => {
            if (! canPush) {
                ask(@js(__('Notifications')), apple && ! installed ? @js(__('Install the app first, then turn notifications on inside it.')) : @js(__('This browser cannot receive notifications.')), null, null, () => {});
            } else if (Notification.permission === 'denied') {
                ask(@js(__('Notifications')), @js(__('Notifications are blocked for this site. Allow them in your browser settings for this site.')), null, null, () => {});
            } else if (Notification.permission === 'granted') {
                subscribe().then(() => location.reload());
            } else {
                askForNotifications();
            }
        };

        window.addEventListener('beforeinstallprompt', (event) => {
            event.preventDefault();
            installEvent = event;
            if (document.readyState === 'complete') askToInstall();
        });

        window.addEventListener('load', () => setTimeout(() => {
            if (canPush && Notification.permission === 'granted') subscribe();

            if (! askToInstall() && canPush && Notification.permission === 'default' && ! snoozed('notify')) {
                askForNotifications();
            }
        }, 1500));
    })();
</script>
