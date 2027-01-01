@php($pictures = array_filter($p['items'], fn (array $one) => filled($one['image'])))
@if ($pictures)
    {{-- Each is a link to the picture itself, so it opens without the script too. --}}
    <div class="gallery across-{{ (int) ($p['across'] ?: 3) }}" data-gallery>
        @foreach ($pictures as $i => $one)
            <figure>
                <a href="{{ $one['image'] }}"><img{{ $picture("items.$i.image") }} src="{{ $one['image'] }}" alt="{{ $one['alt'] }}" loading="lazy"></a>
                @if ($show($one['caption']))<figcaption{{ $at("items.$i.caption") }}>{{ $one['caption'] }}</figcaption>@endif
            </figure>
        @endforeach
    </div>
    @once
        <dialog class="viewer" aria-label="{{ __('Photo gallery') }}">
            <button type="button" data-close aria-label="{{ __('Close') }}">&#10005;</button>
            <button type="button" data-step="-1" aria-label="{{ __('Previous picture') }}">&#8249;</button>
            <figure><img alt=""><figcaption></figcaption></figure>
            <button type="button" data-step="1" aria-label="{{ __('Next picture') }}">&#8250;</button>
        </dialog>
        <script>
            addEventListener('DOMContentLoaded', () => {
                const box = document.querySelector('dialog.viewer'), shown = box.querySelector('img'), words = box.querySelector('figcaption');
                let links = [], at = 0;
                const go = (to) => {
                    at = (to + links.length) % links.length;
                    shown.src = links[at].getAttribute('href');
                    shown.alt = links[at].querySelector('img').alt;
                    words.textContent = links[at].parentElement.querySelector('figcaption')?.textContent ?? '';
                };
                document.querySelectorAll('[data-gallery]').forEach((gallery) => gallery.addEventListener('click', (event) => {
                    const link = event.target.closest('a');
                    if (!link || !box.showModal) return;
                    event.preventDefault();
                    links = [...gallery.querySelectorAll('a')];
                    box.querySelectorAll('[data-step]').forEach((button) => button.hidden = links.length < 2);
                    go(links.indexOf(link));
                    box.showModal();
                }));
                box.addEventListener('click', (event) => {
                    const step = event.target.closest('[data-step]');
                    if (step) go(at + Number(step.dataset.step));
                    else if (event.target === box || event.target.closest('[data-close]')) box.close();
                });
                box.addEventListener('keydown', (event) => {
                    if (event.key === 'ArrowLeft') go(at - 1);
                    if (event.key === 'ArrowRight') go(at + 1);
                });
            });
        </script>
    @endonce
@endif
