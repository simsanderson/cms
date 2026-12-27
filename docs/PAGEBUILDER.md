# Page builder

Studied 2026-12-26. Owner: "Study and document themes and robust page builder."

## What was tried

Editors were opened and looked at, not used to build a page. Project facts come from GitHub that day.

| Project | What it is | Licence | Fit |
|---|---|---|---|
| [Darkify19/filament-page-builder](https://github.com/Darkify19/filament-page-builder) | Visual canvas for Filament 4 and 5, blocks as JSON | MIT | Closest. Ships ready assets, no Node on the host. Young (Aug 2026), 19 stars, mostly one author |
| [awcodes/mason](https://github.com/awcodes/mason) | Drag-and-drop block field for Filament | MIT | Maintained, but a field rather than a full-page canvas; needs a custom Filament theme |
| [Z3d0X/filament-fabricator](https://github.com/Z3d0X/filament-fabricator) | Pages and routing over Filament's form builder | MIT | Latest line needs Filament 5; a form, not a canvas |
| [Redberry page builder](https://github.com/RedberryProducts/filament-page-builder-plugin) | Form-based blocks with iframe preview | MIT | Not a canvas |
| [GrapesJS](https://github.com/GrapesJS/grapesjs) | General web builder (26k stars) | BSD-3 | Very capable, but saves free HTML and CSS, so themes cannot restyle content reliably |
| [VvvebJs](https://github.com/givanz/VvvebJs) | Vanilla JS builder | Apache-2.0 | Good layer tree; tied to Bootstrap and saves HTML |
| [Puck](https://github.com/puckeditor/puck) | React editor over your own components | MIT | Best editing experience seen; React, so blocks would be written twice (editor and PHP page) |
| [PHPageBuilder](https://github.com/HansSchouten/PHPageBuilder) | PHP wrapper around GrapesJS | MIT | Same HTML problem |
| Silex, Webstudio | Whole website builders | AGPL-3.0 | Licence and scope do not fit |

## What the good ones have

- Three panes: blocks on the left (searchable, grouped), the real page in the middle, settings for the selected block on the right (Puck).
- An outline tree of the page, to select and move things that are hard to click (Puck, VvvebJs).
- Desktop, tablet and phone switch; undo and redo; preview; publish kept apart from save.
- Styles picked from the site's tokens, so one change restyles every page (Elementor, Bricks and Breakdance have moved this way, going by vendor and review articles).

## Design

1. Content is a tree of typed blocks stored as JSON: section, columns, block. Never free HTML.
2. A block is one PHP class plus one Blade view. The editor, the public page, themes, AI and MCP all use the same one.
3. Style settings offer theme tokens (spacing, colours, width), per phone, tablet and desktop.
4. The editor is the three panes above with outline, drag and drop, undo, drafts and history, saved blocks and page layouts.
5. No Node on the host: assets are built before release.

## Decided

Owner, 2026-12-26: everything has to be mature and robust, and Filament's forms are not good for a page builder.

- The builder is its own full-screen editor on [Puck](https://github.com/puckeditor/puck) (MIT, about 14k stars, released this month), opened from a page or post. The admin's page screens list the pages and hold their settings.
- Puck saves the typed JSON tree above. It is React, so to keep one Blade view per block, the editor asks the server to draw each block and shows that HTML.
- Built with the same `npm run build` as the admin theme. No Node on the host.
- Not used: GrapesJS (more popular, but saves free HTML and CSS that themes cannot restyle) and Darkify19/filament-page-builder (too young).
- Puck is still before 1.0: pin its version and keep our JSON our own, so the editor can be replaced without touching content.

## Built

Roadmap 76 to 80.

- The saved shape and the block types are in `app/Blocks`; one Blade view each in `resources/views/blocks`.
- The builder is `resources/js/pages/builder.tsx`. `resources/js/lib/builder.ts` converts between our JSON and Puck's, so what is saved never depends on Puck.
- Blocks without others inside are drawn by the server (`/admin/blocks/draw`); sections and columns are laid out in React with the same class names, so they can be dropped into.
- Text is typed straight onto the page. The server marks each piece of wording (`data-edit`) when drawing for the builder, so there is still one set of views; `components/inline-block.tsx` writes what is typed back to the block. Editor slots are called, not rendered as elements, and Puck's `overrides` never change, or the preview is rebuilt under the cursor.
- Style is set per screen size and saved as `style.desktop`, `style.tablet`, `style.phone`. A smaller screen follows the larger one until told otherwise.
- The preview is an iframe dressed with the public page's own styles (`theme-tokens`, `site-styles`, `block-styles`).
- On a published page the builder saves a draft (`draft` on pages and posts) until **Publish**. Undo and redo are the builder's own.
- `HasHistory` keeps the last 30 versions of a page or post (`revisions`), whatever saved it.

Saved blocks and page layouts are rows in `saved_blocks`; using one makes a copy. Ready-made layouts are in `app/Blocks/Layouts.php`.
- Templates (`App\Blocks\Templates`): one block list for each kind of page, with blocks that stand for the page's own parts (`app/Blocks/Types/Site`). A row in `templates` replaces the built-in layout. Their words are translated on the Translations screen.
