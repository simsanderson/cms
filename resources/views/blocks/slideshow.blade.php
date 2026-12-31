@php($slides = array_values(array_filter($p['items'], fn (array $one) => filled($one['image']))))
@if ($slides)
    {{-- Without the script the pictures sit side by side and can be swiped. --}}
    <div class="slides" data-slides role="group" aria-label="{{ __('Slideshow') }}">
        <div class="strip">
            @foreach ($slides as $i => $one)
                <div>
                    @if (filled($one['url']) && ! $editing)<a href="{{ $one['url'] }}">@endif
                    <img{{ $picture("items.$i.image") }} src="{{ $one['image'] }}" alt="{{ $one['alt'] }}" @if ($i) loading="lazy" @endif>
                    @if (filled($one['url']) && ! $editing)</a>@endif
                </div>
            @endforeach
        </div>
        @if (count($slides) > 1)
            <div class="dots" hidden>
                @foreach ($slides as $i => $one)<button type="button" aria-label="{{ __('Slide :number', ['number' => $i + 1]) }}"></button>@endforeach
            </div>
        @endif
    </div>
    @once
        <script>
            addEventListener('DOMContentLoaded', () => document.querySelectorAll('[data-slides]').forEach((box) => {
                const strip = box.querySelector('.strip'), dots = [...box.querySelectorAll('.dots button')];
                if (dots.length < 2) return;
                let at = 0, held = false;
                const mark = () => dots.forEach((dot, i) => dot.setAttribute('aria-current', i === at));
                const go = (to) => { at = (to + dots.length) % dots.length; strip.scrollTo({ left: Math.abs(strip.clientWidth * at) * (getComputedStyle(strip).direction === 'rtl' ? -1 : 1) }); mark(); };
                dots.forEach((dot, i) => dot.addEventListener('click', () => go(i)));
                strip.addEventListener('scroll', () => { at = Math.round(Math.abs(strip.scrollLeft) / strip.clientWidth); mark(); }, { passive: true });
                // Nothing moves by itself for someone who asked for less movement, or while they look or point at it.
                ['pointerenter', 'focusin'].forEach((type) => box.addEventListener(type, () => held = true));
                ['pointerleave', 'focusout'].forEach((type) => box.addEventListener(type, () => held = false));
                if (!matchMedia('(prefers-reduced-motion: reduce)').matches) setInterval(() => { if (!held && !document.hidden) go(at + 1); }, 6000);
                box.querySelector('.dots').hidden = false;
                mark();
            }));
        </script>
    @endonce
@endif
