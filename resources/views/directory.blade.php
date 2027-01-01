<x-site :title="__('Member directory')">
    <h1>{{ __('Member directory') }}</h1>
    <p class="note">{{ __('Only members who chose to be listed are here. Choose yours under My account.') }}</p>
    @if ($people->isEmpty())<p>{{ __('No one is listed yet.') }}</p>@endif
    <ul class="directory">
        @foreach ($people as $person)
            <li>
                @if ($person->avatarUrl())<img src="{{ $person->avatarUrl() }}" alt="">@else<span aria-hidden="true">{{ mb_strtoupper(mb_substr($person->name, 0, 1)) }}</span>@endif
                <div>
                    <strong>{{ $person->name }}</strong>
                    @if ($person->about)<p>{{ $person->about }}</p>@endif
                    @if ($person->listed_email)<a href="mailto:{{ $person->email }}">{{ $person->email }}</a>@endif
                </div>
            </li>
        @endforeach
    </ul>
    {{ $people->links() }}
    <style>
        .directory { list-style: none; padding: 0; display: grid; gap: var(--space-4); grid-template-columns: repeat(auto-fill, minmax(16rem, 1fr)); }
        .directory li { display: flex; gap: var(--space-3); padding: var(--space-4); border: 1px solid var(--color-line); border-radius: var(--corner-small); background: var(--color-surface); min-width: 0; }
        .directory img, .directory li > span { width: 3rem; height: 3rem; flex: none; border-radius: 50%; object-fit: cover; }
        .directory li > span { display: grid; place-items: center; background: var(--color-accent); color: var(--color-on-accent); font-weight: 600; }
        .directory p { margin: var(--space-2) 0; }
        .directory div { min-width: 0; overflow-wrap: anywhere; }
    </style>
</x-site>
