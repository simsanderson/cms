<x-templated type="course" :title="$course->shown('title')">
    <div class="lesson">
        <p role="status">{{ __('Finish this program first:') }} <a href="{{ url('/programs/'.$first->slug) }}">{{ $first->shown('title') }}</a></p>
        <p><a href="{{ url('/courses') }}">{{ __('All courses') }}</a></p>
    </div>
</x-templated>
