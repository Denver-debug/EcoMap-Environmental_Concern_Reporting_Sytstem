#!/bin/sh
# Post-deploy step for Hostinger. Cron runs it every minute; it only acts when
# a new release has arrived (REVISION changed): it unpacks release.zip if the
# workflow uploaded one, then migrates and caches.
# Delete storage/app/.deployed to make it run again, e.g. after editing .env.
#
# Set PHP to a full binary path if the default CLI is not PHP 8.3+, e.g.
#   PHP=/opt/alt/php84/usr/bin/php sh deploy.sh

cd "$(dirname "$0")" || exit 1
PHP=${PHP:-php}

NEW=$(cat REVISION 2>/dev/null)
[ -n "$NEW" ] && [ "$NEW" = "$(cat storage/app/.deployed 2>/dev/null)" ] && exit 0

[ -f .env ] || { echo "deploy: .env is missing; create it in File Manager first" >&2; exit 1; }

echo "deploy: $(date) release $NEW"

# The GitHub workflow uploads the release as one zip (see deploy.yml).
if [ -f release.zip ]; then
    $PHP -r '$z = new ZipArchive(); if ($z->open("release.zip") !== true || ! $z->extractTo(".")) { exit(1); } $z->close();' \
        || { echo "deploy: could not unpack release.zip" >&2; exit 1; }
    rm -f release.zip
    echo "deploy: unpacked release.zip"
fi

mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache

$PHP artisan migrate --force || exit 1

# Reference data (roles, offices, barangays, categories, badges) on the first
# release only. Demo data is refused when APP_ENV=production.
if [ ! -f storage/app/.seeded ]; then
    $PHP artisan db:seed --force || exit 1
    touch storage/app/.seeded
fi

# Badges added by later releases. The seeder only adds missing badges and
# leaves existing ones (and administrators' edits) untouched.
$PHP artisan db:seed --class=BadgeSeeder --force || exit 1

$PHP artisan optimize || exit 1
$PHP artisan queue:restart

echo "$NEW" > storage/app/.deployed
echo "deploy: done"
