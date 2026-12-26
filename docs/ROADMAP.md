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

## Content
- [x] 28. Pages
- [ ] 29. Posts
- [ ] 30. Media library
- [ ] 31. Menus
- [ ] 32. Forms
- [ ] 33. Block editor
- [x] 34. Page builder: check existing Laravel and Filament packages
- [ ] 35. Page builder: try Darkify19/filament-page-builder ([notes](PAGEBUILDER.md))
- [ ] 36. Page builder: drag, drop and reorder sections and blocks, with live preview
- [ ] 37. Page builder: columns, spacing and style for each block, on phone, tablet and desktop
- [ ] 38. Page builder: saved blocks and ready-made page layouts
- [ ] 39. Page builder: undo, drafts and page history

## Theming ([design](THEMING.md))
- [x] 40. Open and try live theme demos (ThemeForest and others), and record layouts and features worth having
- [ ] 41. Design tokens
- [ ] 42. Style variations, light and dark
- [ ] 43. Sections and blocks
- [ ] 44. Templates per page type
- [ ] 45. Header and footer builder
- [ ] 46. Theme, site and page layers
- [ ] 47. Starter sites
- [ ] 48. Finished themes, good-looking and checked on phone and desktop: church
- [ ] 49. Finished theme: recovery ministry
- [ ] 50. Finished theme: nonprofit
- [ ] 51. Finished theme: school and courses
- [ ] 52. Finished theme: store
- [ ] 53. Live preview, draft and rollback
- [ ] 54. Theme import, export and sharing across a circle

## Store
- [ ] 55. Check existing Laravel store packages
- [ ] 56. Products
- [ ] 57. Cart and checkout
- [ ] 58. Payments
- [ ] 59. Shipping
- [ ] 60. Orders

## Courses (LMS)
- [ ] 61. Courses and lesson player
- [ ] 62. Enrollment
- [ ] 63. Progress that survives re-enrollment
- [ ] 64. Approval that sends the payment link and enrolls
- [ ] 65. Certificates

## Memberships
- [ ] 66. Paid and free access to content and video

## Ministry pieces
- [ ] 67. Events
- [ ] 68. Prayer letters

## AI and MCP
- [ ] 69. AI companion through OpenRouter, able to change anything, code included
- [ ] 70. Log of every AI change, with undo
- [ ] 71. AI works across the circle in use
- [ ] 72. MCP, within a user's permissions
