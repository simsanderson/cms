<x-templated :edit="'/admin/sermons/'.$sermon->id.'/edit'" type="sermon" :title="$sermon->shown('title')">
    <div class="lesson sermon">
        <p><a href="{{ \App\Support\SermonSection::url() }}">← {{ \App\Support\SermonSection::name() }}</a></p>
        <p>@include('sermons.about')</p>
        @if ($sermon->series)<p><a href="{{ \App\Support\SermonSection::url('?series='.urlencode($sermon->series)) }}">{{ __('More in :series', ['series' => \App\Support\Own::t($sermon->series)]) }}</a></p>@endif
        @if ($embed)<iframe src="{{ $embed }}" title="{{ $sermon->shown('title') }}" referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>@endif
        @if ($sermon->video)<video controls preload="metadata" src="{{ $sermon->video->url }}" aria-label="{{ $sermon->shown('title') }}"></video>@endif
        @if (! $embed && ! $sermon->video && $sermon->image)<img src="{{ $sermon->image->url }}" alt="{{ $sermon->image->alt }}">@endif
        @if ($sound = $sermon->audio?->url ?? $sermon->audio_url)
            <audio controls preload="none" src="{{ $sound }}" aria-label="{{ $sermon->shown('title') }}" data-player></audio>
            @include('partials.player')
            <p><a href="{{ $sound }}" download>{{ __('Download the sound') }}</a></p>
        @endif
        {!! \App\Support\Html::clean($sermon->shown('body')) !!}
        @if ($sermon->pdf)
            <p><a href="{{ $sermon->pdf->url }}" target="_blank" rel="noopener">{{ __('Open the PDF') }}</a> · <a href="{{ $sermon->pdf->url }}" download>{{ __('Download') }}</a></p>
            {{-- Phones show only a first page in a frame, so there the links serve. --}}
            <iframe class="sermon-pdf" src="{{ $sermon->pdf->url }}" title="{{ $sermon->shown('title') }} (PDF)" loading="lazy"></iframe>
        @endif
    </div>
</x-templated>
