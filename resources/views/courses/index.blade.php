<x-templated type="course" :title="__('Courses')">
    @if ($courses->isEmpty())
        <p>{{ __('There are no courses for you to see yet.') }}</p>
        @guest<p><a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>@endguest
    @else
        <ul class="shop">
            @foreach ($courses as $course)
                <li>
                    <a href="{{ url('/courses/'.$course->slug) }}">
                        @if ($course->image)<img src="{{ $course->image->url }}" alt="" loading="lazy">@endif
                        <span class="shop-name">{{ $course->shown('title') }}</span>
                    </a>
                    @if ($course->shown('excerpt'))<p>{{ $course->shown('excerpt') }}</p>@endif
                </li>
            @endforeach
        </ul>
        {{ $courses->links() }}
    @endif
    @if (\App\Models\Program::where('published', true)->exists())<p><a href="{{ url('/programs') }}">{{ __('All programs') }}</a></p>@endif
</x-templated>
