# Working list (for Claude)

Read this before starting work.
- Built items are listed first, the rest after them in build order. A fault found in a built item unticks that item; it is not listed as new work. Nothing sits above something it needs.
- Take the first unticked item.
- The owner tests after the building (owner, 2026-12-26). A built item is ticked once our own tests and a local check pass.
- A new request gets its own line, in its place in the order, before work on it starts. Scope is in [SYSTEM.md](SYSTEM.md).
- After every deploy, open sign-in in a browser and confirm the scripts load.
- One system, no phases: nothing replaces a live site until every line is ticked.

**Next:** 8. Install on ordinary PHP hosting by command (`cms:setup`)

## Built

### Setup and deployment
- [x] 1. Commit and push the move to plain PHP hosting
- [x] 2. Owner sets a password on both test sites and signs in
- [x] 3. Enter SMTP details and send a real test email
- [x] 4. Connect the two test sites to each other on the live servers
- [x] 5. Menu says to turn on two-step sign-in while connected sites are hidden
- [x] 6. Menu in a logical order, settings last
- [x] 7. Study and document themes and page builders
- [ ] 8. Install on ordinary PHP hosting by command (`cms:setup`). Not done: security
- [x] 9. Two test sites online
- [x] 10. Setup wizard: server check
- [x] 11. Setup wizard: database (SQLite or MySQL)
- [ ] 12. Setup wizard: site name, address and owner account. Not done: security
- [x] 13. Setup wizard: mail
- [x] 14. Download with packages included, for hosts without command-line access
- [x] 15. After uploading a newer version without a command line, apply database changes from the browser
- [x] 16. Updating never overwrites a site's settings, database or uploads
- [ ] 17. Updates screen in the admin that installs from GitHub (tried on an old copy, 2026-12-26). Not done: a failed update cannot be undone
- [x] 18. Updating removes files the new version no longer has

### Users and access
- [ ] 19. Staff roles. Not done: security
- [x] 20. Member levels
- [ ] 21. Church and group accounts. Not done: Groups slows down with many accounts
- [x] 22. Two-step sign-in
- [x] 23. Admin rebuilt in React, Filament removed (owner, 2026-12-26)
- [ ] 24. Password reset. Not done: security
- [x] 25. Mail (SMTP) settings screen

### Connected sites
- [ ] 26. Connect sites with a one-time code. Not done: security
- [x] 27. Circles
- [x] 28. Site status check
- [x] 29. Remote calls say who is acting, and the receiving site logs it
- [x] 30. Screen to grant one site, one circle or all
- [x] 31. Site switcher (opens that site's admin)
- [ ] 32. One sign-in across connected sites. Not done: security
- [x] 33. Users and content across sites

### Languages and appearance
- [x] 34. Light and dark on the public site and admin, with a switch
- [ ] 35. All strings translatable, managed on one screen. Not done: form notices to staff always go out in English
- [x] 36. Add languages, and a language switch
- [ ] 37. Edit the English, then click to translate into the other languages. Not done: security
- [x] 38. Public site and admin install as apps (PWA), with an offline page
- [x] 39. Pop-ups to install and to turn on notifications, as site modals
- [ ] 40. Push notifications to installed apps. Not done: test notification says sent when refused
- [x] 41. Notices go out by push and email from one place
- [x] 42. Settings are one page with tabs, at the foot of the menu
- [x] 43. This device shows on or off, with a way to turn it off
- [ ] 44. Styled email and notifications. Not done: security

### Content
- [x] 45. Pages
- [x] 46. Posts
- [x] 47. Media library
- [x] 48. Menus: header and footer, one level of submenu, drag to order
- [x] 49. Menu button on phones; links that do not fit move under More on wide screens (owner, 2026-12-26)
- [x] 50. Menu links for everyone, signed-in people or visitors; sign in and out link (owner, 2026-12-26)
- [x] 51. Header buttons with your own wording, link and colour (owner, 2026-12-26)
- [x] 52. Announcements: strip above the header or pop-up, scheduled, with or without an end (owner, 2026-12-26)
- [ ] 53. Forms: build them, put them on a page, entries kept and downloadable, notices by email and push, spam limits. Not done: security
- [ ] 54. Form automations: reply to the sender, tell particular people by answer, send the entry to another service (owner, 2026-12-26). Not done: security
- [ ] 55. Payments on forms through PayPal: fees and gifts (owner, 2026-12-26); the store uses the same. Not done: security
- [x] 56. Visitors make their own accounts: off, open, or approval needed, chosen on each site (owner, 2026-12-26)
- [x] 57. Choose who is emailed about sign-ups and form entries, account or not (owner, 2026-12-26)
- [x] 58. Form rules on any question, telling a person or any email address (owner, 2026-12-26)
- [x] 59. Custom sign-up forms: each site asks its own questions when someone makes an account (owner, 2026-12-26)
- [x] 60. Member numbers each site can design: its own pattern, what each count runs within, where it starts, issued at sign-up or on approval ([design](SYSTEM.md#member-numbers-owner-2026-12-26))
- [x] 61. Sign in with a member number as well as email, and show the number to its member
- [ ] 62. Give number button for people added by hand (owner, 2026-12-26). Not done: no next number on New user when it depends on an answer
- [x] 63. Page builder: check existing packages

## To build, in order

### Languages, app and accounts
- [ ] 64. Translate page and post content, and your own menu links, header buttons, announcements, forms and sign-up questions
- [ ] 65. Each site's own app icon, from the media library
- [ ] 66. Each person chooses which notices they get, and in which language
- [ ] 67. Add a form sender to a group
- [ ] 68. Warn about likely duplicate sign-ups; decline a sign-up; let each site word its sign-up messages
- [ ] 69. Menus by member level
- [ ] 70. Pages, posts and files for signed-in people or a member level only

### Design foundation
- [ ] 71. Open and try live theme demos (ThemeForest and others), and record layouts and features worth having (four home pages opened so far; inner pages and a recovery ministry design still to see)
- [ ] 72. Design tokens
- [ ] 73. Style variations, light and dark
- [ ] 74. Sections and blocks: the one block model the editors, themes, translation and AI all use

### Editors
- [ ] 75. Block editor
- [ ] 76. Page builder: full-screen editor on Puck, blocks drawn by the server ([notes](PAGEBUILDER.md))
- [ ] 77. Page builder: drag, drop and reorder sections and blocks, with live preview
- [ ] 78. Page builder: columns, spacing and style for each block, on phone, tablet and desktop
- [ ] 79. Page builder: saved blocks and ready-made page layouts
- [ ] 80. Page builder: undo, drafts and page history

### Theming ([design](THEMING.md))
- [ ] 81. Templates per page type, for what exists; each later part adds its own
- [ ] 82. Header and footer builder
- [ ] 83. Theme, site and page layers
- [ ] 84. Updating never overwrites theme and layout customizations (with the theme layers)
- [ ] 85. Live preview, draft and rollback

### Store
- [ ] 86. Check existing Laravel store packages
- [ ] 87. Products
- [ ] 88. Products for everyone or for registered users only
- [ ] 89. Orders
- [ ] 90. Payments
- [ ] 91. Shipping
- [ ] 92. Cart and checkout
- [ ] 93. Shared catalogue: manage products on one site and send them to connected sites (owner, 2026-12-26)
- [ ] 94. Each site's own price and discount codes for a shared product

### Courses (LMS)
- [ ] 95. Courses and lesson player
- [ ] 96. Enrollment
- [ ] 97. Progress that survives re-enrollment
- [ ] 98. Approval that sends the payment link and enrolls
- [ ] 99. Certificates
- [ ] 100. Orders and courses across sites

### Memberships
- [ ] 101. Paid and free access to content and video

### Ministry pieces
- [ ] 102. Events
- [ ] 103. Prayer letters

### Finished themes and starter sites
- [ ] 104. Finished theme, good-looking and checked on phone and desktop: church
- [ ] 105. Finished theme: recovery ministry
- [ ] 106. Finished theme: nonprofit
- [ ] 107. Finished theme: store
- [ ] 108. Finished theme: school and courses
- [ ] 109. Starter sites
- [ ] 110. Theme import, export and sharing across a circle

### AI and MCP
- [ ] 111. Log of every AI change, with undo
- [ ] 112. AI companion through OpenRouter, able to change anything, code included
- [ ] 113. AI works across the circle in use
- [ ] 114. MCP, within a user's permissions

### Testing by the owner (after building)
- [ ] 115. Owner runs the setup wizard on a fresh test site
- [ ] 116. Owner tries a real sign-up, a form notice and a PayPal test payment with real mail and keys
- [ ] 117. Check the site and the installed app on a real phone

### Migration (owner: after the system is built)
- [ ] 118. Rebuild an existing WordPress site in full here, with its pages, posts, media, members and the numbers they already have, forms, events and store (owner, 2026-12-26)
