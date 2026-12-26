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
- [x] 17. Password reset
- [x] 18. Mail (SMTP) settings screen

## Connected sites
- [x] 19. Connect sites with a one-time code
- [x] 20. Circles
- [x] 21. Site status check
- [x] 22. Remote calls say who is acting, and the receiving site logs it
- [x] 23. Screen to grant one site, one circle or all
- [x] 24. Site switcher (opens that site's admin; you sign in there)
- [ ] 25. One sign-in across connected sites
- [ ] 26. Users and content across sites
- [ ] 27. Orders and courses across sites

## Languages and appearance
Every screen is built for light and dark, and every string goes through `__()`.
- [x] 28. Light and dark on the public site and admin, with a switch
- [x] 29. All strings translatable, managed on one screen
- [x] 30. Add languages, and a language switch
- [x] 31. Edit the English, then click to translate into the other languages
- [ ] 32. Translate page and post content
- [x] 33. Public site and admin install as apps (PWA), with an offline page
- [ ] 34. Each site's own app icon, once the media library exists
- [x] 35. Pop-ups to install and to turn on notifications, as site modals
- [x] 36. Push notifications to installed apps
- [x] 37. Notices go out by push and email from one place
- [ ] 38. Each person chooses which notices they get, and in which language
- [x] 39. Settings are one page with tabs, at the foot of the menu
- [x] 40. This device shows on or off, with a way to turn it off
- [x] 41. Styled email and notifications

## Content
- [x] 42. Pages
- [x] 43. Posts
- [x] 44. Media library
- [ ] 45. Menus
- [ ] 46. Forms
- [ ] 47. Block editor
- [x] 48. Page builder: check existing Laravel and Filament packages
- [ ] 49. Page builder: full-screen editor on Puck, blocks drawn by the server ([notes](PAGEBUILDER.md))
- [ ] 50. Page builder: drag, drop and reorder sections and blocks, with live preview
- [ ] 51. Page builder: columns, spacing and style for each block, on phone, tablet and desktop
- [ ] 52. Page builder: saved blocks and ready-made page layouts
- [ ] 53. Page builder: undo, drafts and page history

## Theming ([design](THEMING.md))
- [x] 54. Open and try live theme demos (ThemeForest and others), and record layouts and features worth having
- [ ] 55. Design tokens
- [ ] 56. Style variations, light and dark
- [ ] 57. Sections and blocks
- [ ] 58. Templates per page type
- [ ] 59. Header and footer builder
- [ ] 60. Theme, site and page layers
- [ ] 61. Starter sites
- [ ] 62. Finished themes, good-looking and checked on phone and desktop: church
- [ ] 63. Finished theme: recovery ministry
- [ ] 64. Finished theme: nonprofit
- [ ] 65. Finished theme: school and courses
- [ ] 66. Finished theme: store
- [ ] 67. Live preview, draft and rollback
- [ ] 68. Theme import, export and sharing across a circle

## Store
- [ ] 69. Check existing Laravel store packages
- [ ] 70. Products
- [ ] 71. Cart and checkout
- [ ] 72. Payments
- [ ] 73. Shipping
- [ ] 74. Orders

## Courses (LMS)
- [ ] 75. Courses and lesson player
- [ ] 76. Enrollment
- [ ] 77. Progress that survives re-enrollment
- [ ] 78. Approval that sends the payment link and enrolls
- [ ] 79. Certificates

## Memberships
- [ ] 80. Paid and free access to content and video

## Ministry pieces
- [ ] 81. Events
- [ ] 82. Prayer letters

## AI and MCP
- [ ] 83. AI companion through OpenRouter, able to change anything, code included
- [ ] 84. Log of every AI change, with undo
- [ ] 85. AI works across the circle in use
- [ ] 86. MCP, within a user's permissions
