@php
    $line = array_filter([
        $date ? e($date->translatedFormat('j F Y')) : null,
        $byline ? '<a href="'.e(url('blog/by/'.$byline->slug)).'">'.e(__('By :name', ['name' => $byline->name])).'</a>' : null,
        $section ? '<a href="'.e(url('blog/section/'.$section->slug)).'">'.e(\App\Support\Own::t($section->name)).'</a>' : null,
    ]);
@endphp
@if ($line)
    <p class="date lead">{!! implode(' · ', $line) !!}</p>
@endif
