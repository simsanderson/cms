{{-- For those who edit the site: what they are looking at, one press from changing it. Its own colours, so no design can hide it. --}}
@if (auth()->user()?->role->editsContent() && ! request()->is('admin/*'))
    @php($staff = auth()->user())
    @php($waiting = \App\Models\Submission::where('status', 'waiting')->count())
    <nav class="staff-bar" aria-label="{{ __('Staff tools') }}">
        <details>
            <summary>{{ __('Admin') }}</summary>
            <div>
                <a href="{{ url('/admin') }}">{{ __('Dashboard') }}</a>
                <a href="{{ url('/admin/pages') }}">{{ __('Pages') }}</a>
                <a href="{{ url('/admin/posts') }}">{{ __('Posts') }}</a>
                <a href="{{ url('/admin/media') }}">{{ __('Media') }}</a>
                <a href="{{ url('/admin/menus') }}">{{ __('Menus') }}</a>
                <a href="{{ url('/admin/forms') }}">{{ __('Forms') }}</a>
                <a href="{{ url('/admin/courses') }}">{{ __('Courses') }}</a>
                @if ($staff->role->managesUsers())<a href="{{ url('/admin/users') }}">{{ __('Users') }}</a>@endif
                @can('owner')<a href="{{ url('/admin/settings') }}">{{ __('Settings') }}</a>@endcan
            </div>
        </details>
        @if ($edit)<a href="{{ url($edit) }}">{{ __('Edit this page') }}</a>@endif
        @if ($edit && str_ends_with($edit, '/builder'))<a class="staff-more" href="{{ url(substr($edit, 0, -8).'/edit') }}">{{ __('Details and history') }}</a>@endif
        <details>
            <summary>{{ __('New') }}</summary>
            <div>
                <a href="{{ url('/admin/pages/create') }}">{{ __('Page') }}</a>
                <a href="{{ url('/admin/posts/create') }}">{{ __('Post') }}</a>
                <a href="{{ url('/admin/events/create') }}">{{ __('Event') }}</a>
                <a href="{{ url('/admin/courses/create') }}">{{ __('Course') }}</a>
                <a href="{{ url('/admin/products/create') }}">{{ __('Product') }}</a>
            </div>
        </details>
        @if ($waiting)<a href="{{ url('/admin/marking') }}">{{ __('To grade: :count', ['count' => $waiting]) }}</a>@endif
        <span class="staff-who">{{ $staff->name }}</span>
    </nav>
    <script>
        (() => {
            const bar = document.querySelector('.staff-bar');
            const shut = (but) => bar.querySelectorAll('details[open]').forEach((one) => { if (!one.contains(but)) one.open = false; });
            document.addEventListener('click', (event) => shut(event.target));
            document.addEventListener('keydown', (event) => { if (event.key === 'Escape') shut(null); });
        })();
    </script>
    <style>
        .staff-bar { position: relative; z-index: 70; display: flex; flex-wrap: wrap; align-items: center; gap: 1.25rem; padding: .3rem 1rem; background: #18181b; color: #fafafa; font: 600 .875rem/1.6 system-ui, sans-serif; }
        .staff-bar a { color: inherit; text-decoration: none; }
        .staff-bar a:hover, .staff-bar summary:hover { text-decoration: underline; }
        .staff-bar details { position: relative; }
        .staff-who { margin-inline-start: auto; opacity: .7; font-weight: 400; }
        /* One line on a phone: the name and the second way into the page give way. */
        @media (max-width: 40rem) { .staff-who, .staff-bar .staff-more { display: none; } .staff-bar { flex-wrap: nowrap; gap: .9rem; padding-inline: .75rem; font-size: .8125rem; white-space: nowrap; } }
        .staff-bar summary { cursor: pointer; }
        .staff-bar details > div { position: absolute; inset-inline-start: 0; top: 100%; display: grid; min-width: 9rem; padding: .35rem 0; background: #18181b; border: 1px solid #52525b; border-radius: 6px; }
        .staff-bar details a { padding: .25rem .9rem; }
        @media print { .staff-bar { display: none; } }
    </style>
@endif
