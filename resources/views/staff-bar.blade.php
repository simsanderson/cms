{{-- For those who edit the site: what they are looking at, one press from changing it. Its own colours, so no design can hide it. --}}
@if (auth()->user()?->role->editsContent() && ! request()->is('admin/*'))
    <nav class="staff-bar" aria-label="{{ __('Staff tools') }}">
        <a href="{{ url('/admin') }}">{{ __('Admin') }}</a>
        @if ($edit)<a href="{{ url($edit) }}">{{ __('Edit this page') }}</a>@endif
        <details>
            <summary>{{ __('New') }}</summary>
            <div>
                <a href="{{ url('/admin/pages/create') }}">{{ __('Page') }}</a>
                <a href="{{ url('/admin/posts/create') }}">{{ __('Post') }}</a>
                <a href="{{ url('/admin/events/create') }}">{{ __('Event') }}</a>
            </div>
        </details>
    </nav>
    <style>
        .staff-bar { position: relative; z-index: 70; display: flex; flex-wrap: wrap; align-items: center; gap: 1.25rem; padding: .3rem 1rem; background: #18181b; color: #fafafa; font: 600 .875rem/1.6 system-ui, sans-serif; }
        .staff-bar a { color: inherit; text-decoration: none; }
        .staff-bar a:hover, .staff-bar summary:hover { text-decoration: underline; }
        .staff-bar details { position: relative; }
        .staff-bar summary { cursor: pointer; }
        .staff-bar details > div { position: absolute; inset-inline-start: 0; top: 100%; display: grid; min-width: 9rem; padding: .35rem 0; background: #18181b; border: 1px solid #52525b; border-radius: 6px; }
        .staff-bar details a { padding: .25rem .9rem; }
        @media print { .staff-bar { display: none; } }
    </style>
@endif
