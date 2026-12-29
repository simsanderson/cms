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
    const unfold = () => links.forEach((li) => { const d = li.querySelector('details'); if (d) d.open = phone.matches && !!d.querySelector('[aria-current]'); });

    const closer = nav.querySelector('.drawer-close');
    let shade;
    function drawer(open) {
        if (open === nav.classList.contains('open')) return;
        nav.classList.toggle('open', open);
        burger.setAttribute('aria-expanded', open);
        document.documentElement.classList.toggle('menu-open', open);
        if (open) {
            nav.setAttribute('role', 'dialog');
            nav.setAttribute('aria-modal', 'true');
            shade = document.createElement('div');
            shade.className = 'menu-shade';
            shade.addEventListener('click', () => drawer(false));
            nav.before(shade);
            closer.focus();
        } else {
            nav.removeAttribute('role');
            nav.removeAttribute('aria-modal');
            shade.remove();
            if (phone.matches) burger.focus();
        }
    }

    // The keyboard stays in the drawer while it is open.
    nav.addEventListener('keydown', (event) => {
        if (event.key !== 'Tab' || !nav.classList.contains('open')) return;
        const all = [...nav.querySelectorAll('a[href], button, summary')].filter((one) => one.offsetParent !== null);
        const edge = event.shiftKey ? all[0] : all[all.length - 1];
        if (document.activeElement === edge) { event.preventDefault(); (event.shiftKey ? all[all.length - 1] : all[0]).focus(); }
    });

    function fit() {
        links.forEach((li) => list.insertBefore(li, more));
        more.hidden = true;
        more.querySelector('details').open = false;
        unfold();
        if (phone.matches) return;
        drawer(false);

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
    // A phone's address bar coming and going changes only the height, and must not fold the menu.
    let width = innerWidth;
    addEventListener('resize', () => { if (innerWidth === width) return; width = innerWidth; cancelAnimationFrame(waiting); waiting = requestAnimationFrame(fit); });

    burger.addEventListener('click', () => drawer(!nav.classList.contains('open')));
    closer.addEventListener('click', () => drawer(false));

    // One submenu open at a time; a click elsewhere or Escape closes it.
    const close = (except) => {
        if (phone.matches) return;
        nav.querySelectorAll(':scope > ul > li > details[open]').forEach((d) => { if (!d.contains(except)) d.open = false; });
    };
    document.addEventListener('click', (event) => close(event.target));

    // With a mouse, resting on a link opens what is under it; moving away closes it.
    const mouse = matchMedia('(hover: hover) and (pointer: fine)');
    links.forEach((li) => {
        const d = li.querySelector(':scope > details');
        if (!d) return;
        const link = li.querySelector(':scope > a');
        const plain = () => phone.matches || li.closest('.more');
        let leaving;
        li.addEventListener('mouseenter', () => { if (plain() || !mouse.matches) return; clearTimeout(leaving); close(d); d.open = true; });
        // A moment's grace, so a mouse that strays does not lose its place.
        li.addEventListener('mouseleave', () => { if (plain() || !mouse.matches) return; leaving = setTimeout(() => { d.open = false; }, 300); });
        // Pressing the name opens it too. A second press, or one with it open, goes to the link's page.
        link?.addEventListener('click', (event) => {
            const nowhere = /#$/.test(link.getAttribute('href'));
            // In the drawer the arrow opens it; a name that leads nowhere does too.
            if (li.closest('.more') || (phone.matches ? !nowhere : d.open && !nowhere)) return;
            event.preventDefault();
            d.open = !d.open;
        });
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') return;
        close(null);
        drawer(false);
    });
})();
</script>
