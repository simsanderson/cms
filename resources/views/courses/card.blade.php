<li>
    <a href="{{ url('/courses/'.$course->slug) }}">
        @if ($course->image)<img src="{{ $course->image->url }}" alt="" loading="lazy">@endif
        <span class="shop-name">{{ $course->shown('title') }}</span>
    </a>
    @if ($course->category)<p class="date">{{ \App\Support\Own::t($course->category) }}</p>@endif
    @if ($course->shown('excerpt'))<p>{{ $course->shown('excerpt') }}</p>@endif
</li>
