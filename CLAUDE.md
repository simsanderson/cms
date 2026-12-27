# CMS

Read `docs/SYSTEM.md` (whole scope) and `docs/ROADMAP.md` (what is built) first. `ROADMAP.md` is your working list: follow its order, add a line before starting anything new, tick lines as they are finished, and update the scope if it moved.

- One system, no versions or phases; nothing replaces a live site until all of it is finished (owner, 2026-12-26).
- Test: `php artisan test`. Deploy: `docs/DEPLOY.md`.
- After each finished feature, with tests passing, commit and push `main` without asking (owner, 2026-12-26).
- Menu: keep it logically ordered (owner, 2026-12-26). Settings are tabs on the one Settings page, never new menu items (owner, 2026-12-26). The menu is `App\Support\Menu`; put each new screen in a group there, everyday work above setup.
- Every screen works in light and dark, and every string people see goes through `__('English text')` with a literal string (in PHP and in `resources/js`), so the Translations screen finds it (owner, 2026-12-26). The setup wizard and command-line messages too (owner, 2026-12-26). English and Spanish ship (owner, 2026-12-26): give every new string its Spanish in `lang/es.json`.
- Every pop-up is a modal drawn by the site. No browser `alert`, `confirm`, `prompt` or `wire:confirm` (owner, 2026-12-26). The browser's own permission question may only follow a yes in our modal.
- The admin is React in `resources/js`, not Filament. List screens are a PHP `ListController` drawn by `pages/list.tsx`. After changing screens run `npm run types` and `npm run build`.
- Tell people things through `App\Services\Notifier`, which sends both email and push.
- This repository is public: never put personal details, emails, server names, paths or site addresses in it.
- Never commit `site.php` or other secrets.
