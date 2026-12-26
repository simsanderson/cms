# CMS

Read `docs/SYSTEM.md` (whole scope) and `docs/ROADMAP.md` (what is built) first. `ROADMAP.md` is your working list: follow its order, add a line before starting anything new, tick lines as they are finished, and update the scope if it moved.

- One system, no versions or phases; nothing replaces a live site until all of it is finished (owner, 2026-12-26).
- Test: `php artisan test`. Deploy: `docs/DEPLOY.md`.
- After each finished feature, with tests passing, commit and push `main` without asking (owner, 2026-12-26).
- Menu: keep it logically ordered (owner, 2026-12-26). Settings are tabs on the one Settings page, never new menu items (owner, 2026-12-26). Groups are listed in `AdminPanelProvider`; give each new screen a group and a `navigationSort`, everyday work above setup.
- Every screen works in light and dark, and every string people see goes through `__('English text')` with a literal string, so the Translations screen finds it (owner, 2026-12-26). The setup wizard stays English: it runs before languages exist.
- Every pop-up is a modal drawn by the site. No browser `alert`, `confirm`, `prompt` or `wire:confirm` (owner, 2026-12-26). The browser's own permission question may only follow a yes in our modal.
- Tell people things through `App\Services\Notifier`, which sends both email and push.
- This repository is public: never put personal details, emails, server names, paths or site addresses in it.
- Never commit `site.php` or other secrets.
