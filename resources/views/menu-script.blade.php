<script>
(() => {
    const nav = document.getElementById('site-menu');
    if (!nav) return;

    const list = nav.querySelector(':scope > ul');
    const more = list.querySelector(':scope > .more');
    const spill = more.querySelector('ul');
    const burger = document.querySelector('.burger');
    const links = [...list.children].filter((li) => li !== more);
    const phone = matchMedia('(max-width: 40rem)');
    // Closed details take no room in a browser, but opened ones must not stay open in a list.
    const unfold = (open) => links.forEach((li) => { const d = li.querySelector('details'); if (d) d.open = open; });

    function fit() {
        links.forEach((li) => list.insertBefore(li, more));
        more.hidden = true;
        more.querySelector('details').open = false;
        unfold(phone.matches);
        if (phone.matches) return;

        const fits = () => list.scrollWidth <= list.clientWidth + 1;
        // Links are pushed to the end of the line, where overflow cannot be measured.
        list.style.justifyContent = 'flex-start';
        for (let at = links.length - 1; at >= 0 && !fits(); at--) {
            more.hidden = false;
            spill.prepend(links[at]);
            const d = links[at].querySelector('details');
            if (d) d.open = true;
        }
        list.style.justifyContent = '';
    }

    nav.classList.add('fit');
    fit();
    let waiting;
    addEventListener('resize', () => { cancelAnimationFrame(waiting); waiting = requestAnimationFrame(fit); });

    burger.addEventListener('click', () => burger.setAttribute('aria-expanded', nav.classList.toggle('open')));

    // One submenu open at a time; a click elsewhere or Escape closes it.
    const close = (except) => {
        if (phone.matches) return;
        nav.querySelectorAll(':scope > ul > li > details[open]').forEach((d) => { if (!d.contains(except)) d.open = false; });
    };
    document.addEventListener('click', (event) => close(event.target));
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        close(null);
        nav.classList.remove('open');
        burger.setAttribute('aria-expanded', 'false');
    });
})();
</script>
