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

## Recovery designs and inner pages (2026-12-27)

The recovery themes found are rehab clinics, not church ministries. Pages were read in a narrow window (about 750 px), so desktop layouts of these were not seen.

| Demo | Seen | Take |
|---|---|---|
| [Reclin](https://demo.awaikenthemes.com/reclin/) | Home: hero with one "start your recovery" button, hours, why us, step-by-step journey, programs, questions, stories. A program page: side list of the other programs, phone box, numbers, questions | The recovery path as numbered steps; a "call us" box beside every program page |
| [Rehab Clinic](https://rehab-clinic.cmsmasters.studio/main/home-three/) (the fellowship home page) | "Available 24/7", join our groups, upcoming events, stories, questions, "Let today be your Day 1" with a phone number and call-back form. About: team and programs. Events: dated cards, including weekly meetings | A help line always in reach; call-me-back form; weekly meetings as repeating events; team profiles |
| [Astra church](https://websitedemos.net/church-04/sermons/) inner pages | Sermons: date, title, summary, speaker, passage, service. Events: date, time, address, map link. Give: preset amounts. Get connected: visit, join a group, events. Contact: form, address, map | A sermon carries speaker, passage and service; events carry a place and map link; giving offers set amounts |
| [Flatsome](https://demos.flatsome.com/shop/) product, cart, checkout | Product with rating, category, reviews and related products. Cart with coupon, shipping estimate and suggestions. Three steps shown: cart, details, done | Show the steps; related products; coupon at cart and checkout |
| [Eduma](https://eduma.thimpress.com/demo-marketplace/courses/) course list and course | List sorted by newest, price, popular, rating. Course: overview, curriculum in sections with lesson lengths and quizzes, instructor, reviews, related courses | Curriculum outline before enrolling; lesson lengths |

Not seen: a lesson player (needs enrollment), a finished order, the booking forms (they did not load), and the NativeChurch demo (its link is gone).

## What this adds to the plan

- **Sections** for the finished themes: numbered steps, three ways in, help line with call-back, team, stories, questions and answers, impact numbers, service times with a map link, giving with set amounts.
- **Parts that had no line:** sermons and site search, both now on the [roadmap](ROADMAP.md).
- **Not planned:** booking a time for an appointment. A form can take the request.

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

1. **Design tokens.** Colours, fonts, type scale, spacing, corners, shadows, buttons, in one file per theme. They become CSS variables. **Built:** `themes/plain/theme.json`, checked by `App\Services\Theme` before anything reaches a page.
2. **Style variations.** Named sets of tokens (colour, type, or both) that switch a site's look without touching content. Light and dark.
3. **Sections and blocks.** A section (hero, sermon list, product grid, course list, prayer letters) declares its settings; the editor
   builds its form from that. Blocks go inside sections.
4. **Templates.** One per page type: home, page, post, archive, search, 404, product, category, cart, checkout, account,
   course, lesson, event, sermon, prayer letter. Each is an ordered list of sections, editable per site.
5. **Header and footer builder**, with several layouts, mega menu, sticky and mobile menu.
6. **Layers.** Theme, then the site's child changes, then one page's changes. A theme update never writes to the site's layers. **Built:** the theme file, then the `design` setting, then a page's or post's `design` column (`App\Services\Theme::current()`); each holds only what it changes.
7. **Starter sites.** Ready-made sets of theme, pages and sample content (church, recovery ministry, store, school, nonprofit).
8. **Live preview, draft and rollback** for every theme change, including ones the AI makes. **Built:** `App\Services\Design` (drafts and history for the look and each template); anything that changes the design goes through it. A page's own design has live preview, can be kept as a draft, and is kept in the page's history.
9. **Content belongs to the system, not the theme**, so switching themes loses nothing.
10. **Speed and access.** No page builder scripts on the public site; readable contrast checked when colours are picked; phone first.
11. **AI and MCP** read and write tokens, templates and sections through the same files and checks as the editor.
12. **Import and export** of a theme as one zip, and sharing a theme across a circle of sites.

All themes are our own work. Commercial themes are looked at for features and layout ideas; their code, images and designs are not copied.

## The themes that ship

A theme is a folder in `themes/`: `theme.json` (values and style variations), and optionally
`style.css` (layout rules over the common ones). What a theme lays out itself, its home template,
footer and ready-made pages, is in `app/Blocks/ThemeLayouts.php`. Owners choose it under
Settings, Appearance. Pages and words are the site's own and do not change with the theme.
Built layouts and a site's own colours are kept over whichever theme is worn.
