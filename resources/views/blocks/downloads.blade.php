<details class="downloads" @if ($editing || $p['open'] === 'yes' || blank($p['title'])) open @endif>
    <summary @if (blank($p['title'])) hidden @endif><span{{ $at('title') }}>{{ $p['title'] }}</span> <span class="count">{{ trans_choice(':count file|:count files', count($p['items']), ['count' => count($p['items'])]) }}</span></summary>
    <ul>
        @foreach ($p['items'] as $i => $one)
            <li><span{{ $at("items.$i.name") }}>{{ $one['name'] }}</span>
                @if ($one['file'])<a href="{{ $one['file'] }}" target="_blank" rel="noopener" aria-label="{{ __('Download :name', ['name' => $one['name']]) }}">{{ __('Download') }}</a>@endif</li>
        @endforeach
    </ul>
</details>
