# Working list (for Claude)

Read this before starting work. Take unticked items from the top unless the owner asks for something else.
Tick an item only when it is built, tested and, if it shows in a browser, opened there.
After every deploy, open sign-in in a browser and confirm the scripts load.
A new request or problem gets its own line here before work on it starts. Scope is in [SYSTEM.md](SYSTEM.md).
One system, no phases: nothing replaces a live site until every line is ticked.

**Next:** posts, then the media library.

## Loose ends
- [x] Commit and push the move to plain PHP hosting
- [x] Owner sets a password on both test sites and signs in
- [x] Enter SMTP details and send a real test email
- [x] Connect the two test sites to each other on the live servers
- [x] Menu says to turn on two-step sign-in while connected sites are hidden
- [x] Menu in a logical order, settings last

- [ ] Owner runs the setup wizard on a fresh test site
- [x] Study and document themes and page builders

## Setup and deployment
- [x] 1. Install on ordinary PHP hosting by command (`cms:setup`)
- [x] 2. Two test sites online
- [x] 3. Setup wizard: server check
- [x] 4. Setup wizard: database (SQLite or MySQL)
- [x] 5. Setup wizard: site name, address and owner account
- [x] 6. Setup wizard: mail
- [x] 7. Download with packages included, for hosts without command-line access
- [x] 8. After uploading a newer version without a command line, apply database changes from the browser
- [x] 9. Updating never overwrites a site's settings, database or uploads
- [ ] 10. Updates screen in the admin that installs from GitHub
- [ ] 11. Updating never overwrites theme and layout customizations (with the theme layers)
- [x] 12. Updating removes files the new version no longer has

## Users and access
- [x] 13. Staff roles
- [x] 14. Member levels
- [x] 15. Church and group accounts
- [x] 16. Two-step sign-in
- [x] 17. Admin rebuilt in React, Filament removed (owner, 2026-12-26)
- [x] 18. Password reset
- [x] 19. Mail (SMTP) settings screen

## Connected sites
- [x] 20. Connect sites with a one-time code
- [x] 21. Circles
- [x] 22. Site status check
- [x] 23. Remote calls say who is acting, and the receiving site logs it
- [x] 24. Screen to grant one site, one circle or all
- [x] 25. Site switcher (opens that site's admin; you sign in there)
- [ ] 26. One sign-in across connected sites
- [ ] 27. Users and content across sites
- [ ] 28. Orders and courses across sites

## Languages and appearance
Every screen is built for light and dark, and every string goes through `__()`.
- [x] 29. Light and dark on the public site and admin, with a switch
- [x] 30. All strings translatable, managed on one screen
- [x] 31. Add languages, and a language switch
- [x] 32. Edit the English, then click to translate into the other languages
- [ ] 33. Translate page and post content
- [x] 34. Public site and admin install as apps (PWA), with an offline page
- [ ] 35. Each site's own app icon, once the media library exists
- [x] 36. Pop-ups to install and to turn on notifications, as site modals
- [x] 37. Push notifications to installed apps
- [x] 38. Notices go out by push and email from one place
- [ ] 39. Each person chooses which notices they get, and in which language
- [x] 40. Settings are one page with tabs, at the foot of the menu
- [x] 41. This device shows on or off, with a way to turn it off
- [x] 42. Styled email and notifications

## Content
- [x] 43. Pages
- [x] 44. Posts
- [x] 45. Media library
- [x] 46. Menus: header and footer, one level of submenu, drag to order
- [x] 47. Forms: build them, put them on a page, entries kept and downloadable, notices by email and push, spam limits
- [ ] 48. Form automations: reply to the sender, add them to a group, send the entry to another service (owner, 2026-12-26)
- [ ] 49. Payments on forms through PayPal: fees and gifts (owner, 2026-12-26); the store uses the same
- [ ] 50. Block editor
- [x] 51. Page builder: check existing packages
- [ ] 52. Page builder: full-screen editor on Puck, blocks drawn by the server ([notes](PAGEBUILDER.md))
- [ ] 53. Page builder: drag, drop and reorder sections and blocks, with live preview
- [ ] 54. Page builder: columns, spacing and style for each block, on phone, tablet and desktop
- [ ] 55. Page builder: saved blocks and ready-made page layouts
- [ ] 56. Page builder: undo, drafts and page history

## Theming ([design](THEMING.md))
- [x] 57. Open and try live theme demos (ThemeForest and others), and record layouts and features worth having
- [ ] 58. Design tokens
- [ ] 59. Style variations, light and dark
- [ ] 60. Sections and blocks
- [ ] 61. Templates per page type
- [ ] 62. Header and footer builder
- [ ] 63. Theme, site and page layers
- [ ] 64. Starter sites
- [ ] 65. Finished themes, good-looking and checked on phone and desktop: church
- [ ] 66. Finished theme: recovery ministry
- [ ] 67. Finished theme: nonprofit
- [ ] 68. Finished theme: school and courses
- [ ] 69. Finished theme: store
- [ ] 70. Live preview, draft and rollback
- [ ] 71. Theme import, export and sharing across a circle

## Store
- [ ] 72. Check existing Laravel store packages
- [ ] 73. Products
- [ ] 74. Cart and checkout
- [ ] 75. Payments
- [ ] 76. Shipping
- [ ] 77. Orders

## Courses (LMS)
- [ ] 78. Courses and lesson player
- [ ] 79. Enrollment
- [ ] 80. Progress that survives re-enrollment
- [ ] 81. Approval that sends the payment link and enrolls
- [ ] 82. Certificates

## Memberships
- [ ] 83. Paid and free access to content and video

## Ministry pieces
- [ ] 84. Events
- [ ] 85. Prayer letters

## AI and MCP
- [ ] 86. AI companion through OpenRouter, able to change anything, code included
- [ ] 87. Log of every AI change, with undo
- [ ] 88. AI works across the circle in use
- [ ] 89. MCP, within a user's permissions
