@auth
    @php($user = auth()->user())
    <details class="member-number account-menu">
        <summary aria-label="{{ __('My account') }}" title="{{ __('My account') }}">@include('avatar')</summary>
        <div>
            <p><strong>{{ $user->name }}</strong><br><span>{{ $user->email }}</span>@if ($user->number)<br><span title="{{ __('Your member number') }}">{{ $user->number }}</span>@endif</p>
            <a href="{{ url('/account') }}">{{ __('My account') }}</a>
            @if (\App\Models\Course::where('published', true)->exists())<a href="{{ url('/account#courses') }}">{{ __('My courses') }}</a>@endif
            <a href="{{ url('/account#orders') }}">{{ __('My orders') }}</a>
            <a href="{{ url('/admin/profile') }}">{{ __('Password and sign-in') }}</a>
            @if ($user->role->editsContent())<a href="{{ url('/admin') }}">{{ __('Admin') }}</a>@endif
            <form method="post" action="{{ route('logout') }}" class="signout">@csrf<button type="submit">{{ __('Sign out') }}</button></form>
        </div>
    </details>
    <script>
        (() => {
            const menu = document.currentScript.previousElementSibling;
            document.addEventListener('click', (event) => { if (!menu.contains(event.target)) menu.open = false; });
            menu.addEventListener('keydown', (event) => { if (event.key === 'Escape') { menu.open = false; menu.querySelector('summary').focus(); } });
        })();
    </script>
@endauth
