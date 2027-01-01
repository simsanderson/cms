/**
 * What is pasted from Word or a web page, made ready for the site: headings, lists, links, bold and
 * italic stay; the other program's fonts, colours and hidden markup go.
 */

/** Word sends its lists as plain paragraphs with the bullet typed in front. */
function lists(body: HTMLElement) {
    const doc = body.ownerDocument;
    let open: { list: HTMLElement; level: number }[] = [];
    let before: Element | null = null;

    for (const p of Array.from(body.querySelectorAll<HTMLElement>('p'))) {
        const style = p.getAttribute('style') ?? '';
        const level = Number(/mso-list:[^;]*level(\d+)/i.exec(style)?.[1] ?? 0);

        if (!level) continue;

        // The typed bullet or number sits in a span Word marks to be ignored.
        const marker = Array.from(p.querySelectorAll<HTMLElement>('span')).find((span) => /mso-list:\s*ignore/i.test(span.getAttribute('style') ?? ''));
        const numbered = /^\s*(\d+|[a-z]|[ivx]+)[.)]/i.test(marker?.textContent ?? '');
        marker?.remove();

        if (p.previousElementSibling !== before) open = [];
        while (open.length && open[open.length - 1].level > level) open.pop();

        if (!open.length || open[open.length - 1].level < level) {
            const list = doc.createElement(numbered ? 'ol' : 'ul');
            const inside = open[open.length - 1]?.list.lastElementChild;

            if (inside) inside.appendChild(list);
            else p.before(list);

            open.push({ list, level });
        }

        const item = doc.createElement('li');
        item.append(...Array.from(p.childNodes));
        const list = open[open.length - 1].list;
        list.appendChild(item);
        p.remove();
        before = open[0].list;
    }
}

const rename = (el: Element, to: string) => {
    const made = el.ownerDocument.createElement(to);
    made.append(...Array.from(el.childNodes));
    el.replaceWith(made);
};

/** For the writing box, which drops by itself what it has no place for. */
export function tidyPaste(html: string): string {
    if (!/mso-|urn:schemas-microsoft-com|docs-internal-guid|<h1[\s>]/i.test(html)) return html;

    const body = new DOMParser().parseFromString(html.replace(/<!--[\s\S]*?-->/g, ''), 'text/html').body;
    lists(body);
    // Pictures that live on the writer's own computer cannot be shown to anyone else.
    body.querySelectorAll('img').forEach((img) => { if (!/^(https?:|\/)/i.test(img.getAttribute('src') ?? '')) img.remove(); });
    // The page's title is its one first heading.
    body.querySelectorAll('h1').forEach((el) => rename(el, 'h2'));

    return body.innerHTML;
}

const KEPT = ['p', 'br', 'h2', 'h3', 'h4', 'ul', 'ol', 'li', 'strong', 'em', 'b', 'i', 'u', 's', 'a', 'blockquote'];

/** For typing straight onto the page, where anything let in stays: only these tags, and only a link's address. */
export function plainTags(html: string): string {
    const body = new DOMParser().parseFromString(tidyPaste(html), 'text/html').body;
    body.querySelectorAll('script, style, title, meta, link, xml').forEach((el) => el.remove());

    // Deepest first, so a removed wrapper's children are already clean.
    for (const el of Array.from(body.querySelectorAll('*')).reverse()) {
        const tag = el.tagName.toLowerCase();

        if (!KEPT.includes(tag)) {
            const block = ['div', 'tr', 'table', 'section', 'article', 'h5', 'h6', 'pre'].includes(tag);
            if (block && !el.querySelector('p, h2, h3, ul, ol')) rename(el, 'p');
            else el.replaceWith(...Array.from(el.childNodes));

            continue;
        }

        const href = el.getAttribute('href') ?? '';
        Array.from(el.attributes).forEach((one) => el.removeAttribute(one.name));
        if (tag === 'a' && /^(https?:|mailto:|tel:|\/|#)/i.test(href)) el.setAttribute('href', href);
    }

    return body.innerHTML.replace(/<p>(\s|&nbsp;)*<\/p>/g, '').trim();
}
