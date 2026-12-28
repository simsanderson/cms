<x-templated type="course" :title="__('Courses')">
    @include('courses.search')
    @if ($courses->isEmpty())
        <p>{{ $words !== '' || $category ? __('Nothing was found.') : __('There are no courses for you to see yet.') }}</p>
        @guest<p><a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>@endguest
    @else
        <ul class="shop">
            @foreach ($courses as $course)
                @include('courses.card')
            @endforeach
        </ul>
        {{ $courses->links() }}
    @endif
    @if (\App\Models\Program::where('published', true)->exists())<p><a href="{{ url('/programs') }}">{{ __('All programs') }}</a></p>@endif
</x-templated>
