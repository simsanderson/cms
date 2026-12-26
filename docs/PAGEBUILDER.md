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

## Next step

Try Darkify19 in this project: one page, a section with columns, our own hero block. Keep it if it handles
nesting, phone editing and our block classes well; since it is MIT and small we could take over its code if it stalls.
If it fails, write our own canvas in Livewire with drag and drop, keeping the same JSON. Missing from it today,
by its own notes: rich text in place, image picker, draft and publish, reusable sections.
