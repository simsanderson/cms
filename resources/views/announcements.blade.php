@php($announcements = \App\Models\Announcement::current())
@foreach ($announcements->where('place', 'strip') as $one)
    <div class="announce" role="region" aria-label="{{ __('Announcement') }}" data-seen="{{ $one->seenKey() }}" style="background: {{ \App\Support\Colors::hex($one->color) }}">
        <p>{!! nl2br(e(\App\Support\Own::t($one->message))) !!}
            @if ($one->link_url) <a href="{{ $one->link_url }}">{{ \App\Support\Own::t($one->link_label) ?: __('Read more') }}</a> @endif
        </p>
        <button type="button" data-close title="{{ __('Close') }}" aria-label="{{ __('Close') }}">&times;</button>
    </div>
@endforeach
@foreach ($announcements->where('place', 'modal') as $one)
    <dialog class="announce-modal" data-seen="{{ $one->seenKey() }}" aria-label="{{ __('Announcement') }}" style="border-top: 6px solid {{ \App\Support\Colors::hex($one->color) }}">
        <p>{!! nl2br(e(\App\Support\Own::t($one->message))) !!}</p>
        <div>
            <button type="button" data-close>{{ __('Close') }}</button>
            @if ($one->link_url)<a href="{{ $one->link_url }}" data-close style="background: {{ \App\Support\Colors::hex($one->color) }}">{{ \App\Support\Own::t($one->link_label) ?: __('Read more') }}</a>@endif
        </div>
    </dialog>
@endforeach
@if ($announcements->isNotEmpty())
<script>
    // What someone has closed stays closed on their device.
    document.querySelectorAll('[data-seen]').forEach((box) => {
        const key = box.dataset.seen;
        const seen = () => { try { return localStorage.getItem(key); } catch { return null; } };
        if (seen()) return box.remove();
        const done = () => { try { localStorage.setItem(key, '1'); } catch {} };
        box.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', () => { done(); box.tagName === 'DIALOG' ? box.close() : box.remove(); }));
        // One pop-up at a visit; the next one waits its turn.
        if (box.tagName === 'DIALOG') { box.addEventListener('cancel', done); if (! document.querySelector('dialog.announce-modal[open]')) box.showModal(); }
    });
</script>
@endif
