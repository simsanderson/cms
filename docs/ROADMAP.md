# Working list (for Claude)

Read this before starting work. Take unticked items from the top unless the owner asks for something else.
Tick an item only when it is built, tested and, if it shows in a browser, opened there.
After every deploy, open sign-in in a browser and confirm the scripts load.
A new request or problem gets its own line here before work on it starts. Scope is in [SYSTEM.md](SYSTEM.md).
One system, no phases: nothing replaces a live site until every line is ticked.

**Next:** press Update now on a test site, then access and connected sites.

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
- [ ] 22. Remote calls say who is acting, and the receiving site logs it
- [ ] 23. Screen to grant one site, one circle or all
- [ ] 24. Site switcher
- [ ] 25. Users and content across sites
- [ ] 26. Orders and courses across sites

## Content
- [ ] 27. Pages
- [ ] 28. Posts
- [ ] 29. Media library
- [ ] 30. Menus
- [ ] 31. Forms
- [ ] 32. Block editor
- [x] 33. Page builder: check existing Laravel and Filament packages
- [ ] 34. Page builder: try Darkify19/filament-page-builder ([notes](PAGEBUILDER.md))
- [ ] 35. Page builder: drag, drop and reorder sections and blocks, with live preview
- [ ] 36. Page builder: columns, spacing and style for each block, on phone, tablet and desktop
- [ ] 37. Page builder: saved blocks and ready-made page layouts
- [ ] 38. Page builder: undo, drafts and page history

## Theming ([design](THEMING.md))
- [x] 39. Open and try live theme demos (ThemeForest and others), and record layouts and features worth having
- [ ] 40. Design tokens
- [ ] 41. Style variations, light and dark
- [ ] 42. Sections and blocks
- [ ] 43. Templates per page type
- [ ] 44. Header and footer builder
- [ ] 45. Theme, site and page layers
- [ ] 46. Starter sites
- [ ] 47. Finished themes, good-looking and checked on phone and desktop: church
- [ ] 48. Finished theme: recovery ministry
- [ ] 49. Finished theme: nonprofit
- [ ] 50. Finished theme: school and courses
- [ ] 51. Finished theme: store
- [ ] 52. Live preview, draft and rollback
- [ ] 53. Theme import, export and sharing across a circle

## Store
- [ ] 54. Check existing Laravel store packages
- [ ] 55. Products
- [ ] 56. Cart and checkout
- [ ] 57. Payments
- [ ] 58. Shipping
- [ ] 59. Orders

## Courses (LMS)
- [ ] 60. Courses and lesson player
- [ ] 61. Enrollment
- [ ] 62. Progress that survives re-enrollment
- [ ] 63. Approval that sends the payment link and enrolls
- [ ] 64. Certificates

## Memberships
- [ ] 65. Paid and free access to content and video

## Ministry pieces
- [ ] 66. Events
- [ ] 67. Prayer letters

## AI and MCP
- [ ] 68. AI companion through OpenRouter, able to change anything, code included
- [ ] 69. Log of every AI change, with undo
- [ ] 70. AI works across the circle in use
- [ ] 71. MCP, within a user's permissions
