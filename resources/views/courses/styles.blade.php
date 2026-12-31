<style>
    @view-transition { navigation: auto; }
    main.blocks:has(.learn) .blk > .in, main.blocks:has(.course-page) .blk > .in { max-width: 80rem; }
    .learn { display: grid; gap: var(--space-5); align-items: start; }
    @media (min-width: 60rem) {
        .learn { grid-template-columns: 20rem minmax(0, 1fr); gap: var(--space-6); }
        .side { position: sticky; top: var(--space-4); max-height: calc(100vh - 2 * var(--space-4)); overflow-y: auto; }
        .side > summary { pointer-events: none; }
    }
    .side, .card-box { background: var(--color-surface); border: 1px solid var(--color-line); border-radius: var(--corner-small); box-shadow: var(--shadow-raised); }
    .side > summary { display: flex; justify-content: space-between; gap: var(--space-3); padding: var(--space-3) var(--space-4); font-weight: 700; cursor: pointer; }
    .side-course { margin: 0; padding: 0 var(--space-4); font-size: var(--text-small); }
    .side .meter { padding: var(--space-2) var(--space-4) var(--space-3); }
    .side-award { display: flex; align-items: center; gap: var(--space-2); padding: var(--space-3) var(--space-4); margin: 0; border-top: 1px solid var(--color-line); }
    .curriculum { list-style: none; margin: 0; padding: 0; }
    .curriculum li { border-top: 1px solid var(--color-line); margin: 0; }
    .curriculum .part { padding: var(--space-3) var(--space-4) .4rem; font-weight: 700; font-size: .9em; }
    .curriculum .row { display: flex; align-items: center; gap: var(--space-3); padding: .65rem var(--space-4); color: inherit; text-decoration: none; border-inline-start: 3px solid transparent; transition: background-color .2s, border-color .2s; }
    .curriculum a.row:hover { background: color-mix(in srgb, var(--color-accent) 12%, transparent); }
    .curriculum .here .row { background: color-mix(in srgb, var(--color-accent) 20%, transparent); border-inline-start-color: var(--color-accent); font-weight: 700; }
    .curriculum .work .row { padding-inline-start: var(--space-6); font-size: var(--text-small); }
    .curriculum .shut { opacity: .55; }
    .curriculum .what { flex: 1; }
    .curriculum .state { display: inline-flex; align-items: center; justify-content: center; width: 1.75rem; height: 1.75rem; border-radius: 50%; border: 2px solid var(--color-line); flex: none; }
    .curriculum .done .state { background: var(--color-accent); border-color: var(--color-accent); color: var(--color-on-accent, #fff); }
    .ico { width: 1rem; height: 1rem; flex: none; }
    .length { color: var(--color-muted); font-size: var(--text-tiny); white-space: nowrap; font-weight: 400; }
    .meter { display: flex; align-items: center; gap: var(--space-3); }
    .meter-track { flex: 1; height: .5rem; border-radius: 1rem; background: color-mix(in srgb, var(--color-text) 14%, transparent); overflow: hidden; }
    .meter-track span { display: block; height: 100%; background: var(--color-accent); border-radius: 1rem; animation: meter .8s ease-out; }
    .meter-said { font-size: var(--text-tiny); white-space: nowrap; }
    @keyframes meter { from { width: 0; } }
    .stage { min-width: 0; animation: arrive .35s ease-out; }
    @keyframes arrive { from { opacity: 0; transform: translateY(.5rem); } }
    .stage > :first-child { margin-top: 0; }
    .lesson .player { border-radius: var(--corner-small); overflow: hidden; background: #000; box-shadow: var(--shadow-raised); margin-block: var(--space-4); }
    .lesson .player iframe, .lesson .player video { margin: 0; max-height: 72vh; }
    .files { list-style: none; padding: 0; display: grid; gap: var(--space-3); }
    .files li { margin: 0; padding: var(--space-3) var(--space-4); }
    .file-line { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3); }
    .file-line a { flex: 1; }
    .file-kind { font-size: var(--text-tiny); font-weight: 700; padding: .15rem .5rem; border-radius: var(--corner-small); border: 1px solid var(--color-line); }
    .files iframe { display: block; width: 100%; height: 75vh; aspect-ratio: auto; border: 0; margin: var(--space-3) 0 0; background: #fff; }
    @media (max-width: 40rem) { .files details { display: none; } }
    .steps { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-3); position: sticky; bottom: 0; z-index: 5; padding: var(--space-3) var(--space-4); margin-block: var(--space-5) 0; background: var(--color-surface); border: 1px solid var(--color-line); border-radius: var(--corner-small); box-shadow: var(--shadow-raised); }
    .steps form { margin: 0; flex: 1 1 14rem; min-width: 0; max-width: none; text-align: center; }
    .steps p { margin: 0 0 var(--space-2); }
    .steps .prev, .steps .next { min-width: 6rem; text-decoration: none; }
    .steps .next { margin-inline-start: auto; text-align: end; }
    .big-button { display: inline-block; padding: .7rem 1.4rem; border-radius: var(--button-corner); background: var(--color-accent); color: var(--color-on-accent, #fff); font-weight: var(--button-weight); text-decoration: none; transition: transform .15s, box-shadow .15s; }
    .big-button:hover { transform: translateY(-1px); box-shadow: var(--shadow-raised); }
    .course-head { display: grid; gap: var(--space-5); align-items: start; }
    @media (min-width: 60rem) { .course-head { grid-template-columns: minmax(0, 1fr) 22rem; } }
    .course-card { padding: var(--space-4); display: grid; gap: var(--space-3); }
    /* On a phone the way in comes before the long list of lessons. */
    @media (max-width: 59.99rem) { .course-card { order: -1; } }
    .cart .meter { flex: 1 0 100%; max-width: 24rem; }
    .course-card img { width: 100%; aspect-ratio: 16 / 9; object-fit: cover; border-radius: var(--corner-small); }
    .course-card > * { margin: 0; }
    .course-card .big-button { text-align: center; }
    .facts { list-style: none; padding: 0; display: grid; gap: var(--space-2); font-size: var(--text-small); }
    .facts li { display: flex; align-items: center; gap: var(--space-2); margin: 0; }
    .congratulations { text-align: center; padding: var(--space-6) var(--space-4); margin-block: var(--space-4); border-top: 4px solid var(--color-accent); animation: arrive .5s ease-out; }
    .congratulations .ico { width: 3.5rem; height: 3.5rem; color: var(--color-accent); }
    .congratulations h2 { margin-block: var(--space-3); }
    @media (prefers-reduced-motion: reduce) { .stage, .congratulations, .meter-track span { animation: none; } @view-transition { navigation: none; } }
</style>
