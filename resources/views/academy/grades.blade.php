<x-templated type="account" :title="__('My grades')">
    @include('courses.styles')
    <div class="academy-grades">
        <p><a href="{{ url('/academy') }}">{{ __('Classes') }}</a> · <a href="{{ url('/account') }}">{{ __('My account') }}</a></p>

        @if ($now->isNotEmpty())
            <h2>{{ __('This term') }}</h2>
            @foreach ($now as $one)
                <section class="card-box">
                    <h3>{{ $one->class->name() }}</h3>
                    <p class="note">{{ $one->class->term->name }}@if ($one->row['so_far'] !== null) · {{ __('So far: :percent% (:grade)', ['percent' => $one->row['so_far'], 'grade' => $one->row['so_far_grade']]) }}@endif</p>
                    @if ($one->items->isEmpty())
                        <p>{{ __('Nothing has been graded yet.') }}</p>
                    @else
                        <dl>
                            @foreach ($one->items as $item)
                                @php($score = $book->score($one->row['scores'][$item->id]))
                                <div><dt>{{ $item->title() }}</dt><dd>{{ $score === null ? '–' : round($score, 1) }}</dd></div>
                            @endforeach
                        </dl>
                    @endif
                </section>
            @endforeach
        @endif

        <h2>{{ __('Final grades') }}</h2>
        @forelse ($record['terms'] as $term)
            <section class="card-box">
                <h3>{{ $term['name'] }}</h3>
                <dl>
                    @foreach ($term['grades'] as $grade)
                        <div><dt>{{ $grade->title }}@if ($grade->credits) <span class="note">{{ __('Credits: :count', ['count' => $grade->credits]) }}</span>@endif</dt><dd>{{ $grade->grade }}</dd></div>
                    @endforeach
                </dl>
                @if ($term['average'] !== null)<p class="note">{{ __('Grade average: :number', ['number' => number_format($term['average'], 2)]) }}</p>@endif
            </section>
        @empty
            <p>{{ __('No final grades yet.') }}</p>
        @endforelse
        @if ($record['terms'])
            <p>{{ __('Credits earned: :count', ['count' => $record['earned']]) }}@if ($record['average'] !== null) · {{ __('Overall grade average: :number', ['number' => number_format($record['average'], 2)]) }}@endif</p>
            <p><a class="account-go" href="{{ url('/academy/transcript') }}">{{ __('View and print my transcript') }}</a></p>
        @endif
    </div>
    <style>
        .academy-grades .card-box { margin-bottom: 1rem; padding: 1.25rem; }
        .academy-grades h3 { margin: 0 0 .25rem; }
        .academy-grades dl { margin: .5rem 0; }
        .academy-grades dl > div { display: flex; justify-content: space-between; gap: 1rem; padding: .35rem 0; border-top: 1px solid color-mix(in srgb, currentColor 15%, transparent); }
        .academy-grades dd { margin: 0; font-weight: 600; }
    </style>
</x-templated>
