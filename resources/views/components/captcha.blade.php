@guest
@if (config('captcha.on'))
    <input type="hidden" name="captcha" value="{{ \App\Services\Captcha::challenge() }}" data-captcha>
    <input type="hidden" name="captcha_n" value="">
    <noscript><p class="errors">{{ __('Turn on JavaScript to send this form.') }}</p></noscript>
    @once
    <script>
    (() => {
        const solve = async (challenge) => {
            const encode = new TextEncoder();
            for (let n = 0; ; n++) {
                const print = new Uint8Array(await crypto.subtle.digest('SHA-256', encode.encode(challenge + '.' + n)));
                if (print[0] === 0 && print[1] < 2) return String(n);
            }
        };
        const start = () => document.querySelectorAll('input[data-captcha]').forEach((input) => {
            const form = input.form, answer = form.elements.captcha_n;
            const done = solve(input.value).then((n) => { answer.value = n; });
            form.addEventListener('submit', (event) => {
                if (answer.value) return;
                event.preventDefault();
                const button = event.submitter;
                done.then(() => form.requestSubmit(button));
            });
        });
        document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
    })();
    </script>
    @endonce
@endif
@endguest
