<x-templated type="course" :title="__('Programs')">
    @if ($programs->isEmpty())
        <p>{{ __('There are no programs for you to see yet.') }}</p>
        @guest<p><a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>@endguest
    @else
        <ul class="shop">
            @foreach ($programs as $program)
                <li>
                    <a href="{{ url('/programs/'.$program->slug) }}">
                        @if ($program->image)<img src="{{ $program->image->url }}" alt="" loading="lazy">@endif
                        <span class="shop-name">{{ $program->shown('title') }}</span>
                    </a>
                    @if ($program->shown('excerpt'))<p>{{ $program->shown('excerpt') }}</p>@endif
                </li>
            @endforeach
        </ul>
        {{ $programs->links() }}
    @endif
    <p><a href="{{ url('/courses') }}">{{ __('All courses') }}</a></p>
</x-templated>
