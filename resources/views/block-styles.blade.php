{{-- How blocks look. The public page and the builder's preview both use this. Screen sizes: tablet up to 64rem, phone up to 40rem. --}}
<style>
    .sr { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
    main.blocks { max-width: none; padding-inline: 0; }
    main.blocks > h1, main.blocks > .lead { max-width: var(--width-content); margin-inline: auto; padding-inline: var(--space-5); }
    .blk { padding-block: var(--space-3); }
    /* What follows a post or product: read next, comments, reviews. */
    .blk.after .card-box { margin-top: var(--space-6); padding-top: var(--space-4); border-top: 1px solid var(--color-line); }
    .blk > .in { max-width: var(--width-content); margin-inline: auto; padding-inline: var(--space-5); }
    .blk .blk > .in { max-width: none; padding-inline: 0; }
    .blk .in > :first-child { margin-top: 0; }
    .blk .in > :last-child { margin-bottom: 0; }
    .blk figure { margin: 0; }
    .blk figcaption, .blk .role { color: var(--color-muted); font-size: var(--text-tiny); }
    .blk .lines { white-space: pre-line; }
    .blk img.small { max-width: min(100%, 14rem); }
    .blk mark { background: none; color: var(--color-accent); }
    /* A section's picture sits faintly behind its words, over its colour. */
    .blk-section:has(> .in > .behind) { position: relative; isolation: isolate; }
    .blk .in > img.behind { position: absolute; inset: 0; width: 100%; height: 100%; margin: 0; object-fit: cover; opacity: .18; z-index: -1; pointer-events: none; }
    .blk .blk-section.bg-accent, .blk .blk-section.bg-panel, .blk .blk-section.bg-tint { border-radius: var(--corner-large); }
    .blk .blk.blk-section.bg-accent > .in, .blk .blk.blk-section.bg-panel > .in, .blk .blk.blk-section.bg-tint > .in, .blk .blk.blk-section.bg-dark > .in { padding-inline: var(--space-5); }
    .blk .blk-section.bg-panel { box-shadow: var(--shadow-raised); border-top: 2px solid var(--color-accent); }
    .blk hr { border: 0; border-top: 1px solid var(--color-line); }
    .blk-columns > .in > .grid { display: grid; gap: var(--space-5); }
    .columns-2 > .in > .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .columns-3 > .in > .grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .columns-4 > .in > .grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .blk .buttons { display: flex; flex-wrap: wrap; gap: var(--space-3); }
    .blk a.button { display: inline-block; padding: var(--button-space); border: var(--button-line) solid var(--color-accent); border-radius: var(--button-corner); background: var(--color-accent); color: var(--color-on-accent); font-weight: var(--button-weight); text-decoration: none; }
    .blk a.button.outline { background: none; color: inherit; }
    .slides { position: relative; }
    .slides .strip a { display: block; width: 100%; height: 100%; }
    .slides .strip { display: flex; overflow-y: hidden; overflow-x: auto; scroll-snap-type: x mandatory; scroll-behavior: smooth; scrollbar-width: none; }
    .slides .strip > div { flex: 0 0 100%; scroll-snap-align: start; display: grid; place-items: center; }
    .slides img { display: block; width: 100%; height: auto; }
    .slides .dots { position: absolute; inset-inline: 0; bottom: var(--space-3); display: flex; justify-content: center; gap: var(--space-2); }
    .slides .dots[hidden] { display: none; }
    .slides .dots button { width: .9rem; height: .9rem; padding: 0; border: 2px solid #fff; border-radius: 50%; background: none; box-shadow: 0 0 3px #000a; cursor: pointer; }
    .slides .dots button[aria-current=true] { background: #fff; }
    @@media (prefers-reduced-motion: reduce) { .slides .strip { scroll-behavior: auto; } }
    .eyebrow { margin: 0 0 var(--space-2); font-size: var(--text-tiny); text-transform: uppercase; letter-spacing: .15em; color: var(--color-accent); }
    .eyebrow + h1, .eyebrow + h2, .eyebrow + h3 { margin-top: 0; }
    .intro { color: var(--color-muted); }
    .quote { margin: 0; text-align: start; padding: var(--space-4) var(--space-5); background: var(--color-tint); border-inline-start: 3px solid var(--color-accent); border-radius: var(--corner-small); }
    .bg-tint .quote { background: var(--color-background); }
    .blk .quote blockquote { margin: 0; padding: 0; border: 0; font-style: italic; }
    .quote figcaption strong { display: inline-block; margin-inline-end: var(--space-3); }
    .blk .card .mark { display: inline-block; margin-bottom: var(--space-3); padding: var(--space-1) var(--space-3); border-radius: var(--corner-small); background: var(--color-accent); color: var(--color-on-accent); font-family: var(--font-heading); font-weight: var(--text-heading-weight); text-transform: uppercase; letter-spacing: .08em; }
    .blk .card h3 { margin-top: 0; }
    .blk .cards-numbered .card .mark { display: block; padding: 0; margin: 0; background: none; color: var(--color-accent); opacity: .35; font-size: var(--text-h1); }
    .blk .cards-rows .card { display: flex; gap: var(--space-4); align-items: center; text-align: start; }
    .blk .cards-rows .card .mark { flex: none; min-width: 3.5rem; margin: 0; background: none; color: var(--color-accent); text-align: center; font-size: var(--text-h1); }
    .blk .cards-rows .card h3 { margin-bottom: var(--space-1); }
    .blk .cards-rows .card p { margin: 0; }
    .blk .steps.steps-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(16rem, 1fr)); gap: var(--space-3); }
    .blk .steps.steps-grid li { margin: 0; padding: var(--space-3) var(--space-3) var(--space-3) 3.5rem; border: 1px solid var(--color-line); border-radius: var(--corner-small); background: var(--color-surface); }
    .blk .steps.steps-grid li::before { inset-inline-start: var(--space-2); top: var(--space-2); }
    .blk .steps.steps-grid li strong { font-weight: 400; }
    .blk .cards.cards-rows { grid-template-columns: minmax(0, 1fr); }
    /* A page that opens or closes with a band of its own meets the header and footer. */
    main.blocks:has(> .blk-section:first-child, > .blk-slideshow:first-child) { padding-top: 0; }
    main.blocks:has(> .blk-section:last-child) { padding-bottom: 0; }
    .audio audio { display: block; width: 100%; }
    .blk .audio figcaption { font-size: var(--text-size); color: var(--color-text); margin-bottom: var(--space-2); }
    .audio figcaption span { display: block; color: var(--color-muted); font-size: var(--text-tiny); }
    .video { display: block; width: 100%; aspect-ratio: 16 / 9; height: auto; border: 0; }
    .hero { display: grid; }
    .hero > div { padding-block: var(--space-6); }
    .hero.pictured > * { grid-area: 1 / 1; }
    .hero.pictured > img { width: 100%; height: 100%; max-height: 36rem; min-height: 18rem; object-fit: cover; border-radius: var(--corner-large); }
    .hero.pictured > div { align-self: center; padding: var(--space-6) var(--space-5); color: #fff; text-shadow: 0 1px 6px #000c; background: #00000073; border-radius: var(--corner-large); height: 100%; box-sizing: border-box; display: grid; align-content: center; }
    .hero h2 { margin: 0; font-size: var(--text-h1); }
    .cards { display: grid; gap: var(--space-4); grid-template-columns: repeat(auto-fit, minmax(13rem, 1fr)); }
    .cards.per-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .cards.per-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .cards.per-4 { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    @@media (max-width: 48rem) { .cards.per-2, .cards.per-3, .cards.per-4 { grid-template-columns: minmax(0, 1fr); } }
    .pdf-pages { max-width: 56rem; margin-inline: auto; }
    .blk .card { margin: 0; padding: var(--space-4); border: 1px solid var(--color-line); border-radius: var(--corner-large); background: var(--color-surface); color: var(--color-text); }
    .blk .card img { display: block; width: 100%; border-radius: var(--corner-small); }
    .blk .card.person img { aspect-ratio: 1; object-fit: cover; }
    .gallery { display: grid; gap: var(--space-3); grid-template-columns: repeat(var(--across, 3), minmax(0, 1fr)); }
    .gallery.across-2 { --across: 2; } .gallery.across-4 { --across: 4; }
    .gallery figure { margin: 0; }
    .gallery img { display: block; width: 100%; aspect-ratio: 1; object-fit: cover; border-radius: var(--corner-small); }
    .gallery figcaption { font-size: var(--text-small); margin-top: var(--space-1, .25rem); }
    @media (max-width: 40rem) { .gallery { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    dialog.viewer { width: 100vw; height: 100vh; max-width: 100vw; max-height: 100vh; margin: 0; padding: 3rem .5rem; box-sizing: border-box; border: 0; background: rgb(0 0 0 / .92); color: #fff; }
    dialog.viewer[open] { display: flex; align-items: center; justify-content: space-between; gap: .5rem; }
    dialog.viewer figure { flex: 1; min-width: 0; margin: 0; text-align: center; }
    dialog.viewer img { max-width: 100%; max-height: calc(100vh - 8rem); }
    dialog.viewer button { flex: none; width: 2.75rem; height: 2.75rem; border: 0; border-radius: 50%; background: rgb(255 255 255 / .15); color: #fff; font-size: 1.5rem; cursor: pointer; }
    dialog.viewer [data-close] { position: absolute; top: .5rem; inset-inline-end: .5rem; font-size: 1.1rem; }
    .blk blockquote footer { font-weight: var(--button-weight); border: 0; margin: 0; padding: 0; max-width: none; }
    .steps { list-style: none; padding: 0; counter-reset: step; }
    .steps li { counter-increment: step; position: relative; padding-inline-start: 3rem; margin-block: var(--space-4); text-align: start; }
    .steps li::before { content: counter(step); position: absolute; inset-inline-start: 0; top: 0; display: grid; place-items: center; width: 2rem; height: 2rem; border-radius: 50%; background: var(--color-accent); color: var(--color-on-accent); font-weight: 700; }
    .steps p { margin: var(--space-1) 0 0; }
    .question { border-bottom: 1px solid var(--color-line); padding-block: var(--space-3); text-align: start; }
    .question summary { cursor: pointer; font-weight: var(--button-weight); }
    .downloads { border: 1px solid var(--color-line); border-radius: var(--corner-small); background: var(--color-field); text-align: start; }
    .downloads summary { cursor: pointer; padding: var(--space-3) var(--space-4); font-weight: var(--button-weight); }
    .downloads .count { margin-inline-start: var(--space-2); color: var(--color-muted); font-size: var(--text-tiny); font-weight: 400; }
    .downloads ul { list-style: none; margin: 0; padding: 0; }
    .downloads li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); margin: 0; padding: var(--space-2) var(--space-4); border-top: 1px solid var(--color-line); }
    .downloads li a { flex: none; border: 1px solid var(--color-accent); border-radius: var(--button-corner); padding: .25rem .75rem; font-size: var(--text-tiny); text-decoration: none; }
    .numbers { display: flex; flex-wrap: wrap; justify-content: center; gap: var(--space-6); text-align: center; }
    .numbers dt { font-size: var(--text-h1); font-weight: var(--text-heading-weight); }
    .numbers dd { margin: 0; }
    .times > div { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-3); border-bottom: 1px solid var(--color-line); padding-block: var(--space-2); }
    .times dt { font-weight: var(--button-weight); }
    .times dd { margin: 0; }
    .checkout-steps { list-style: none; padding: 0; display: flex; flex-wrap: wrap; justify-content: center; gap: var(--space-5); color: var(--color-muted); }
    .checkout-steps li span { display: inline-grid; place-items: center; width: 1.7rem; height: 1.7rem; border: 2px solid; border-radius: 50%; font-weight: 700; }
    .checkout-steps [aria-current] { color: var(--color-text); font-weight: 700; }
    .checkout-steps [aria-current] span { background: var(--color-accent); border-color: var(--color-accent); color: var(--color-on-accent); }
    .outline .length { color: var(--color-muted); font-size: var(--text-tiny); margin-inline-start: var(--space-2); }
    .chips { display: flex; flex-wrap: wrap; justify-content: center; gap: var(--space-2); margin-top: var(--space-4); }
    .chips a { border: 1px solid var(--color-line); border-radius: 999px; padding: var(--space-1) var(--space-4); text-decoration: none; background: var(--color-surface); color: var(--color-text); }
    .chips a[aria-current] { background: var(--color-accent); border-color: var(--color-accent); color: var(--color-on-accent); }
    .chips span { opacity: .7; font-size: var(--text-tiny); }
    /* Words in a full-width row still keep off the edges of the screen. */
    div.blk.blk-give > .in, div.blk.blk-help > .in, div.blk.blk-course-search > .in, div.blk.blk-numbers > .in { padding-inline: var(--space-5); }
    .helpline .phone { font-size: var(--text-h2); font-weight: 700; }
    .blk a.callbar, a.callbar { position: fixed; inset-inline-end: var(--space-4); bottom: var(--space-4); z-index: 30; padding: var(--space-3) var(--space-5); border-radius: 999px; background: var(--color-accent); color: var(--color-on-accent); border: 2px solid var(--color-on-accent); font-weight: 700; text-decoration: none; box-shadow: var(--shadow-raised); }
    body:has(.callbar) { padding-bottom: 4.5rem; }
    @@media (max-width: 40rem) { .blk a.callbar, a.callbar { inset-inline: var(--space-4); text-align: center; } }
    .blk.bg-accent .button { background: var(--color-on-accent); border-color: var(--color-on-accent); color: var(--color-accent); }
    .blk.bg-accent .button.outline { background: none; color: inherit; }
@foreach (['' => null, 't-' => '64rem', 'p-' => '40rem'] as $p => $max)
    @if ($max)@@media (max-width: {{ $max }}) {@endif
    .{{ $p }}s-none { padding-block: 0; }
    .{{ $p }}s-small { padding-block: var(--space-2); }
    .{{ $p }}s-medium { padding-block: var(--space-5); }
    .{{ $p }}s-large { padding-block: var(--space-6); }
    .{{ $p }}s-huge { padding-block: clamp(2rem, 6vw, 4rem); }
    .{{ $p }}a-start { text-align: start; }
    .{{ $p }}a-center { text-align: center; }
    .{{ $p }}a-end { text-align: end; }
    .{{ $p }}a-start .buttons { justify-content: flex-start; }
    .{{ $p }}a-center .buttons, .{{ $p }}a-center nav > ul { justify-content: center; }
    .{{ $p }}a-end .buttons { justify-content: flex-end; }
    .{{ $p }}bg-none { background: none; color: inherit; }
    .{{ $p }}bg-tint { background: var(--color-tint); color: var(--color-text); }
    .{{ $p }}bg-panel { background: var(--color-surface); color: var(--color-text); }
    .{{ $p }}bg-accent { background: var(--color-accent); color: var(--color-on-accent); }
    .{{ $p }}bg-accent a:not(.button) { color: inherit; }
    .blk.{{ $p }}bg-accent .intro, .blk.{{ $p }}bg-accent .eyebrow { color: inherit; }
    .blk .blk.{{ $p }}bg-tint > .in, .blk .blk.{{ $p }}bg-panel > .in, .blk .blk.{{ $p }}bg-accent > .in { padding-inline: var(--space-4); }
    .{{ $p }}bg-dark { background: linear-gradient(170deg, var(--color-dark, #1f2d3d), color-mix(in srgb, var(--color-dark, #1f2d3d) 65%, #5b83ab)); color: var(--color-on-dark, #fff); }
    .{{ $p }}bg-dark a:not(.button) { color: var(--color-accent); }
    .blk.{{ $p }}bg-dark .intro, .blk.{{ $p }}bg-dark .eyebrow { color: inherit; }
    .{{ $p }}bg-dark .cards .card { background: none; border: 0; box-shadow: none; padding-inline: 0; text-align: start; color: inherit; }
    .blk .blk.{{ $p }}bg-dark > .in { padding-inline: var(--space-4); }
    footer .{{ $p }}bg-dark .col { border-inline-start: 2px solid var(--color-accent); padding-inline-start: var(--space-4); }
    .blk.{{ $p }}w-content > .in { max-width: var(--width-content); padding-inline: var(--space-5); }
    .blk.{{ $p }}w-wide > .in { max-width: var(--width-wide); padding-inline: var(--space-5); }
    .blk.{{ $p }}w-full > .in { max-width: none; padding-inline: 0; }
    /* Inside a section or column the chosen width still holds, centred, with no second margin at the sides. */
    .blk .blk.{{ $p }}w-content > .in, .blk .blk.{{ $p }}w-wide > .in { padding-inline: 0; margin-inline: auto; }
    .blk.{{ $p }}c-1 > .in > .grid { grid-template-columns: minmax(0, 1fr); }
    .blk.{{ $p }}c-2 > .in > .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    .blk.{{ $p }}c-3 > .in > .grid { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    .blk.{{ $p }}c-4 > .in > .grid { grid-template-columns: repeat(4, minmax(0, 1fr)); }
    .{{ $p }}h-yes { display: none; }
    .{{ $p }}h-no { display: block; }
    @if ($p === 'p-').blk-columns > .in > .grid { grid-template-columns: minmax(0, 1fr); }
    .blk.p-c-2 > .in > .grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }@endif
    @if ($max)}@endif
@endforeach
</style>
{{-- The theme's own layout, over the common rules. A file of ours, never anything typed. --}}
<style>{!! \App\Services\Theme::sheet() !!}</style>
<style>.promo{text-align:center;margin-inline:auto}.promo small{display:block;opacity:.6}.promo img{max-width:100%;height:auto}.ad-place{border:1px dashed;padding:1rem;text-align:center}</style>
