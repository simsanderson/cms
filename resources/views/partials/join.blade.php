<section>
    <h2>{{ \App\Support\Own::t($level->name) }}</h2>
    @if ($level->about)<p>{{ \App\Support\Own::t($level->about) }}</p>@endif
    <p><strong>{{ $level->terms() }}</strong></p>
    @if ($mine)
        <p>{{ $mine->ends_at ? __('Yours until :date', ['date' => $mine->ends_at->translatedFormat('j F Y')]) : __('This is yours.') }}</p>
    @endif
    @if ($offered)
        <form method="post" action="{{ url('/membership/'.$level->id.'/join') }}">
            @csrf
            <button type="submit">{{ $mine ? __('Renew') : __('Join') }}</button>
        </form>
    @endif
</section>
