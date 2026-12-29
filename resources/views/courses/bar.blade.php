{{-- How far along: $progress from the course or program. --}}
@php($all = $progress->of + ($progress->works ?? 0))
@php($got = $progress->done + ($progress->passed ?? 0))
@php($share = $all ? (int) floor($got * 100 / $all) : 0)
<div class="meter">
    <div class="meter-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $share }}" aria-label="{{ __('Your progress') }}"><span style="width: {{ $share }}%"></span></div>
    <span class="meter-said">{{ __(':percent% complete', ['percent' => $share]) }}</span>
</div>
