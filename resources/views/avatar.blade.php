{{-- Their picture, or their initials where they have not added one. --}}
@php($words = preg_split('/\s+/u', trim($user->name), -1, PREG_SPLIT_NO_EMPTY))
@if ($user->avatarUrl())
    <img class="avatar" src="{{ $user->avatarUrl() }}" alt="">
@else
    <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($words[0] ?? '?', 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : '')) }}</span>
@endif
