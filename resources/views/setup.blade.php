<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Set up your site</title>
@include('theme-switch')
<style>
    :root { color-scheme: light dark; --accent: #b45309; --line: #8884; }
    * { box-sizing: border-box; }
    body { font: 16px/1.5 system-ui, sans-serif; margin: 0; padding: 24px 16px; }
    main { max-width: 32rem; margin: 0 auto; }
    h1 { font-size: 1.5rem; } h2 { font-size: 1.15rem; margin-top: 2rem; }
    fieldset { border: 0; padding: 0; margin: 0; }
    label { display: block; margin: .75rem 0 0; font-weight: 600; }
    input, select { display: block; width: 100%; margin-top: .25rem; padding: .6rem; font: inherit; border: 1px solid var(--line); border-radius: 6px; }
    button { margin: 1.5rem .5rem 0 0; padding: .6rem 1.2rem; font: inherit; border: 1px solid var(--accent); border-radius: 6px; background: var(--accent); color: #fff; cursor: pointer; }
    button.back { background: transparent; color: inherit; border-color: var(--line); }
    button:disabled { opacity: .5; }
    ul { list-style: none; padding: 0; } li::before { content: "✓ "; color: #15803d; } li.bad::before { content: "✗ "; color: #b91c1c; }
    .errors { border: 1px solid #b91c1c; border-radius: 6px; padding: .25rem 1rem; }
    small { display: block; font-weight: 400; opacity: .75; }
    button.theme { float: right; margin: 0; padding: .25rem .6rem; }
    [hidden] { display: none; }
</style>
</head>
<body>
<main>
    <button type="button" class="back theme" onclick="toggleTheme()" aria-label="Light or dark">&#9680;</button>
    <h1>Set up your site</h1>
    <p>Finish this now: until you do, anyone who finds this address can set the site up.</p>

    @if ($errors->any())
        <div class="errors" role="alert">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif

    @php($passed = ! in_array(false, $checks, true))

    <form method="post" action="{{ url('/setup') }}">
        @csrf

        <fieldset data-step>
            <h2>1. Server check</h2>
            <ul>
                @foreach ($checks as $label => $ok)<li @class(['bad' => ! $ok])>{{ $label }}{{ $ok ? '' : ' (missing)' }}</li>@endforeach
            </ul>
            <label>Setup code <small>Open <code>storage/app/setup-code.php</code> in your host's file manager and copy the code in it.</small> <input name="code" value="{{ old('code') }}" required autocomplete="off"></label>
            @unless ($passed)<p>Ask your host to fix the items marked missing, then reload this page.</p>@endunless
        </fieldset>

        <fieldset data-step>
            <h2>2. Database</h2>
            <label>Type
                <select name="db">
                    <option value="mysql">Your host's database: MySQL or MariaDB (recommended)</option>
                    <option value="sqlite" @selected(old('db') === 'sqlite' || ! extension_loaded('pdo_mysql'))>SQLite, a single file, for trying things out</option>
                </select>
            </label>
            <div data-mysql>
                <p>Create an empty database and a user for it in your hosting panel, then enter them here.</p>
                <label>Server <input name="db_host" value="{{ old('db_host', 'localhost') }}"></label>
                <label>Port <input name="db_port" type="number" value="{{ old('db_port', 3306) }}"></label>
                <label>Database name <input name="db_name" value="{{ old('db_name') }}"></label>
                <label>User name <input name="db_user" value="{{ old('db_user') }}" autocomplete="off"></label>
                <label>Password <input name="db_password" type="password" autocomplete="new-password"></label>
            </div>
        </fieldset>

        <fieldset data-step>
            <h2>3. Your site and owner account</h2>
            <label>Site name <input name="site_name" value="{{ old('site_name') }}" required></label>
            <label>Site address <input name="site_url" type="url" value="{{ old('site_url', $address) }}" required></label>
            <label>Your name <input name="name" value="{{ old('name') }}" required autocomplete="name"></label>
            <label>Your email <input name="email" type="email" value="{{ old('email') }}" required autocomplete="email"></label>
            <label>Password <small>12 characters or more</small> <input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
            <label>Password again <input name="password_confirmation" type="password" minlength="12" required autocomplete="new-password"></label>
        </fieldset>

        <fieldset data-step>
            <h2>4. Email</h2>
            <p>Used for password resets. You can leave this empty and add it later under Settings, Mail.</p>
            <label>SMTP server <input name="mail_host" value="{{ old('mail_host') }}"></label>
            <label>Port <input name="mail_port" type="number" value="{{ old('mail_port', 587) }}"></label>
            <label>User name <input name="mail_username" value="{{ old('mail_username') }}" autocomplete="off"></label>
            <label>Password <input name="mail_password" type="password" autocomplete="new-password"></label>
            <label>Send from (email) <input name="mail_from" type="email" value="{{ old('mail_from') }}"></label>
        </fieldset>

        <button type="button" class="back" data-back hidden>Back</button>
        <button type="button" data-next hidden @disabled(! $passed)>Next</button>
        <button type="submit" data-finish @disabled(! $passed)>Finish setup</button>
    </form>
</main>
<script>
    // Shows one step at a time. Without JavaScript the whole form is on one page and still works.
    const steps = [...document.querySelectorAll('[data-step]')];
    const [back, next, finish] = ['back', 'next', 'finish'].map(n => document.querySelector(`[data-${n}]`));
    const db = document.querySelector('[name=db]');
    let at = 0;

    const mysql = () => document.querySelector('[data-mysql]').hidden = db.value !== 'mysql';
    const show = () => {
        steps.forEach((s, i) => s.hidden = i !== at);
        back.hidden = at === 0;
        next.hidden = at === steps.length - 1;
        finish.hidden = at !== steps.length - 1;
    };
    const stepIsFilled = () => [...steps[at].querySelectorAll('input, select')].every(field => field.reportValidity());

    db.addEventListener('change', mysql);
    back.addEventListener('click', () => { at--; show(); });
    next.addEventListener('click', () => { if (stepIsFilled()) { at++; show(); } });
    document.querySelector('form').addEventListener('keydown', e => {
        if (e.key === 'Enter' && ! next.hidden && e.target.tagName === 'INPUT') { e.preventDefault(); next.click(); }
    });
    // After an error, go back to the step it came from.
    @if ($errors->has('db') || $errors->has('db_*')) at = 1;
    @elseif ($errors->hasAny(['site_name', 'site_url', 'name', 'email', 'password'])) at = 2;
    @elseif ($errors->any()) at = 3;
    @endif
    mysql();
    show();
</script>
</body>
</html>
