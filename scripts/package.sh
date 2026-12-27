#!/bin/sh
# Builds the upload-and-go download: the last commit, with PHP packages and assets included.
set -e
out=$(realpath -m "${1:-cms.zip}")
repo=$(cd "$(dirname "$0")/.." && pwd)
work=$(mktemp -d)
trap 'rm -rf "$work"' EXIT

git -C "$repo" archive HEAD | tar -x -C "$work"
cd "$work"
composer install --no-dev --optimize-autoloader --no-interaction
npm ci --no-audit --no-fund
npm run build
test -f public/build/manifest.json
rm -rf node_modules
git -C "$repo" rev-parse HEAD > version.txt
cp scripts/shared-hosting.htaccess .htaccess
cp version.txt "$(dirname "$out")/version.txt"
rm -rf tests scripts .github phpunit.xml HANDOFF.md CLAUDE.md
find . -type f | sed 's|^\./||' | sort > files.txt
rm -f "$out"
zip -qr "$out" .

# The update zip also leaves out .htaccess, which hosting panels add their own lines to.
update="${out%.zip}-update.zip"
rm -f "$update"
zip -qr "$update" . -x .htaccess public/.htaccess public/robots.txt public/favicon.ico

# Neither may carry anything that belongs to a site, or unzipping would overwrite it.
for z in "$out" "$update"; do
    if unzip -Z1 "$z" | grep -E '^(site\.php|\.env|database/.*\.sqlite|public/uploads/|storage/app/(installed-version|installed-files\.txt|backups/))'; then
        echo "$z carries a site's own files" >&2
        exit 1
    fi
done
if unzip -Z1 "$update" | grep -qE '^(public/)?\.htaccess$|^public/(robots\.txt|favicon\.ico)$'; then
    echo "$update carries a file that hosts or owners change" >&2
    exit 1
fi
echo "Built $out and $update"
