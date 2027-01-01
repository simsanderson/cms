{{-- How public pages look. The builder's preview uses the same. --}}
    <style>
        @foreach (\App\Models\Media::focalPoints() as $end => $place)
        img[src$="{{ $end }}"] { object-position: {{ $place }}; }
        @endforeach
        html { background: var(--color-surround, var(--color-background)); }
        /* A page narrower than the window stands on the surround colour. */
        body { max-width: var(--width-page, 100%); margin-inline: auto !important; min-height: 100vh; }
        body { margin: 0; background: var(--color-background); color: var(--color-text); font: var(--text-size)/var(--text-line) var(--font-body); }
        a { color: var(--color-link); }
        header, main, footer { max-width: var(--width-content); margin: 0 auto; padding: var(--space-4) var(--space-5); }
        header, footer { max-width: var(--width-header, var(--width-content)); }
        header { display: flex; flex-wrap: wrap; gap: var(--space-3); align-items: center; }
        /* A colour set for the header or footer reaches both edges of the screen. */
        header { color: var(--color-on-header, inherit); position: relative; z-index: 40; }
        /* Painted outside the box, so nothing is cut off and nothing scrolls sideways. */
        header::before, footer::before { content: ""; position: absolute; inset: 0; z-index: -1; border-image: conic-gradient(var(--color-header, transparent) 0 0) fill 0 / / 0 100vmax; }
        footer { position: relative; isolation: isolate; }
        footer::before { border-image-source: conic-gradient(var(--color-footer, transparent) 0 0); }
        header .name { color: inherit; font-family: var(--font-heading); font-weight: var(--text-heading-weight); text-decoration: none; margin-inline-end: auto; }
        header nav a, footer a { color: inherit; }
        .avatar { display: inline-flex; align-items: center; justify-content: center; width: 2.4rem; height: 2.4rem; border-radius: 50%; object-fit: cover; background: var(--color-accent); color: var(--color-on-accent, #fff); font-size: var(--text-small); font-weight: 700; flex: none; }
        .language-menu { position: relative; display: inline-block; }
        footer .language-menu ul { top: auto; bottom: calc(100% + var(--space-2)); inset-inline: auto; inset-inline-start: 50%; translate: -50%; }
        .language-menu summary { list-style: none; cursor: pointer; display: inline-flex; align-items: center; gap: .35rem; padding: .3rem .65rem; border: 1px solid var(--color-line); border-radius: 2rem; font-size: var(--text-small); line-height: 1.4; }
        .language-menu summary::-webkit-details-marker { display: none; }
        .language-menu summary::after { content: ""; width: .35rem; height: .35rem; border: solid currentColor; border-width: 0 1.5px 1.5px 0; transform: rotate(45deg) translateY(-2px); }
        .language-menu summary:hover, .language-menu[open] summary { border-color: var(--color-accent); }
        .language-menu ul { position: absolute; top: calc(100% + var(--space-2)); inset-inline-end: 0; z-index: 60; min-width: 10rem; margin: 0; padding: var(--space-2) 0; list-style: none; background: linear-gradient(var(--color-header, transparent), var(--color-header, transparent)), var(--color-surface); color: var(--color-on-header, var(--color-text)); border: 1px solid var(--color-line); border-top: 3px solid var(--color-accent); border-radius: 0 0 var(--corner-small) var(--corner-small); box-shadow: var(--shadow-raised); text-align: start; font-weight: 400; font-size: var(--text-small); }
        .language-menu ul a { display: block; padding: .5rem var(--space-4); color: inherit; text-decoration: none; }
        .language-menu ul a:hover { background: color-mix(in srgb, var(--color-accent) 22%, transparent); }
        .language-menu ul a[aria-current] { font-weight: 700; }
        .language-menu .short { display: none; }
        @media (max-width: 40rem) {
            .language-menu .full { display: none; }
            .language-menu .short { display: inline; }
            .language-menu summary { padding: .3rem .45rem; }
            .language-menu summary svg { display: none; }
        }
        .account-menu { position: relative; }
        .account-menu summary { list-style: none; cursor: pointer; display: flex; border-radius: 50%; }
        .account-menu summary::-webkit-details-marker { display: none; }
        .account-menu > div { position: absolute; top: calc(100% + var(--space-2)); inset-inline-end: 0; z-index: 60; width: max-content; min-width: 14rem; max-width: 85vw; box-sizing: border-box; padding: var(--space-2) 0; background: linear-gradient(var(--color-header, transparent), var(--color-header, transparent)), var(--color-surface); color: var(--color-on-header, var(--color-text)); border: 1px solid var(--color-line); border-top: 3px solid var(--color-accent); border-radius: 0 0 var(--corner-small) var(--corner-small); box-shadow: var(--shadow-raised); text-align: start; font-weight: 400; font-size: var(--text-small); white-space: normal; }
        .account-menu p { margin: 0 0 var(--space-2); padding: var(--space-2) var(--space-4); border-bottom: 1px solid var(--color-line); overflow-wrap: anywhere; }
        .account-menu > div a, .account-menu .signout button, header .account-menu .signout button { display: block; width: 100%; box-sizing: border-box; padding: .5rem var(--space-4); text-align: start; color: inherit; text-decoration: none; }
        .account-menu > div a:hover, .account-menu .signout button:hover { background: color-mix(in srgb, var(--color-accent) 22%, transparent); }
        .my-picture { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4); }
        .my-picture .avatar { width: 5rem; height: 5rem; font-size: 1.5rem; }
        .menu a { text-decoration: none; }
        .menu a:hover { text-decoration: underline; }
        .signout { margin: 0; }
        .signout button, header .signout button { font: inherit; font-weight: inherit; background: none; border: 0; padding: 0; color: inherit; cursor: pointer; text-decoration: underline; }
        header nav:not(.menu) a { margin-inline-start: var(--space-2); }
        nav ul { list-style: none; margin: 0; padding: 0; }
        .cta { display: flex; flex-wrap: wrap; gap: var(--space-2); flex: none; max-width: 100%; }
        .member-number { font-weight: 700; white-space: nowrap; }
        .cta .btn, header .cta .signout .btn { display: inline-block; font: inherit; font-weight: var(--button-weight); font-size: var(--text-small); line-height: 1.4; padding: .3rem .85rem; border: var(--button-line) solid; border-radius: var(--button-corner); color: inherit; text-decoration: none; cursor: pointer; background: none; }
        header .sign-in svg { display: none; }
        /* On a phone the way in is a small person, so the header stays on one line. */
        @media (max-width: 40rem) {
            header .sign-in { order: 1; }
            header .sign-in .btn { display: inline-flex; align-items: center; justify-content: center; width: 2rem; height: 2rem; padding: 0; border-color: transparent; }
            header .sign-in svg { display: block; }
            header .sign-in span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
        }
        .announce { display: flex; gap: var(--space-3); align-items: center; justify-content: center; color: #fff; padding: .45rem var(--space-4); text-align: center; }
        .announce p { margin: 0; }
        .announce a { color: #fff; font-weight: 700; white-space: nowrap; }
        .announce button, header .announce button { flex: none; background: none; border: 0; color: #fff; font-size: 1.4rem; line-height: 1; cursor: pointer; }
        .announce-modal { width: min(28rem, calc(100vw - 3rem)); border: 1px solid var(--color-line); border-radius: var(--corner-large); padding: var(--space-5); background: var(--color-surface); color: var(--color-text); box-shadow: var(--shadow-raised); }
        .announce-modal::backdrop { background: var(--color-backdrop, #0008); }
        .announce-modal div { display: flex; gap: .6rem; justify-content: flex-end; }
        .announce-modal button, .announce-modal a { font: inherit; border: 1px solid var(--color-line); border-radius: var(--button-corner); padding: .35rem .9rem; background: none; color: inherit; cursor: pointer; text-decoration: none; }
        .announce-modal a { color: #fff; border: 0; font-weight: var(--button-weight); }
        header .name { flex: none; }
        .menu { flex: 1 1 0; min-width: 5.5rem; }
        /* Room between the logo and the first link, however full the line is. */
        @media (min-width: 40.01rem) { .menu { margin-inline-start: var(--space-5); } }
        .menu.capitals > ul > li > a, .menu.capitals > ul > li > details > summary { text-transform: uppercase; font-size: .8em; letter-spacing: .03em; color: var(--color-accent); text-decoration: none; }
        .menu > ul { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: var(--space-1) var(--space-4); }
        /* The script keeps one line and moves the rest under More; without it the links wrap. */
        .menu.fit > ul { flex-wrap: nowrap; }
        .menu li { display: flex; align-items: center; gap: .2rem; position: relative; white-space: nowrap; }
        .menu li[hidden], .burger, .menu .drawer-close { display: none; }
        html.menu-open { overflow: hidden; }
        @keyframes drawer { from { transform: translateX(100%); } }
        [dir="rtl"] .menu.fit.open { animation-name: none; }
        @media (prefers-reduced-motion: reduce) { .menu.fit.open { animation: none; } }
        .menu summary { list-style: none; cursor: pointer; padding: .5rem .5rem; margin-block: -.5rem; }
        .menu summary::-webkit-details-marker { display: none; }
        .menu details li a, .menu details li button { display: block; padding-block: .3rem; }
        .menu details ul { position: absolute; top: 100%; inset-inline-end: 0; z-index: 10; min-width: 13rem; max-height: 70vh; overflow-y: auto; background: linear-gradient(var(--color-header, transparent), var(--color-header, transparent)), var(--color-surface); color: var(--color-on-header, var(--color-text)); border: 1px solid var(--color-line); border-top: 3px solid var(--color-accent); border-radius: 0 0 var(--corner-small) var(--corner-small); box-shadow: var(--shadow-raised); padding: var(--space-2) 0; margin: 0; list-style: none; text-align: start; }
        .menu details li { display: block; padding: 0; white-space: normal; }
        .menu details li a, .menu details li button { width: 100%; box-sizing: border-box; padding: .5rem var(--space-4); text-align: start; text-transform: none; letter-spacing: normal; }
        .menu details li a:hover, .menu details li button:hover, .menu details li a:focus-visible, .menu details li a[aria-current] { background: color-mix(in srgb, var(--color-accent) 22%, transparent); text-decoration: none; }
        /* Under More, a submenu is simply listed beneath its link. */
        .menu .more li details > summary { display: none; }
        .menu .more li details > ul { position: static; display: block; border: 0; min-width: 0; max-height: none; padding: 0 0 0 .8rem; }
        @media (max-width: 40rem) {
            .menu { flex-basis: 100%; order: 2; }
            /* The header's buttons stay on the top line beside the menu button, wrapping only when there is no room. */
            header .cta { flex: 0 1 auto; min-width: 0; justify-content: flex-end; }
            .menu > ul { justify-content: flex-start; }
            .menu li { position: static; }
            .menu details ul { inset-inline: 0; }
            /* With the script, a phone gets a button that slides the menu in from the side. */
            .menu.fit { display: none; }
            .menu.fit + .burger { display: inline-block; }
            .menu.fit.open { display: block; position: fixed; inset-block: 0; inset-inline-end: 0; z-index: 61; width: min(20rem, 85vw); box-sizing: border-box; overflow-y: auto; overscroll-behavior: contain; padding: var(--space-3) var(--space-4) var(--space-6); background: linear-gradient(var(--color-header, transparent), var(--color-header, transparent)), var(--color-surface); color: var(--color-on-header, var(--color-text)); box-shadow: var(--shadow-raised); text-align: start; animation: drawer .2s ease-out; }
            .menu-shade { position: fixed; inset: 0; z-index: 60; background: #0008; }
            .menu.fit.open .drawer-close { display: block; margin-inline-start: auto; width: 2.75rem; height: 2.75rem; padding: 0; border: 0; font-size: 1.8rem; line-height: 1; }
            .menu.fit > ul { display: block; }
            .menu.fit li:not([hidden]) { display: block; position: relative; padding: 0; white-space: normal; border-top: 1px solid var(--color-line); }
            .menu.fit li > a, .menu.fit li button:not(.drawer-close) { display: block; padding-block: .75rem; }
            .menu.fit > ul > li > a { padding-inline-end: 3rem; }
            .menu.fit details > summary { display: grid; place-items: center; position: absolute; top: 0; inset-inline-end: 0; width: 2.75rem; height: 2.75rem; margin: 0; padding: 0; }
            .menu.fit details[open] > summary { transform: rotate(180deg); }
            .menu.fit details > ul { position: static; display: block; columns: 1; min-width: 0; max-height: none; border: 0; box-shadow: none; background: none; padding: 0; padding-inline-start: 1rem; }
            .menu.fit details:not([open]) > ul { display: none; }
            .menu.fit details li { border: 0; }
            .menu.fit details li > a { padding-block: .5rem; }
        }
        footer { border-top: 1px solid var(--color-line); font-size: var(--text-small); color: var(--color-on-footer, inherit); }
        footer .copyright { color: var(--color-on-footer, var(--color-muted)); }
        footer nav > ul { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2) var(--space-6); }
        header nav a[aria-current] { font-weight: 700; text-decoration: none; }
        /* A footer that starts with a dark band meets the page with no gap or rule. */
        footer:has(> .blk-section.bg-dark:first-child) { max-width: none; padding-inline: 0; padding-top: 0; border-top: 0; }
        footer > .blk-section.bg-dark:first-child { padding-top: clamp(2rem, 6vw, 4rem); margin-top: 0; }
        body:has(footer > .blk-section.bg-dark:first-child) main.blocks { padding-bottom: 0; }
        header button, footer button { font: inherit; background: none; color: inherit; border: 1px solid var(--color-line); border-radius: var(--button-corner); padding: .25rem .6rem; cursor: pointer; }
        h1, h2, h3 { font-family: var(--font-heading); font-weight: var(--text-heading-weight); line-height: var(--text-heading-line); }
        h1 { font-size: var(--text-h1); }
        h2 { font-size: var(--text-h2); }
        h3 { font-size: var(--text-h3); }
        img, video, iframe { max-width: 100%; height: auto; }
        .date { color: var(--color-muted); font-size: var(--text-tiny); margin-top: -.5rem; }
        .shop { list-style: none; padding: 0; display: grid; gap: var(--space-5); grid-template-columns: repeat(auto-fill, minmax(13rem, 1fr)); }
        .videos { list-style: none; padding: 0; display: grid; gap: var(--space-5); grid-template-columns: repeat(auto-fill, minmax(15rem, 1fr)); }
        .videos a { display: grid; gap: var(--space-1); color: inherit; text-decoration: none; }
        .video-still { position: relative; display: grid; place-items: center; aspect-ratio: 16 / 9; background: #000; color: #fff; font-size: 2rem; border-radius: var(--corner-small); overflow: hidden; }
        .video-still img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: .75; }
        .video-still span { position: relative; }
        .video-watch { color: var(--color-link); font-weight: var(--button-weight); }
        .video-done { color: var(--color-muted); font-size: var(--text-small); font-weight: 700; }
        .video-mark p { margin: 0; font-weight: 700; }
        .library-find, .library-prices { display: flex; flex-wrap: wrap; gap: var(--space-3); align-items: end; margin-block: var(--space-4); }
        .library-find label { display: grid; gap: var(--space-1); }
        .library-find button, .library-prices button { margin-top: 0 !important; }
        .library-find label { margin-top: 0 !important; }
        .sermons { list-style: none; padding: 0; display: grid; gap: var(--space-4); }
        .sermons li { display: grid; border-bottom: 1px solid var(--color-line); padding-bottom: var(--space-4); }
        .sermons .date, .sermon .date { margin: 0; }
        .sermon audio { width: 100%; }
        .sermon iframe.sermon-pdf { width: 100%; height: 80vh; aspect-ratio: auto; background: #fff; border: 1px solid var(--color-line); }
        @media (max-width: 40rem) { .sermon iframe.sermon-pdf { display: none; } }
        .pdf-pages canvas { display: block; width: 100%; height: auto; margin-bottom: var(--space-3); border: 1px solid var(--color-line); background: #fff; }
        img.writer { max-width: 12rem; border-radius: var(--corner-small); }
        /* The calendar pages use the wide measure, with the picture beside the words. */
        main:has(.events-page), main:has(.event-page) { max-width: var(--width-wide); position: relative; padding: var(--space-6) clamp(var(--space-4), 4vw, 3.25rem); }
        main:has(.events-page) .blk > .in, main:has(.event-page) .blk > .in { max-width: none; padding-inline: clamp(var(--space-4), 4vw, 3.25rem); }
        .events-bar { display: flex; flex-wrap: wrap; align-items: stretch; gap: var(--space-2); padding: var(--space-2); background: var(--color-surface); border: 1px solid var(--color-line); }
        .events-bar input[type=search] { flex: 1 1 14rem; min-width: 0; font: inherit; padding: var(--space-2) var(--space-3); border: 0; background: none; color: var(--color-text); }
        .events-bar button, .events-turn button { font: inherit; font-size: var(--text-tiny); text-transform: uppercase; letter-spacing: .05em; padding: var(--space-2) var(--space-5); border: 0; border-radius: var(--corner-small); background: var(--color-accent); color: var(--color-on-accent); cursor: pointer; }
        .events-bar > a { align-self: center; padding: var(--space-2) var(--space-4); color: inherit; text-decoration: none; border-bottom: 2px solid transparent; }
        .events-bar > a[aria-current] { border-bottom-color: var(--color-text); }
        .events-turn { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-4); margin-block: var(--space-5); }
        .events-turn .arrow { color: inherit; text-decoration: none; font-size: 1.8rem; line-height: 1; padding-inline: var(--space-2); }
        .events-turn .arrow[aria-disabled] { opacity: .35; }
        .events-turn .today { color: inherit; text-decoration: none; font-size: var(--text-tiny); padding: var(--space-1) var(--space-3); border: 1px solid var(--color-line); border-radius: var(--corner-small); }
        .events-turn details { position: relative; }
        .events-turn summary { list-style: none; cursor: pointer; font-size: 1.75rem; font-weight: 300; }
        .events-turn summary::-webkit-details-marker { display: none; }
        .events-turn summary::after { content: ""; display: inline-block; width: .5rem; height: .5rem; margin-inline-start: .6rem; border: solid currentColor; border-width: 0 1.5px 1.5px 0; transform: translateY(-3px) rotate(45deg); }
        .events-turn details form { position: absolute; z-index: 30; top: 100%; inset-inline-start: 0; display: grid; gap: var(--space-2); width: max-content; padding: var(--space-4); background: var(--color-surface); border: 1px solid var(--color-line); box-shadow: var(--shadow-raised); }
        .events-turn input { font: inherit; display: block; }
        .event-month { display: flex; align-items: center; gap: var(--space-4); font-family: inherit; font-weight: 400; font-size: var(--text-tiny); text-transform: uppercase; letter-spacing: .2em; color: var(--color-accent); margin-block: var(--space-6) var(--space-5); }
        .event-month::after { content: ""; flex: 1; border-top: 1px solid var(--color-line); }
        .events { list-style: none; padding: 0; display: grid; gap: var(--space-6); }
        .events li { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 25.7rem); gap: 3rem; align-items: start; }
        @media (max-width: 48rem) { .events li { grid-template-columns: minmax(0, 1fr); gap: var(--space-3); } }
        .events li p, .events li h3 { margin-block: 0 var(--space-3); }
        .event-when { color: var(--color-accent); text-transform: uppercase; letter-spacing: .05em; font-size: var(--text-small); }
        .event-title { text-transform: uppercase; letter-spacing: .1em; }
        .event-title a { color: inherit; text-decoration: none; }
        .event-title a:hover { text-decoration: underline; }
        .event-where { color: var(--color-muted); font-size: var(--text-tiny); }
        .event-picture { display: block; }
        .event-picture img { display: block; width: 100%; }
        main:has(.event-page) { padding-top: 4.5rem; }
        .all-events { position: absolute; top: var(--space-5); inset-inline-start: clamp(var(--space-4), 4vw, 3.25rem); margin: 0; text-transform: uppercase; font-size: var(--text-tiny); }
        .all-events a { text-decoration: none; }
        .event-flyer img { display: block; margin-inline: auto; width: min(100%, 32.5rem); }
        .event-jump { text-align: center; }
        .event-jump a { display: inline-block; padding: var(--button-space); border-radius: var(--button-corner); background: var(--color-accent); color: var(--color-on-accent); font-weight: var(--button-weight); text-decoration: none; }
        .event-register { margin-top: var(--space-5); padding: var(--space-5); border: 1px solid var(--color-line); border-radius: var(--corner-small); scroll-margin-top: var(--space-6); }
        .event-register h2 { margin-top: 0; text-align: center; color: var(--color-accent); }
        .shop-categories { list-style: none; padding: 0; display: grid; gap: var(--space-5); grid-template-columns: repeat(auto-fill, minmax(min(16rem, 45%), 1fr)); text-align: center; }
        .shop-categories a { display: block; color: inherit; text-decoration: none; font-weight: 600; }
        .shop-categories img { display: block; width: 100%; aspect-ratio: 1; object-fit: contain; object-position: center; margin-bottom: var(--space-2); }
        .shop-categories a:hover span { text-decoration: underline; }
        .shop-every { text-align: center; }
        .shop.course-cards img { aspect-ratio: 16 / 9; }
        .shop img { display: block; width: 100%; aspect-ratio: 1; object-fit: cover; }
        .shop-name { display: block; font-weight: 600; margin-top: var(--space-2); }
        .shop p { margin: var(--space-2) 0 0; }
        .price { font-weight: 600; }
        .price s { color: var(--color-muted); font-weight: 400; margin-inline-end: var(--space-2); }
        .price-large { font-size: 1.5rem; }
        .shop-find { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-bottom: var(--space-4); }
        .shop-find input, .shop-find select, .shop-find button { font: inherit; padding: var(--space-2) .65rem; border: 1px solid var(--color-field-line); border-radius: var(--corner-small); background: var(--color-field); color: var(--color-text); }
        .shop-find input { flex: 1 1 14rem; }
        .shop-find button { border-color: var(--color-accent); background: var(--color-accent); color: var(--color-on-accent); cursor: pointer; }
        .shop-filter { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-bottom: var(--space-5); }
        .shop-filter a { padding: .3rem .8rem; border: 1px solid var(--color-line); border-radius: 2rem; text-decoration: none; color: var(--color-text); }
        .shop-filter a:hover { border-color: var(--color-accent); }
        .shop-filter a span { color: var(--color-muted); font-size: var(--text-tiny); }
        .shop-filter [aria-current] { border-color: var(--color-accent); background: var(--color-accent); color: var(--color-on-accent); }
        .shop-filter [aria-current] span { color: inherit; }
        /* Covers are shown whole, and a long description does not stretch its row. */
        .shop.products li { display: flex; flex-direction: column; }
        .shop.products img { object-fit: contain; object-position: center; background: #fff; border: 1px solid var(--color-line); border-radius: var(--corner-small); }
        .shop.products li > p:not(.price) { display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 3; overflow: hidden; color: var(--color-muted); }
        .product-picture img { display: block; max-width: 100%; max-height: min(28rem, 60vh); width: auto; height: auto; margin-inline: auto; }
        .shop-pictures { list-style: none; padding: 0; display: flex; flex-wrap: wrap; gap: var(--space-2); }
        .shop-pictures img { width: 6rem; height: 6rem; object-fit: cover; }
        .choices { list-style: none; padding: 0; }
        .choices li { display: flex; justify-content: space-between; gap: var(--space-4); border-bottom: 1px solid var(--color-line); padding-block: var(--space-2); }
        .cart { list-style: none; padding: 0; }
        .cart li { display: flex; flex-wrap: wrap; align-items: center; justify-content: flex-end; gap: var(--space-4); border-bottom: 1px solid var(--color-line); padding-block: var(--space-2); }
        .cart-what { flex: 1 1 12rem; }
        .form ul.cart input[type=number] { display: inline-block; width: 5rem; }
        .form label.check input[type=radio] { display: inline-block; width: auto; margin-inline-end: var(--space-2); }
        .form .cart button.plain { margin: 0; padding: 0; background: none; color: var(--color-muted); text-decoration: underline; font-weight: 400; }
        .form a.button { display: inline-block; margin-inline-start: var(--space-4); padding: var(--button-space); border-radius: var(--button-corner); background: var(--color-accent); color: var(--color-on-accent); text-decoration: none; font-weight: var(--button-weight); }
        .form fieldset { border: 0; padding: 0; margin: 0; }
        header .cart-link { display: inline-flex; align-items: center; gap: .2rem; color: inherit; padding: .25rem; text-decoration: none; }
        .lesson iframe, .lesson video { display: block; width: 100%; aspect-ratio: 16 / 9; border: 0; margin-block: var(--space-4); background: #000; }
        .lesson audio { display: block; width: 100%; margin-block: var(--space-4); }
        .lesson .note { color: var(--color-muted); font-size: var(--text-tiny); }
        .lesson .turn { display: flex; flex-wrap: wrap; justify-content: space-between; gap: var(--space-4); margin-block: var(--space-6); }
        .lesson .turn [rel=next] { margin-inline-start: auto; }
        .lesson [aria-current] { font-weight: 700; }
        .lesson .due { font-weight: 700; }
        .lesson button:disabled { opacity: .45; cursor: default; }
        .lesson fieldset { margin-block: var(--space-4); }
        .lesson legend { font-weight: 700; margin-bottom: var(--space-2); }
        .lesson .handed { border: 1px solid var(--color-line); border-radius: var(--corner-small); padding-inline: var(--space-4); margin-block: var(--space-4); }
        article + article { border-top: 1px solid var(--color-line); margin-top: var(--space-6); }
        table { display: block; overflow-x: auto; }
        .form .asks { display: grid; grid-template-columns: repeat(6, minmax(0, 1fr)); column-gap: var(--space-4); align-items: end; }
        .form .ask { grid-column: span 6; }
        .form .ask.half { grid-column: span 3; }
        .form .ask.third { grid-column: span 2; }
        .form h3.ask { margin: var(--space-5) 0 0; padding-bottom: var(--space-1); border-bottom: 1px solid var(--color-line); }
        @media (max-width: 40rem) { .form .ask.half, .form .ask.third { grid-column: span 6; } }
        .form label { display: block; margin-top: .9rem; font-weight: var(--button-weight); }
        .form label.check { font-weight: 400; }
        .form input:not([type=checkbox]), .form textarea, .form select { display: block; box-sizing: border-box; width: 100%; font: inherit; padding: var(--space-2) .65rem; border: 1px solid var(--color-field-line); border-radius: var(--corner-small); background: var(--color-field); color: var(--color-text); }
        .form button { font: inherit; font-weight: var(--button-weight); margin-top: 1.1rem; padding: var(--button-space); border: 0; border-radius: var(--button-corner); background: var(--color-accent); color: var(--color-on-accent); cursor: pointer; }
        .form button.quiet { background: none; color: inherit; border: 1px solid var(--color-accent); margin-inline-start: var(--space-2); }
        .form .note { color: var(--color-muted); font-size: var(--text-tiny); margin-bottom: 0; }
        .form .hp { position: absolute; inset-inline-start: -10000px; }
        .form .errors { border: 1px solid var(--color-danger); border-radius: var(--corner-small); padding: .6rem 1.6rem; }
        .form .sent { border: 1px solid var(--color-success); border-radius: var(--corner-small); padding: .8rem 1rem; }
        header .find { display: inline-flex; color: inherit; padding: .25rem; }
        .search { display: flex; gap: var(--space-2); margin-bottom: var(--space-5); }
        .search input { flex: 1; min-width: 0; font: inherit; padding: var(--space-2) .65rem; border: 1px solid var(--color-field-line); border-radius: var(--corner-small); background: var(--color-field); color: var(--color-text); }
        .search button { font: inherit; font-weight: var(--button-weight); padding: var(--button-space); border: 0; border-radius: var(--button-corner); background: var(--color-accent); color: var(--color-on-accent); cursor: pointer; }
        header .name img { display: block; max-height: 3.5rem; width: auto; }
        header .name.large img { max-height: 7rem; }
        @media (max-width: 40rem) {
            header { column-gap: var(--space-2); }
            header .name img, header .name.large img { max-height: 3rem; max-width: 5.5rem; object-fit: contain; }
            header .cta:not(.sign-in) .btn { padding-inline: .6rem; }
        }
        .top.sticky { position: sticky; top: 0; z-index: 20; background: var(--color-background); box-shadow: var(--shadow-raised); }
        /* Rows and other blocks put in the header or footer take the whole width. */
        header > .blk { flex: 1 0 100%; padding-block: var(--space-1); }
        header > .blk > .in, footer > .blk > .in { max-width: none; padding-inline: 0; }
        header .blk-section > .in { display: flex; flex-wrap: wrap; gap: var(--space-3); align-items: center; }
        header .blk .blk { padding: 0; }
        header .a-center > .in { justify-content: center; }
        header .a-center .name { margin-inline-end: 0; }
        header .a-center .menu > ul { justify-content: center; }
        footer .copyright { margin: var(--space-2) 0 0; }
        @media (min-width: 40.01rem) {
            .menu.panel details > ul { columns: 2; min-width: 24rem; }
            .menu.panel details li { break-inside: avoid; }
        }
        .draft { background: var(--color-notice); color: var(--color-on-notice); text-align: center; padding: .4rem; }
    </style>
