<x-site :title="$heading">
    <h1>{{ $heading }}</h1>
    @foreach ($lines as $line)<p>{{ $line }}</p>@endforeach
    <form method="post" action="{{ $action }}">
        @csrf
        <button type="submit">{{ $button }}</button>
    </form>
</x-site>
