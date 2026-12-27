<div class="grid">
    @foreach (array_slice(['col1', 'col2', 'col3', 'col4'], 0, max(2, min(4, (int) $p['count']))) as $slot)
        <div class="col">{!! $slots[$slot] !!}</div>
    @endforeach
</div>
