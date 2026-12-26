# Theming

Owner, 2026-12-26: "needs to have robust theming. Look at lots of sites and themes. Theme forest and such."

## Live demos opened (2026-12-26)

ThemeForest blocks automated visitors, so demos were opened on the authors' own sites. Home pages only, mostly on desktop.

| Demo | Seen | Take |
|---|---|---|
| [Astra church](https://websitedemos.net/church-04/) | Menu: About, Get connected, Sermons, Events, Contact, Donate. Split hero with the next event beside it, latest sermons, giving band, service time and phone. On a phone the hero fills the screen and the menu folds away | Upcoming event in the hero; service time and Donate always easy to find |
| [Astra nonprofit](https://websitedemos.net/non-profit-organization-04/) | Full-width photo hero with one button, three numbered cards (causes, get involved, donate) over its edge, impact, stories | Clear "three ways in" cards; impact numbers; stories |
| [Flatsome shop](https://demos.flatsome.com/demos/shop-demos/mega-shop/) | Search in the header, category menu, trust strip, slider with side promos, bestsellers, on sale, featured | Header search and cart; product rows as sections; trust strip |
| [Eduma marketplace](https://eduma.thimpress.com/demo-marketplace/) | Course search on top, popular courses, categories, new releases, events, news, become an instructor, dark mode | Course sections; instructor sign-up; dark mode |

Not seen: inner pages (sermon, product, course, checkout), a recovery ministry design, and the NativeChurch demo (its link is gone).
Each finished theme needs its inner pages studied before it is built.

## Earlier search
Search results and summaries (not the themes themselves; no demo was opened or tried):
ThemeForest church and nonprofit best sellers (Bethlehem, Native Church, Deeds, Faith Connect), multipurpose best sellers
(Avada, WoodMart, Flatsome, BeTheme), education (Eduma), Shopify's theme structure, WordPress `theme.json` and style variations,
and church website round-ups. Sales figures in those sources disagree, so none are relied on.

| Seen in | Take | Leave |
|---|---|---|
| Multipurpose themes | Header and footer builder, many starter designs, shop layouts, live preview | Hundreds of options screens, bundled page-builder plugins, heavy scripts |
| Church themes | Sermons, events, giving, prayer request, service times as ready-made parts | A theme that owns the content, so switching loses it |
| Shopify | Page = a template listing sections; sections hold blocks; each declares its own settings | |
| WordPress theme.json | One file of design choices (colours, type, spacing); swappable style variations | |
| Education themes | Course catalogue, course page, lesson player, instructor profile | Tie to one LMS plugin |

## Design
Pages are edited with the [page builder](PAGEBUILDER.md).

1. **Design tokens.** Colours, fonts, type scale, spacing, corners, shadows, buttons, in one file per theme. They become CSS variables.
2. **Style variations.** Named sets of tokens (colour, type, or both) that switch a site's look without touching content. Light and dark.
3. **Sections and blocks.** A section (hero, sermon list, product grid, course list, prayer letters) declares its settings; the editor
   builds its form from that. Blocks go inside sections.
4. **Templates.** One per page type: home, page, post, archive, search, 404, product, category, cart, checkout, account,
   course, lesson, event, sermon, prayer letter. Each is an ordered list of sections, editable per site.
5. **Header and footer builder**, with several layouts, mega menu, sticky and mobile menu.
6. **Layers.** Theme, then the site's child changes, then one page's changes. A theme update never writes to the site's layers.
7. **Starter sites.** Ready-made sets of theme, pages and sample content (church, recovery ministry, store, school, nonprofit).
8. **Live preview, draft and rollback** for every theme change, including ones the AI makes.
9. **Content belongs to the system, not the theme**, so switching themes loses nothing.
10. **Speed and access.** No page builder scripts on the public site; readable contrast checked when colours are picked; phone first.
11. **AI and MCP** read and write tokens, templates and sections through the same files and checks as the editor.
12. **Import and export** of a theme as one zip, and sharing a theme across a circle of sites.

All themes are our own work. Commercial themes are looked at for features and layout ideas; their code, images and designs are not copied.
