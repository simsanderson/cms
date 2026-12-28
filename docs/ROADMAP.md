# Working list (for Claude)

Read this before starting work.
- Built items are listed first, the rest after them in build order. A fault found in a built item unticks that item; it is not listed as new work. Nothing sits above something it needs.
- Take the first unticked item.
- The owner tests after the building (owner, 2026-12-26). A built item is ticked once our own tests and a local check pass.
- A new request gets its own line, in its place in the order, before work on it starts. Scope is in [SYSTEM.md](SYSTEM.md).
- After every deploy, open sign-in in a browser and confirm the scripts load.
- One system, no phases: nothing replaces a live site until every line is ticked.

**Next:** 51. Header buttons with your own wording, link and colour (owner, 2026-12-26)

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
- [ ] 51. Header buttons with your own wording, link and colour (owner, 2026-12-26). Unfinished: the "Centred" header leaves out the header buttons and the member number (found 2026-12-28)
- [x] 52. Announcements: strip above the header or pop-up, scheduled, with or without an end (owner, 2026-12-26)
- [x] 53. Forms: build them, put them on a page, entries kept and downloadable, notices by email and push, spam limits
- [x] 54. Form automations: reply to the sender, tell particular people by answer, send the entry to another service (owner, 2026-12-26)
- [x] 55. Payments on forms through PayPal: fees and gifts (owner, 2026-12-26); the store uses the same
- [x] 56. Visitors make their own accounts: off, open, or approval needed, chosen on each site (owner, 2026-12-26)
- [x] 57. Choose who is emailed about sign-ups and form entries, account or not (owner, 2026-12-26)
- [x] 58. Form rules on any question, telling a person or any email address (owner, 2026-12-26)
- [ ] 59. Custom sign-up forms: each site asks its own questions when someone makes an account (owner, 2026-12-26). Unfinished: people who join by invitation are not asked the sign-up questions and get no number if it needs one (found 2026-12-28)
- [ ] 60. Member numbers each site can design: its own pattern, what each count runs within, where it starts, issued at sign-up or on approval ([design](SYSTEM.md#member-numbers-owner-2026-12-26)). Unfinished: a number typed by hand can be given out again after that account is gone (found 2026-12-28)
- [x] 61. Sign in with a member number as well as email, and show the number to its member
- [x] 62. Give number button for people added by hand (owner, 2026-12-26)
- [x] 63. Page builder: check existing packages

### Spanish (owner, 2026-12-26)
- [x] 64. Ships with English and Spanish; the setup wizard offers either
- [x] 65. Send wording fixes from a maintainer's site back to the GitHub repository

## To build, in order

### Languages, app and accounts
- [ ] 66. Translate page and post content, and your own menu links, header buttons, announcements, forms and sign-up questions. Unfinished: text over 5,000 characters cannot be translated on the Translations screen (found 2026-12-28)
- [x] 67. Each site's own app icon, from the media library
- [x] 68. Each person chooses which notices they get, and in which language
- [x] 69. Add a form sender to a group
- [ ] 70. Warn about likely duplicate sign-ups; decline a sign-up; let each site word its sign-up messages. Unfinished: no warning when staff add a person; a site cannot choose what is compared or which words to ignore (found 2026-12-28)
- [x] 71. Menus by member level
- [x] 72. Pages, posts and files for signed-in people or a member level only

### Design foundation
- [x] 73. Open and try live theme demos (ThemeForest and others), and record layouts and features worth having ([what was seen](THEMING.md))
- [x] 74. Design tokens
- [x] 75. Style variations, light and dark; emails take the chosen style's colour too
- [x] 76. Sections and blocks: the one block model the editors, themes, translation and AI all use

### Editors
- [x] 77. Block editor
- [ ] 78. Page builder: full-screen editor on Puck, blocks drawn by the server, text typed straight onto the page ([notes](PAGEBUILDER.md)). Unfinished: the name in the copyright line cannot be typed on the page (found 2026-12-28)
- [x] 79. Page builder: drag, drop and reorder sections and blocks, with live preview
- [ ] 80. Page builder: columns, spacing and style for each block, on phone, tablet and desktop. Unfinished: the width setting does nothing inside a section or column (found 2026-12-28)
- [ ] 81. Page builder: saved blocks and ready-made page layouts. Unfinished: adding a saved block to a header or footer replaces all of it, without saying so (found 2026-12-28)
- [x] 82. Page builder: undo, drafts and page history

### Theming ([design](THEMING.md))
- [x] 83. Search the public site: pages and posts, showing each person only what they may read
- [ ] 84. Templates per page type, for what exists; each later part adds its own. Unfinished: cart, checkout, order and account pages have no template (found 2026-12-28)
- [x] 85. Header and footer builder
- [x] 86. Theme, site and page layers
- [x] 87. Updating never overwrites theme and layout customizations (with the theme layers)
- [ ] 88. Live preview, draft and rollback. Unfinished: "View" on an old layout opens the home page; the sticky header switch and saving a published page go public at once (found 2026-12-28)

### Store
- [x] 89. Check existing Laravel store packages ([findings](STORE.md))
- [ ] 90. Products. Unfinished: a file that a product sells can be deleted, leaving buyers with nothing to download (found 2026-12-28)
- [x] 91. Products for everyone or for registered users only
- [ ] 92. Orders. Unfinished: the tracking number is not shown after sending; a sent order can be cancelled into stock; cancelling tells no one; no search by order number; buyers get no push (found 2026-12-28)
- [ ] 93. Payments. Unfinished: a buyer can pay twice after a lost answer; unconfirmed, held and refunded payments are never rechecked (found 2026-12-28)
- [x] 94. Shipping
- [x] 95. Cart and checkout
- [ ] 96. Sales tax: rates you set by country, state and postal code, charged at checkout and shown on the order (owner, 2026-12-27). Unfinished: leaving the postal code blank can avoid tax set by postal code; one field hint is not translatable (found 2026-12-28)
- [ ] 97. USPS rates at checkout, from each product's weight, beside your own flat ways of sending (owner, 2026-12-27). Unfinished: an item with no weight can leave checkout with no way to send or pay; large parcels are priced as ordinary ones (found 2026-12-28)
- [x] 98. Pirate Ship: send paid orders to it as a spreadsheet and bring tracking numbers back; it has no connection a site like ours can use directly (owner, 2026-12-27)
- [ ] 99. Shared catalogue: manage products on one site and send them to connected sites (owner, 2026-12-26). Unfinished: unpublishing does not stop copies selling; category changes and choice names are not carried over; a failed file fetch still says sent (found 2026-12-28)
- [ ] 100. Each site's own price and discount codes for a shared product. Unfinished: "Use that price" does not restore the prices of choices (found 2026-12-28)
- [x] 101. Pirate Ship connected directly: it takes paid orders and returns tracking numbers by itself, our site answering as WooCommerce does; the spreadsheet stays (owner, 2026-12-28)
- [ ] 102. My account: a signed-in person finds what they bought, their downloads and their courses in one place, one press from any page, easy and plain to get around (owner, 2026-12-28)

### Courses (LMS) ([design](LMS.md))
- [ ] 103. Courses and lesson player: a lesson can be text, documents and resources, audio, video or a YouTube or Vimeo link, alone or together (owner, 2026-12-28)
- [ ] 104. Programs (certificate, master's, doctorate): each holds courses, and a course can be in more than one; a program can require another first, and staff can let a student skip it
- [ ] 105. Assignments that staff mark, and tests
- [ ] 106. Enrollment, on the courses' own pages, not in the shop; paying enrols the student (owner, 2026-12-27)
- [ ] 107. Progress that survives re-enrollment
- [ ] 108. Approval that sends the payment link and enrolls
- [ ] 109. Pay for a program in full or in set payments over time; a missed payment tells staff and the student by email and push, and staff decide
- [ ] 110. Certificates
- [ ] 111. Orders and courses across sites

### Memberships
- [ ] 112. Paid and free access to content and video
- [ ] 113. Video library, separate from courses in look and sorting: paid monthly or yearly, and a switch on each program or other thing sold says whether it includes the library, and for how long after finishing

### Ministry pieces
- [ ] 114. Events
- [ ] 115. Sermons: speaker, passage, series and service; sound, video or a PDF; a list people can filter, and a section showing the latest
- [ ] 116. Prayer letters and several blogs: each missionary or evangelist has their own page and address, writes only their own, a letter typed on the page or an uploaded PDF shown on it (readable on phones too, with a link to download it), and people can follow the ones they choose by email

### Finished themes and starter sites
- [ ] 117. Finished theme, good-looking and checked on phone and desktop: church
- [ ] 118. Finished theme: recovery ministry
- [ ] 119. Finished theme: nonprofit
- [ ] 120. Finished theme: store
- [ ] 121. Finished theme: school and courses
- [ ] 122. Starter sites
- [ ] 123. Theme import, export and sharing across a circle

### AI and MCP
- [ ] 124. Log of every AI change, with undo
- [ ] 125. AI companion through OpenRouter, able to change anything, code included
- [ ] 126. AI works across the circle in use
- [ ] 127. AI makes pictures through OpenRouter, the app icon first: describe it, see choices, keep one in Media
- [ ] 128. MCP, within a user's permissions

### Testing by the owner (after building)
- [ ] 129. Owner runs the setup wizard on a fresh test site
- [ ] 130. Owner tries a real sign-up, a form notice and a PayPal test payment with real mail and keys
- [ ] 131. Check the site and the installed app on a real phone
- [ ] 132. Owner connects a real Pirate Ship account and an order makes the round trip (101)
- [ ] 133. Owner tries USPS rates with real keys (97)
- [ ] 134. Owner sends a product from one live site to another (99)

### Migration (owner: after the system is built)
- [ ] 135. Rebuild an existing WordPress site in full here, with its pages, posts, media, members and the numbers they already have, forms, events and store (owner, 2026-12-26)
