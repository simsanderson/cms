# Working list (for Claude)

Read this before starting work.
- Every item has a number, and the numbers are the build order. Nothing sits above something it needs.
- Take the first unticked item.
- The owner tests after the building (owner, 2026-12-26). A built item is ticked once our own tests and a local check pass.
- A new request gets its own line, in its place in the order, before work on it starts. Scope is in [SYSTEM.md](SYSTEM.md).
- After every deploy, open sign-in in a browser and confirm the scripts load.
- One system, no phases: nothing replaces a live site until every line is ticked.

**Next:** 10. Setup wizard: server check

## Setup and deployment
- [x] 1. Commit and push the move to plain PHP hosting
- [x] 2. Owner sets a password on both test sites and signs in
- [x] 3. Enter SMTP details and send a real test email
- [x] 4. Connect the two test sites to each other on the live servers
- [x] 5. Menu says to turn on two-step sign-in while connected sites are hidden
- [x] 6. Menu in a logical order, settings last
- [x] 7. Study and document themes and page builders
- [x] 8. Install on ordinary PHP hosting by command (`cms:setup`)
- [x] 9. Two test sites online
- [ ] 10. Setup wizard: server check. Not done: does not check that uploads can be saved
- [x] 11. Setup wizard: database (SQLite or MySQL)
- [ ] 12. Setup wizard: site name, address and owner account. Not done: on SQLite a capital letter in the owner email blocks sign-in
- [x] 13. Setup wizard: mail
- [x] 14. Download with packages included, for hosts without command-line access
- [x] 15. After uploading a newer version without a command line, apply database changes from the browser
- [ ] 16. Updating never overwrites a site's settings, database or uploads. Not done: public/.htaccess is overwritten
- [x] 17. Updates screen in the admin that installs from GitHub (tried on an old copy, 2026-12-26)
- [x] 18. Updating removes files the new version no longer has

## Users and access
- [ ] 19. Staff roles. Not done: the sign-in limit can be got around; the only owner can demote themselves
- [x] 20. Member levels
- [ ] 21. Church and group accounts. Not done: a group has no sign-in or number of its own
- [ ] 22. Two-step sign-in. Not done: no way to reset two-step for someone locked out
- [x] 23. Admin rebuilt in React, Filament removed (owner, 2026-12-26)
- [ ] 24. Password reset. Not done: a reset link can be pointed at another site
- [x] 25. Mail (SMTP) settings screen

## Connected sites
- [x] 26. Connect sites with a one-time code
- [x] 27. Circles
- [x] 28. Site status check
- [x] 29. Remote calls say who is acting, and the receiving site logs it
- [x] 30. Screen to grant one site, one circle or all
- [x] 31. Site switcher (opens that site's admin)
- [ ] 32. One sign-in across connected sites. Not done: capital letters in an email, and www against no www
- [x] 33. Users and content across sites

## Languages and appearance
Every screen is built for light and dark, and every string goes through `__()`.
- [x] 34. Light and dark on the public site and admin, with a switch
- [x] 35. All strings translatable, managed on one screen
- [x] 36. Add languages, and a language switch
- [x] 37. Edit the English, then click to translate into the other languages
- [ ] 38. Translate page and post content, and your own menu links, header buttons, announcements, forms and sign-up questions
- [x] 39. Public site and admin install as apps (PWA), with an offline page
- [ ] 40. Each site's own app icon, from the media library
- [x] 41. Pop-ups to install and to turn on notifications, as site modals
- [x] 42. Push notifications to installed apps
- [x] 43. Notices go out by push and email from one place
- [ ] 44. Each person chooses which notices they get, and in which language
- [x] 45. Settings are one page with tabs, at the foot of the menu
- [x] 46. This device shows on or off, with a way to turn it off
- [x] 47. Styled email and notifications

## Content
- [x] 48. Pages
- [x] 49. Posts
- [x] 50. Media library
- [x] 51. Menus: header and footer, one level of submenu, drag to order
- [x] 52. Menu button on phones; links that do not fit move under More on wide screens (owner, 2026-12-26)
- [x] 53. Menu links for everyone, signed-in people or visitors; sign in and out link (owner, 2026-12-26)
- [x] 54. Header buttons with your own wording, link and colour (owner, 2026-12-26)
- [x] 55. Announcements: strip above the header or pop-up, scheduled, with or without an end (owner, 2026-12-26)
- [x] 56. Forms: build them, put them on a page, entries kept and downloadable, notices by email and push, spam limits
- [x] 57. Form automations: reply to the sender, tell particular people by answer, send the entry to another service (owner, 2026-12-26)
- [ ] 58. Payments on forms through PayPal: fees and gifts (owner, 2026-12-26); the store uses the same. Not done: Ask PayPal marking paid tells nobody
- [ ] 59. Add a form sender to a group
- [x] 60. Visitors make their own accounts: off, open, or approval needed, chosen on each site (owner, 2026-12-26)
- [ ] 61. Choose who is emailed about sign-ups and form entries, account or not (owner, 2026-12-26). Not done: nobody is told of a sign-up when sign-up is open
- [ ] 62. Form rules on any question, telling a person or any email address (owner, 2026-12-26). Not done: a rule on a tick box crashes
- [x] 63. Custom sign-up forms: each site asks its own questions when someone makes an account (owner, 2026-12-26)
- [ ] 64. Member numbers each site can design: its own pattern, what each count runs within, where it starts, issued at sign-up or on approval ([design](SYSTEM.md#member-numbers-owner-2026-12-26)). Not done: the next number is not offered when adding by hand
- [ ] 65. Sign in with a member number as well as email, and show the number to its member. Not done: a member lands on an error on a site with no home page
- [x] 66. Give number button for people added by hand (owner, 2026-12-26)
- [ ] 67. Warn about likely duplicate sign-ups; decline a sign-up; let each site word its sign-up messages
- [ ] 68. Menus by member level
- [ ] 69. Pages, posts and files for signed-in people or a member level only
- [ ] 70. Block editor
- [x] 71. Page builder: check existing packages
- [ ] 72. Page builder: full-screen editor on Puck, blocks drawn by the server ([notes](PAGEBUILDER.md))
- [ ] 73. Page builder: drag, drop and reorder sections and blocks, with live preview
- [ ] 74. Page builder: columns, spacing and style for each block, on phone, tablet and desktop
- [ ] 75. Page builder: saved blocks and ready-made page layouts
- [ ] 76. Page builder: undo, drafts and page history

## Theming ([design](THEMING.md))
- [ ] 77. Open and try live theme demos (ThemeForest and others), and record layouts and features worth having. Not done: only four demos, home pages only
- [ ] 78. Design tokens
- [ ] 79. Style variations, light and dark
- [ ] 80. Sections and blocks
- [ ] 81. Templates per page type
- [ ] 82. Header and footer builder
- [ ] 83. Theme, site and page layers
- [ ] 84. Updating never overwrites theme and layout customizations (with the theme layers)
- [ ] 85. Starter sites
- [ ] 86. Finished themes, good-looking and checked on phone and desktop: church
- [ ] 87. Finished theme: recovery ministry
- [ ] 88. Finished theme: nonprofit
- [ ] 89. Live preview, draft and rollback
- [ ] 90. Theme import, export and sharing across a circle

## Store
- [ ] 91. Check existing Laravel store packages
- [ ] 92. Products
- [ ] 93. Shared catalogue: manage products on one site and send them to connected sites (owner, 2026-12-26)
- [ ] 94. Products for everyone or for registered users only
- [ ] 95. Cart and checkout
- [ ] 96. Payments
- [ ] 97. Shipping
- [ ] 98. Orders
- [ ] 99. Each site's own price and discount codes for a shared product
- [ ] 100. Finished theme: store

## Courses (LMS)
- [ ] 101. Courses and lesson player
- [ ] 102. Enrollment
- [ ] 103. Progress that survives re-enrollment
- [ ] 104. Approval that sends the payment link and enrolls
- [ ] 105. Certificates
- [ ] 106. Finished theme: school and courses
- [ ] 107. Orders and courses across sites

## Memberships
- [ ] 108. Paid and free access to content and video

## Ministry pieces
- [ ] 109. Events
- [ ] 110. Prayer letters

## AI and MCP
- [ ] 111. AI companion through OpenRouter, able to change anything, code included
- [ ] 112. Log of every AI change, with undo
- [ ] 113. AI works across the circle in use
- [ ] 114. MCP, within a user's permissions

## Testing by the owner (after building)
- [ ] 115. Owner runs the setup wizard on a fresh test site
- [ ] 116. Owner tries a real sign-up, a form notice and a PayPal test payment with real mail and keys
- [ ] 117. Check the site and the installed app on a real phone

## Migration (owner: after the system is built)
- [ ] 118. Rebuild an existing WordPress site in full here, with its pages, posts, media, members and the numbers they already have, forms, events and store (owner, 2026-12-26)
