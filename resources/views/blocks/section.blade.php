@if (filled($p['image']))<img class="behind" src="{{ $p['image'] }}" alt=""{{ $picture('image') }}>@endif
{!! $slots['content'] !!}
