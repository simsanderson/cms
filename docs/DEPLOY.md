# Installing a site

Needs PHP 8.3 or newer (test sites run 8.5) with intl, zip, mbstring, gd, exif and SQLite, Composer (and Node 22, only for a git checkout: `npm ci && npm run build` makes the admin screens; the download already has it), and a web root pointed at `public/`.

Uploads live in `public/uploads`, which must be writable by PHP and belongs to the site: updates never touch it.

Style choice, design changes, templates, header, footer and saved layouts are in the database, so updates keep them. Files that came with the program, `themes/plain/theme.json` among them, are replaced: change the look under Settings, Appearance, not in those files.

## Install

1. Upload the code, run `composer install --no-dev --optimize-autoloader`, and point the web root at `public/`.
2. Open the site in a browser. The wizard asks for the code in `storage/app/setup-code.php` (read it with the host's file manager),
   so no one else can set the site up. The setup wizard checks the server, sets up the database (create an empty MySQL one in the host panel first),
   and takes the site name, address, owner account and mail. It closes once `site.php` exists.

### Without a command line (shared hosting)

Download `cms.zip` from the repository's "Latest download" release, unzip it into the site's web folder and open the site.
It includes the packages. Point the web root at `public/` if the host allows it; if not, the included `.htaccess` does it
(Apache and LiteSpeed only; the wizard refuses to finish if the folder can be read from the web). GitHub builds the zip after every push to `main` whose tests pass.

The owner can update from **Settings, Updates tab** (needs a public repository and a site folder PHP can write to).
By hand instead: download `cms-update.zip` from the same release and unzip it over the site. The first visit
applies any database changes (a SQLite database is copied to `storage/app/backups` first; back up MySQL in the host panel).
It never carries `site.php`, the database, uploads or `.htaccess`.

By command line instead: `php artisan cms:setup` and `php artisan cms:owner` (SQLite only).
