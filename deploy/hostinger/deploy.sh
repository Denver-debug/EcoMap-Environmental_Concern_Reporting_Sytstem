#!/bin/sh
# Post-deploy step for Hostinger. Cron runs it every minute; it only acts when
# Hostinger has pulled a release it has not finished yet (REVISION changed).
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
mkdir -p storage/app/private storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache

$PHP artisan migrate --force || exit 1

# Reference data (roles, offices, barangays, categories, badges) on the first
# release only. Demo data is refused when APP_ENV=production.
if [ ! -f storage/app/.seeded ]; then
    $PHP artisan db:seed --force || exit 1
    touch storage/app/.seeded
fi

$PHP artisan optimize || exit 1
$PHP artisan queue:restart

echo "$NEW" > storage/app/.deployed
echo "deploy: done"
