# Working list (for Claude)

Read this before starting work.
- Built items are listed first, the rest after them in build order. A fault found in a built item unticks that item; it is not listed as new work. Nothing sits above something it needs.
- Take the first unticked item.
- The owner tests after the building (owner, 2026-12-26). A built item is ticked once our own tests and a local check pass.
- A new request gets its own line, in its place in the order, before work on it starts. Scope is in [SYSTEM.md](SYSTEM.md).
- After every deploy, open sign-in in a browser and confirm the scripts load.
- One system, no phases: nothing replaces a live site until every line is ticked.

**Next:** 134. Rebuild an existing WordPress site in full here, with its pages, posts, media, members and the numbers they already have, forms, events and store (owner, 2026-12-26)

## Built

### Setup and deployment
- [x] 1. Commit and push the move to plain PHP hosting
- [x] 2. Owner sets a password on both test sites and signs in
- [x] 3. Enter SMTP details and send a real test email
- [x] 4. Connect the two test sites to each other on the live servers
- [x] 5. Menu says to turn on two-step sign-in while connected sites are hidden
- [x] 6. Menu in a logical order, settings last
- [x] 7. Study and document themes and page builders
- [x] 8. Install on ordinary PHP hosting by command (`cms:setup`)
- [x] 9. Two test sites online
- [x] 10. Setup wizard: server check
- [x] 11. Setup wizard: database (SQLite or MySQL)
- [x] 12. Setup wizard: site name, address and owner account
- [x] 13. Setup wizard: mail
- [x] 14. Download with packages included, for hosts without command-line access
- [x] 15. After uploading a newer version without a command line, apply database changes from the browser
- [x] 16. Updating never overwrites a site's settings, database or uploads
- [x] 17. Updates screen in the admin that installs from GitHub (tried on an old copy, 2026-12-26)
- [x] 18. Updating removes files the new version no longer has

### Users and access
- [x] 19. Staff roles
- [x] 20. Member levels
- [x] 21. Church and group accounts
- [x] 22. Two-step sign-in
- [x] 23. Admin rebuilt in React, Filament removed (owner, 2026-12-26)
- [x] 24. Password reset
- [x] 25. Mail (SMTP) settings screen

### Connected sites
- [x] 26. Connect sites with a one-time code
- [x] 27. Circles
- [x] 28. Site status check
- [x] 29. Remote calls say who is acting, and the receiving site logs it
- [x] 30. Screen to grant one site, one circle or all
- [x] 31. Site switcher (opens that site's admin)
- [x] 32. One sign-in across connected sites
- [x] 33. Users and content across sites

### Languages and appearance
- [x] 34. Light and dark on the public site and admin, with a switch
- [x] 35. All strings translatable, managed on one screen
- [x] 36. Add languages, and a language switch
- [x] 37. Edit the English, then click to translate into the other languages
- [x] 38. Public site and admin install as apps (PWA), with an offline page
- [x] 39. Pop-ups to install and to turn on notifications, as site modals
- [x] 40. Push notifications to installed apps
- [x] 41. Notices go out by push and email from one place
- [x] 42. Settings are one page with tabs, at the foot of the menu
- [x] 43. This device shows on or off, with a way to turn it off
- [x] 44. Styled email and notifications

### Content
- [x] 45. Pages
- [x] 46. Posts
- [x] 47. Media library
- [x] 48. Menus: header and footer, one level of submenu, drag to order
- [x] 49. Menu button on phones; links that do not fit move under More on wide screens (owner, 2026-12-26)
- [x] 50. Menu links for everyone, signed-in people or visitors; sign in and out link (owner, 2026-12-26)
- [x] 51. Header buttons with your own wording, link and colour (owner, 2026-12-26)
- [x] 52. Announcements: strip above the header or pop-up, scheduled, with or without an end (owner, 2026-12-26)
- [x] 53. Forms: build them, put them on a page, entries kept and downloadable, notices by email and push, spam limits
- [x] 54. Form automations: reply to the sender, tell particular people by answer, send the entry to another service (owner, 2026-12-26)
- [x] 55. Payments on forms through PayPal: fees and gifts (owner, 2026-12-26); the store uses the same
- [x] 56. Visitors make their own accounts: off, open, or approval needed, chosen on each site (owner, 2026-12-26)
- [x] 57. Choose who is emailed about sign-ups and form entries, account or not (owner, 2026-12-26)
- [x] 58. Form rules on any question, telling a person or any email address (owner, 2026-12-26)
- [x] 59. Custom sign-up forms: each site asks its own questions when someone makes an account (owner, 2026-12-26)
- [x] 60. Member numbers each site can design: its own pattern, what each count runs within, where it starts, issued at sign-up or on approval ([design](SYSTEM.md#member-numbers-owner-2026-12-26))
- [x] 61. Sign in with a member number as well as email, and show the number to its member
- [x] 62. Give number button for people added by hand (owner, 2026-12-26)
- [x] 63. Page builder: check existing packages

### Spanish (owner, 2026-12-26)
- [x] 64. Ships with English and Spanish; the setup wizard offers either
- [x] 65. Send wording fixes from a maintainer's site back to the GitHub repository

## To build, in order

### Languages, app and accounts
- [x] 66. Translate page and post content, and your own menu links, header buttons, announcements, forms and sign-up questions
- [x] 67. Each site's own app icon, from the media library
- [x] 68. Each person chooses which notices they get, and in which language
- [x] 69. Add a form sender to a group
- [x] 70. Warn about likely duplicate sign-ups; decline a sign-up; let each site word its sign-up messages and choose who gets a copy of the approval and decline ones
- [x] 71. Menus by member level
- [x] 72. Pages, posts and files for signed-in people or a member level only

### Design foundation
- [x] 73. Open and try live theme demos (ThemeForest and others), and record layouts and features worth having ([what was seen](THEMING.md))
- [x] 74. Design tokens
- [x] 75. Style variations, light and dark; emails take the chosen style's colour too
- [x] 76. Sections and blocks: the one block model the editors, themes, translation and AI all use

### Editors
- [x] 77. Block editor
- [x] 78. Page builder: full-screen editor on Puck, blocks drawn by the server, text typed straight onto the page ([notes](PAGEBUILDER.md))
- [x] 79. Page builder: drag, drop and reorder sections and blocks, with live preview
- [x] 80. Page builder: columns, spacing and style for each block, on phone, tablet and desktop
- [x] 81. Page builder: saved blocks and ready-made page layouts
- [x] 82. Page builder: undo, drafts and page history

### Theming ([design](THEMING.md))
- [x] 83. Search the public site: pages and posts, showing each person only what they may read
- [x] 84. Templates per page type, for what exists; each later part adds its own
- [x] 85. Header and footer builder
- [x] 86. Theme, site and page layers
- [x] 87. Updating never overwrites theme and layout customizations (with the theme layers)
- [x] 88. Live preview, draft and rollback

### Store
- [x] 89. Check existing Laravel store packages ([findings](STORE.md))
- [x] 90. Products
- [x] 91. Products for everyone or for registered users only
- [x] 92. Orders
- [x] 93. Payments
- [x] 94. Shipping
- [x] 95. Cart and checkout
- [x] 96. Sales tax: rates you set by country, state and postal code, charged at checkout and shown on the order (owner, 2026-12-27)
- [x] 97. USPS rates at checkout, from each product's weight, beside your own flat ways of sending (owner, 2026-12-27)
- [x] 98. Pirate Ship: send paid orders to it as a spreadsheet and bring tracking numbers back; it has no connection a site like ours can use directly (owner, 2026-12-27)
- [x] 99. Shared catalogue: manage products on one site and send them to connected sites (owner, 2026-12-26)
- [x] 100. Each site's own price and discount codes for a shared product
- [x] 101. Pirate Ship connected directly: it takes paid orders and returns tracking numbers by itself, our site answering as WooCommerce does; the spreadsheet stays (owner, 2026-12-28)
- [x] 102. My account: a signed-in person finds what they bought and their downloads in one place, one press from any page, easy and plain to get around (owner, 2026-12-28)

### Courses (LMS) ([design](LMS.md))
- [x] 103. Courses and lesson player: a lesson can be text, documents and resources, audio, video or a YouTube or Vimeo link, alone or together (owner, 2026-12-28); a student's courses are reached from My account
- [x] 104. Programs (certificate, master's, doctorate): each holds courses, and a course can be in more than one; a program can require another first, and staff can let a student skip it
- [x] 105. Assignments that staff mark, and tests
- [x] 106. Enrollment, on the courses' own pages, not in the shop; paying enrols the student (owner, 2026-12-27). Discount codes work on courses and programs too (owner, 2026-12-28)
- [x] 107. Progress that survives re-enrollment
- [x] 108. Approval that sends the payment link and enrolls
- [x] 109. Lesson order and video: each course is either in order (a lesson opens only when the one before is finished) or any order; lesson videos, YouTube and Vimeo too, cannot be skipped forward, only back (owner, 2026-12-28)
- [x] 110. Drag to reorder lessons, assignments and tests, and the other ordered lists such as a program's courses; Up and Down stay, for keyboards (owner, 2026-12-28)
- [x] 111. Pay for a program in full or in set payments over time; a missed payment tells staff and the student by email and push, and staff decide
- [x] 112. Certificates
- [x] 113. Orders and courses across sites

### Memberships
- [x] 114. Paid and free access to content and video
- [x] 115. Video library, separate from courses in look and sorting: paid monthly or yearly, and a switch on each program or other thing sold says whether it includes the library, and for how long after finishing

### Ministry pieces
- [x] 116. Events
- [x] 117. Sermons: speaker, passage, series and service; sound, video or a PDF; a list people can filter, and a section showing the latest. Each site can rename the section, its web address and its fields, and do without the Bible passage and service
- [x] 118. Prayer letters and several blogs: each missionary or evangelist has their own page and address, writes only their own, a letter typed on the page or an uploaded PDF shown on it (readable on phones too, with a link to download it), and people can follow the ones they choose by email

### Finished themes and starter sites
- [x] 119. Finished theme, good-looking and checked on phone and desktop: church
- [x] 120. Finished theme: recovery ministry
- [x] 121. Finished theme: nonprofit
- [x] 122. Finished theme: store
- [x] 123. Finished theme: school and courses
- [x] 124. Starter sites
- [x] 125. Theme import, export and sharing across a circle

### Newspaper and magazine (owner, 2026-12-28)
- [x] 126. News posts: sections, bylines with a page for each writer, publishing at a set time, a front page and section pages built from blocks, and a feed
- [x] 127. Ads: places on the page, ads sold to advertisers with start and end dates and a picture and link, views and clicks counted, and a place for an ad network's code that only the owner can set
- [x] 128. Newsletter through an email service, Constant Contact first and built so others can be added: readers sign up on the site and go onto its list, the site makes an email from the new posts (ads can run in it), and the service sends it and handles leaving (owner, 2026-12-28)

### AI and MCP
- [x] 129. Log of every AI change, with undo
- [x] 130. AI companion through OpenRouter, able to change anything, code included
- [x] 131. AI works across the circle in use
- [x] 132. AI makes pictures through OpenRouter, the app icon first: describe it, see choices, keep one in Media
- [x] 133. MCP, within a user's permissions

### Migration (owner: after the system is built)
- [x] 134.39 The video library uses the lessons' own videos, one place to edit, no second copy (owner, again 2026-12-30)
- [x] 134.40 An application can be opened and read before it is answered; pressing a row on any list opens it (owner, 2026-12-30)
- [x] 134.41 The admin made easy to use (owner, 2026-12-30): sidebar that scrolls on its own and folds, lists that fit a phone, filters and bulk approval, a dashboard of what is waiting, course and settings screens in tabs, plain headings and wording, form notices shown on the list
  - [x] 134.42 Wording, navigation and workflow pass over every remaining screen (editors and pop-ups), one group at a time
- [ ] 134. Rebuild an existing WordPress site in full here, with its pages, posts, media, members and the numbers they already have, forms, events and store (owner, 2026-12-26)
  - [x] 134.1 A copy being worked on is safe: hidden from search engines, and mail goes to staff only
  - [x] 134.2 Bring over media, pages and menus, rebuilding builder pages as blocks that look like the old ones (reopened 2026-12-29: the design had not been carried over)
    - [x] 134.2a A slideshow block for rotating banners
    - [x] 134.2b Builder pages come over as blocks that can be clicked and changed, with settings in the builder for the old look
  - [x] 134.3 Forms take a file upload, for sign-ups that ask for a document
  - [x] 134.4 Bring over products, their options and who may see them, past orders and events (reopened 2026-12-29: events came without their registration forms)
    - [x] 134.4a Forms can charge a price for each of a number asked for, offer paying later, and sit on an event
  - [x] 134.5 Bring over members with the numbers they have; they sign in with the number or email and set a new password
  - [x] 134.5a Menus open by resting on them or pressing their name, not only the small arrow (reported 2026-12-29)
  - [x] 134.5b The site's name is changed under Settings, beside its icon (reported 2026-12-29)
  - [x] 134.5c On phones the menu is a drawer from the side, its sub-menus closed until tapped (owner, 2026-12-29)
  - [x] 134.4b A product everyone sees and only some may buy, as the old shop had (reported 2026-12-29)
  - [x] 134.4c Forms have questions side by side and headings between them, and the event forms are laid out as the old ones (reported 2026-12-29)
  - [x] 134.5d Files larger than 20 MB can be added through the Media screen, as some sold files are (found 2026-12-29)
  - [x] 134.5e A Downloads block: files in folding groups, and the printable resources page rebuilt with it (reported 2026-12-29)
  - [x] 134.5f The training page rebuilt with its videos, which did not come over (found 2026-12-29)
  - [x] 134.8 Visitor statistics with the site's own measurement number
  - [x] 134.8a The first site: the agreement people accept at sign-up, partner descriptions and links that led to the home page are restored (found 2026-12-29)
  - [x] 134.8b The first site's shop: flat rate for banners, local pickup, USPS services and the old tax rates by ZIP; the old quantity rule was empty (2026-12-29; USPS keys are the owner's to enter)
  - [x] 134.8c Postal prices to other countries, and sales tax looked up for any address as the old shop did (done 2026-12-30): Oklahoma's files are loaded on the shop and agree with the old shop's rates; USPS prices are tried under 140
  - [x] 134.9 A second site, a training school, brought over in full onto the first test site (owner, 2026-12-29)
    - [x] 134.9j A menu link, page or file can be for one program's students; the Student Portal links are (owner, 2026-12-30)
    - [x] 134.9i Visitors see what the library holds, but only those with it get a link to a lecture, in the list and in search (owner, 2026-12-30)
    - [x] 134.9h Library videos show thumbnails, kept by the site so an unlisted video's address is not given away (owner, 2026-12-30)
    - [x] 134.9g Every site shows a visitor a Sign in button in its header (owner, 2026-12-30)
    - [x] 134.9f The paid video library holds every lecture video of the Masters and Doctorate courses, in lecture order (owner, 2026-12-30; 98 Doctorate lectures had their address only in the lesson text and were missing)
    - [x] 134.9a Its media, pages, menus and events (checked 2026-12-30; eight lecture videos too large for the first import copied; not brought: four protected files left from the old store, one text document, one screenshot and theme icons)
    - [x] 134.9b Its courses with their parts, lessons, tests, questions and assignments
    - [x] 134.9c Its membership plans, one-time and recurring, and which courses and videos each opens (checked 2026-12-30; the video library is for subscribers and the Masters and Doctorate programs only, so the 30 Hour Certificate does not open it, unlike its old plan)
    - [x] 134.9d Its students with their plans, enrollments, progress and results, telling nobody (checked 2026-12-30: all 120 active course enrollments open; 9 video library ones shut, 4 people waiting on 134.9c's question and 3 with only the free account)
    - [x] 134.9e Its pages rebuilt as blocks that look like the old ones (checked 2026-12-30: words compared signed out, several compared by eye)
  - [x] 134.10 Signed-in staff see a thin bar on the public site: edit what is on screen, add something new, open the admin (owner, 2026-12-29)
  - [x] 134.11 Drop-down and phone menus wear the header's colours and the theme's (reported 2026-12-29)
  - [x] 134.12 An avatar in the header, the person's picture or initials, opening their account menu; they can add a picture (owner, 2026-12-29)
  - [x] 134.13 Course and lesson screens like a learning system: lesson list beside the lesson, progress, next and previous, well-fitted video and documents, gentle transitions; checked from start to finish as a student (owner, 2026-12-29)
  - [x] 134.14 Transferred students keep part-way lesson progress and their certificates: the Tutor export carries only completed courses and handed-in work (found 2026-12-29) (exact lesson ticks brought over 2026-12-29, the estimates replaced; certificates given for programs only, not single courses, as the old site gave none for courses: owner, 2026-12-30)
    - [x] 134.14a A certificate prints on letter paper or as a numbered wallet card with a code to scan (owner, 2026-12-30)
    - [x] 134.14b Public forms check that a person is sending them, and a Sign-up form block puts the form on any page (owner, 2026-12-30)
    - [x] 134.14c Shop search, sorting and category counts; product covers shown whole (owner, 2026-12-30)
    - [x] 134.14d The AI companion is on every page; it reads people and orders and, on a yes, changes them and publishes designs; it translates. Not roles, payments, passwords or keys (owner, 2026-12-30)
    - [x] 134.14e Language is a dropdown, and Translate what is missing also translates pages, posts, products and courses (owner, 2026-12-30)
  - [x] 134.15 A fuller staff bar; the builder has a way to the admin and the page; edit screens ask before unsaved changes are left (owner, 2026-12-29)
  - [x] 134.16 History that shows what changed between two saves, and history for lessons, courses, products and events, not only pages and posts (owner asked 2026-12-29)
  - [x] 134.17 A sign-in page on the public site; signed-in people are not sent to the admin from sign-in or sign-up (reported 2026-12-29)
  - [x] 134.18 A long application can be what a site asks at sign-up, held for approval (owner, 2026-12-29)
  - [x] 134.19 The training school's certification page: course options two to a row, tighter spacing (owner, 2026-12-29)
  - [x] 134.20 Still missing on the training school's site: single classes bought on their own, the form for testing a new counselee, the remaining lecture videos (found 2026-12-29; done 2026-12-30: the practicum forms are on a members' page, the videos were copied earlier; single classes are not sold for now, the owner may add it later by putting a price on a course and publishing the Single Course Plan page: owner, 2026-12-30)
  - [x] 134.21 A long form can be saved and finished later, by signed-in people; forms can be for signed-in people only and can write to a second address they name (2026-12-29)
  - [x] 134.22 On phones the header's buttons stay on the top line (reported 2026-12-29)
  - [x] 134.23 Staff can email someone a password link, or copy one to hand over; old administrators come over as administrators (asked 2026-12-29)
  - [x] 134.24 The old payment plans in full: set payments on programs, a code with its own number of payments, a first-year price for the video library (asked 2026-12-29)
  - [x] 134.25 Lessons held back as before: in order, or some days after joining (asked 2026-12-29)
  - [x] 134.26 Not needed: the free video pages are retired (owner, 2026-12-29)
  - [x] 134.27 Past form entries brought over, both sites, with their attached files (done 2026-12-30): retired forms are kept closed, named "Old site: …"; two files were already missing on the old shop
  - [x] 134.28 Students' own notes on lessons: a notes box, and the old notes brought over (done 2026-12-30); notes made in the old video library sit under the same lecture in its course
  - [x] 134.29 Forms: each sends the sender and staff what the old one did, sign-in-only as before; the two practicum forms made (2026-12-29; the old practicum dashboard, only on a test page, is not rebuilt)
  - [x] 134.30 Pop-ups: the getting-started video is on the home page; the other two had no button that opened them (2026-12-29)
  - [x] 134.31 Mailing lists: registered users are all members; the certification students are a group (2026-12-29)
  - [x] 134.32 The video library keeps what each member has watched; the old ticks for it had nowhere to go (found 2026-12-29; done 2026-12-30, 224 old ticks for 18 members brought over)
  - [x] 134.37 My account is laid out for phones: cards, courses first with a full-width Continue button (reported 2026-12-30)
  - [x] 134.33 Final copy at the switch: one run that brings only what is new or changed on the old sites since the first copy, without doubling anything (courses would be doubled today), keeping the work done here (asked 2026-12-30; built as `cms:final-copy`, not yet rehearsed on the real old sites: that is in the testing block)
  - [x] 134.34 The training school's payment history: 407 payments there, none here (found 2026-12-30; done 2026-12-30: 191 taken payments brought over as past orders, 4 of them given back; free joinings and tries never paid are left out)
  - [x] 134.35 The training school's course questions and answers, 20 there (found 2026-12-30; done 2026-12-30: students ask under a lesson or course and only they and staff see it, staff answer under Learning, Questions; 27 old questions and 31 answers brought over)
  - [x] 134.36 The training school's two practicum counselee records (found 2026-12-30; done 2026-12-30: they had already come over with the past form entries, 134.27; the student, status and session number were added to those entries. Any added there before the switch come with a fresh form export)

### Academy and seminary (owner, 2026-12-30; for later sites; built before the testing block)
- [x] 135. An academy module a site can turn on, building on courses, programs and payments ([plan](ACADEMY.md), agreed by the owner)
  - [x] 135.1 Terms and classes: what is taught when, who teaches it, who is registered, attendance
  - [x] 135.2 Assignments, tests, grades for each class and term, and a transcript
  - [x] 135.3 Roles for different jobs (principal, secretary, teacher, bursar, store manager; dorm supervisor with 135.5), one person may hold several, and teachers manage the lessons, assignments and tests of their own classes (owner, 2026-12-30)
  - [x] 135.4 Tuition and fees: charged by term or credit, paid at once or in set payments, with what is owed shown to student and staff
  - [x] 135.4a Tuition discounts: a standing discount on a student, and discount codes good on tuition (owner, 2026-12-30)
  - [x] 135.5 Dorms: buildings, rooms and beds, and who is assigned where for each term

- [x] 135a. Review of everything built: code (safety, money, correctness), workflow, design, light and dark, phones and Spanish; findings fixed (owner, 2026-12-30; screens were sampled, not every one in every mode)
- [x] 135b. Read the parts the review did not reach: theme import, self-update and the installer, the importers for safety, PayPal subscriptions, tax files and USPS, newsletter services, shared courses and products, form and event payments, emails and the setup wizard on screen

- [x] 135c. Found still to build (search of the scope against the code, 2026-12-31):
  - [x] 135c.1 Real sites use MySQL or MariaDB: every database change and test runs there as well as on SQLite (run on MariaDB 10.4; MySQL 8 itself not yet tried)
  - [x] 135c.2 Fix what the last review finds (connections, the AI endpoints, invites, imports, store imports, follower and order emails)
  - [x] 135c.3 Who is told: the site chooses accounts and other addresses for applications, course questions, work to mark, payment plans and subscriptions, as the scope says of every staff message
  - [x] 135c.4 Bring over WordPress posts, with their categories and writers
  - [x] 135c.5 What the AI does to people and orders is listed under AI changes too
  - [x] 135c.6 The AI can also work on assignments, tests, terms, classes, discount codes, member levels, groups and more settings; still not roles, payments, passwords or keys
  - [x] 135c.7 Course parts: lessons grouped under headings, in place of the part name written into each title
  - [x] 135c.8 Bring a WordPress site over from the admin, for hosts with no command line (export files are uploaded there too: 135d.1)
  - [x] 135c.9 A sitemap, a description for each page and what is shown when a link is shared
  - [x] 135c.10 The orders screen no longer says an order can be refunded from it
  - [x] 135c.11 Old web addresses lead to the new pages: the means is built now; trying it waits for the switch (150)

- [x] 135d. Asked for before testing (owner, 2026-12-31):
  - [x] 135d.1 Courses, past form entries and lesson notes, payments and ticks can be uploaded and imported from the admin
  - [x] 135d.2 An order can be refunded from the order screen, in whole or in part, through PayPal
  - [x] 135d.3 Every database change and test runs on MySQL 8 (MySQL 8.4.11; one setup-wizard check is skipped there)

- [x] 135e. Event pages look like the old site: pictures, dates and addresses in the list, the form boxed with a button down to it (owner, 2026-12-31) (rebuilt to the old full-width layout, with search, past events and a page heading)
- [x] 135f. Imported pages lose nothing: designed lists and fold-outs come across, a PDF is shown on the page, and cards can be set two, three or four in a row (owner, 2026-12-31)
- [x] 135g. Every menu page on the Hope test site looks like the old site at full width (owner, 2026-12-31) (members-only pages too; the account page keeps our own layout)
- [x] 135h. The shop can open on category pictures, and sound recordings play in the site's colours (owner, 2026-12-31)
- [x] 135i. The wallet card for a card printer is bank-card size (CR80), which an Evolis Badgy100 takes (owner, 2026-12-31)
- [x] 135j. Admin walked through again for people not used to computers, and the AI companion reaching further: course applications, student questions, newsletter drafts (owner, 2026-12-31)
- [x] 135k. Admin walked as teacher, secretary and editor; from a comparison with other builders: add a block by pressing, a warning before unsaved work is lost, copy a page, old addresses kept when one changes (owner, 2027-01-01)
- [x] 135l. A trash for pages, posts and files; where a picture is used; changing a picture on the page; a warning when someone else is editing the same thing (owner, 2027-01-01)
- [x] 135m. Easier everyday work, from a second walk and comparison with other builders: big photos made smaller, drag files in to upload, pick a page when making a link, search the whole admin (Ctrl+K), a preview link for a draft, replace a file keeping its address, copy an event or product, download sign-ups and people (owner, 2027-01-01)
- [x] 135n. Work is not lost: changes not saved are kept on the device and offered back, and pasting from Word keeps headings, lists and links (owner, 2026-12-31)
- [x] 135o. Pictures: crop, turn, undo, and choose the part that stays in view (owner, 2026-12-31)
- [x] 135p. Site upkeep: pages published at a set time, a broken link check, a backup to download and a first-steps list (owner, 2026-12-31)
- [x] 135q. Any website: a photo gallery, smaller pictures for small screens, own search wording per page, search-engine tags for events, articles and products, and a cookie notice (owner, 2026-12-31)
- [x] 135r. Selling and booking: recurring payments through any form, appointment booking, waiting lists, gift cards and product reviews (owner, 2026-12-31)
- [x] 135s. Content and community: a podcast feed, a month calendar of events, related posts and products, moderated comments, a member directory people opt into, and members downloading their data or asking to be removed (owner, 2026-12-31)
- [x] 135t. Workflow (owner, 2027-01-01): act on everything waiting from the dashboard, one page per person, see the site as a visitor or member, sign in by an emailed link
- [x] 135u. More (owner, 2027-01-01): money and sales report, donations with yearly statements, unfinished cart reminder, low stock notice, event check-in
- [x] 135v. Walk the newest screens as a new user, at desktop and phone size, and fix what is awkward (owner, 2027-01-01)
- [x] 135w. Walk every other screen, the builder and dark mode included, and fix what is found (owner, 2027-01-01)

### Testing by the owner (last, after all building, and after the first site is rebuilt: owner, 2026-12-28)
- [ ] 136. Owner runs the setup wizard on a fresh test site
- [ ] 137. Owner tries a real sign-up, a form notice, a PayPal test payment and a set of monthly payments with real mail and keys
- [ ] 138. Check the site and the installed app on a real phone
- [ ] 139. Owner connects a real Pirate Ship account and an order makes the round trip (101)
- [ ] 140. Owner tries USPS rates with real keys, at home and abroad, and checks an exact city tax rate; the ten postal code rates copied from the old shop are then removed (97, 134.8c)
- [ ] 141. Owner sends a product from one live site to another (99)
- [ ] 142. Owner tries two live sites together: one sign-in, sending pages, courses and a theme, and orders across sites (32, 33, 113, 125)
- [ ] 143. Owner tries an update from the Updates screen on a real host, and reads the emails in their mail program (17, 44)
- [ ] 144. Owner tries machine translation with a real key, and sending a wording fix to the repository (37, 65)
- [ ] 145. Owner connects a real email service account and a newsletter reaches a test list (128)
- [ ] 146. Owner tries the companion with a real OpenRouter key: a content change, a restyle, a piece of code, one change on a second site of a circle, and undoing each (129, 130, 131)
- [ ] 147. Owner makes an app icon and a picture with a real OpenRouter key, and keeps one (132)
- [ ] 148. Owner connects Claude to a live site with a personal key and has it make a change, then undoes it (133)
- [ ] 149. Owner compares the rebuilt pages with the old ones; the members-only pages and editing a brought page in the builder are checked while signed in (was 134.2c)
- [ ] 150. At the switch: old web addresses are tried and lead to the new ones (was 134.6)
- [ ] 151. Owner enters PayPal keys and pays for a shop order by card (was 134.7; the checkout uses PayPal, not Square)
- [ ] 152. A rehearsal of the last copy with fresh exports from both old sites, and its list of changes read through (134.33)
- [ ] 153. Before the switch: the old school site still has 4 PayPal subscriptions billing; the owner decides how each is moved or ended, so nobody is charged for access this site does not know about (found 2026-12-30, was 134.38)
