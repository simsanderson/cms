# The system

A content manager and web builder to replace WordPress for the owner's sites. Hope for the Nations is the first site.

**Rule (owner, 2026-12-26):** this is one system. Nothing replaces an existing site until the whole system is finished.
No versions, no phased releases. A test install is for testing only.

What is built and what is left: [ROADMAP.md](ROADMAP.md).

| Part | What it has to do |
|---|---|
| Users and access | Multiple users, staff roles, member levels, church/group accounts |
| Connected sites | Connect sites, group them into circles (a site can be in several), one admin across any connected site |
| Cross-site admin | Site switcher; users, content, orders, courses across sites; grant one site, one circle or all |
| Content | Pages, posts, media, menus, forms, block editor, robust visual page builder, site search |
| Theming | Robust: tokens, style variations, sections, templates, header/footer builder, starter sites, several finished good-looking themes ([THEMING.md](THEMING.md)) |
| Store | Products, cart, checkout, payments, shipping, orders |
| LMS | Programs of courses, assignments and tests ([LMS.md](LMS.md)), progress that survives re-enrollment, enrollment, approvals that send the payment link and enroll, certificates |
| Memberships | Paid and free access to content and video; a subscription video library; one-time, installment and recurring payments |
| Bookings and extras | Appointment booking, waiting lists, gift cards, product reviews (owner, 2026-12-31) |
| Community | Podcast feeds, month calendar, related items, moderated comments, opt-in member directory, own-data download and removal requests (owner, 2026-12-31) |
| Ministry pieces | Events; sermons; prayer letters and several blogs, one for each missionary or evangelist |
| Newspaper and magazine | Sections, bylines, scheduled publishing, front and section pages, feed; newsletter sent through an email service such as Constant Contact; ads sold directly or from a network (owner, 2026-12-28) |
| AI companion | OpenRouter; can modify anything, code included; log every change with undo; works across the circle in use |
| MCP | So Claude can modify it, within a user's permissions |
| Deployment | Easy on a new site; updates never overwrite a site's customizations |

## Academy and seminary (owner, 2026-12-30)

For sites that run a school, turned on per site: terms and classes, assignments and grades, tuition and payments, and dorm
assignments. Built on the courses, programs and payments already here. Neither of the first two sites needs it (roadmap 135).

## Choices made so far
- Laravel 12. The admin is React (Inertia, shadcn components, Tiptap for writing), signed in through Laravel Fortify. Filament is not used (owner, 2026-12-26: "I'd rather stay away from filament").
- One codebase, a separate install and database per site.
- Runs on ordinary PHP hosting; Docker is not used (owner, 2026-12-26: not every host allows it).
- No `.env` files unless totally necessary (owner). Each site has one `site.php` with its secret key, name and address.
- Real sites use the host's database (MySQL or MariaDB), the wizard's default (owner, 2026-12-26). SQLite is for trying things out; test sites may use it.

## Member numbers (owner, 2026-12-26)

Some sites give each member, or each church or chapter, a number. One site's scheme must not be built into the system; each site sets its own.

- **Pattern:** fixed text, answers from the sign-up form (such as country and state codes) and a counter with a set width. Example: `{Country}-[{State}|Country=US,CA]{number:3}` gives `US-TX021` ([how to write one](GUIDE.md#accounts-and-member-numbers)).
- **Counting:** the count runs within whatever the pattern puts around the number (so per state, per year, or one for the whole site), from a first number the site sets.
- **When:** at sign-up, or when the account is approved.
- **Permanent:** a number is issued once and stored. It is not recalculated, changed by later edits, or handed to someone else. An admin can correct one by hand.
- **Use:** shown to its member, searchable under Users, usable to sign in, and kept when members are brought in from another system.
- **Parts that depend on an answer:** a part can apply to some answers only, such as a state code for some countries and not for others.
- **Accounts for organisations:** one account can stand for a church or chapter rather than a person.
- **Likely duplicates:** at sign-up and when an admin adds one, warn when the chosen answers match an account already here. The site picks the answers to compare and words to ignore in names.
- **Adding by hand:** an admin is offered the next number and may change it.
- **Messages:** the site words the received, approved and declined messages and picks who gets a copy. No password is ever emailed or stored readably; people choose their own.
- A site that wants none leaves it off.

Built: everything above. Bringing members in is part of migration, which comes later ([roadmap](ROADMAP.md)).

## Who is told (owner, 2026-12-26)

Each site chooses who receives every message the system sends to staff: people with accounts, other email addresses, or both. Nothing has a recipient fixed in code. Anything new that sends a message gets this choice with it.

## Selling across connected sites (owner, 2026-12-26)
- Products can be managed on one site and sent to other connected sites.
- Each site has its own price and discount codes for them.
- A product is for everyone or for registered users only.
- Design intent: each site keeps its own copy, so it goes on selling if the catalogue site is down.

## How connecting works
Site B shows a one-time code (15 minutes). Site A enters B's address and the code. Each gets its own secret for calling the other,
stored encrypted on the sending side and hashed on the receiving side. Disconnecting on one side removes that side's record,
so the other side can no longer call it.

Each call also carries the name and email of the person acting, and the receiving site logs it under Connected sites >
Activity. It is that site's claim, not proof: before remote sites can be *changed*, the receiving side must still decide
what each connected site is allowed to do.

**One sign-in.** Open (and the Sites switcher) asks the other site, server to server, for a one-time address that signs the
person in there. It is off until the receiving site's owner allows that connection. The pass works once, for three minutes, and
only for a staff account that already exists there with the same email and a role no higher than the person holds on the
asking site. The asking site only lets people with two-step sign-in use it; the receiving site does not ask for its own
two-step code, so allowing a site means trusting it with those accounts.

**Courses and orders across sites (item 113).** A course, or a program with its courses, is sent the same way, under the
same permission as pages; each site keeps its own copy, price, terms and students. Orders are only looked at, under a
separate permission: the newest of every site together, or one site's page by page. Sending, cancelling and refunds are
done on the site the order is on.

**Paid and free access (item 114).** A member level may have a price (0 is free to join) and a number of months. Joining is
an enrollment, so it is paid, cancelled, ended and run out the same way as a course. A page or post kept to a level that
can be joined offers it to whoever does not have it. Each payment is one-time.

**Video library (item 115).** Its own list and pages, grouped by topic, never a kind of course. Subscriptions are
charged by PayPal until stopped; the library stays open for what was paid. Each thing sold says whether it includes the
library and for how many months afterwards. Videos are not shared between connected sites.

**Events (item 116).** Once or repeating, by the clock in the event's own time zone. Signing up is free, one sign-up
to an address for each date. Events are not shared between connected sites.

**Sermons (item 117).** Open to all, unlike other content, which can be kept to members. Not shared between connected
sites.

**Blogs (item 118).** Several, each with one writer who writes on that one only. Public, like sermons. Not shared
between connected sites.

**Content and accounts across sites.** Each is off until the receiving site's owner allows it for that connection.
- Pages and posts are sent from their list. A new copy arrives as a draft, with the pictures and files it uses; sending again
  replaces the copy's words and pictures and keeps its address and whether it shows. Files are only fetched from the sender's
  uploads, and page text is cleaned of scripts when shown, as for any page. Its translations travel with it.
- Accounts on another site can be listed, and a person added to it from Users. An account already there is never changed and no
  one is made an owner. Changing or removing accounts there is done on that site (Open).
