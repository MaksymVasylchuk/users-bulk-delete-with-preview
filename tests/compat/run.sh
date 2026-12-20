#!/usr/bin/env bash
# Compatibility run of the free plugin and the Pro add-on on the local test site (Docker).
# Usage: tests/compat/run.sh [php-version]   e.g. tests/compat/run.sh 8.6
#   without an argument the PHP of the test_wordpress container is used.
# Every script uses only its own test users and removes them; it reports PHP notices raised in the plugins' code.
set -uo pipefail

FREE="$(cd "$(dirname "$0")/../.." && pwd)"
PRO="${PRO_DIR:-$FREE/../users-bulk-delete-with-preview-pro}"
SITE="${SITE_DIR:-$HOME/Sites/test-wordpress}"
CONFIG="${CONFIG_FILE:-$HOME/DockerProjects/test-wordpress/wp_files/wp-config.php}"
CONTAINER="${CONTAINER:-test_wordpress}"
PHP_VERSION="${1:-}"
SKIP="elementor,query-monitor"
# The free plugin is also checked on its own: the Pro add-on blocks emails of deleted users from registering again,
# which would stop the test users of earlier runs from being created.
FREE_ONLY="--skip-plugins=$SKIP,users-bulk-delete-with-preview-pro-premium,users-bulk-delete-with-preview-pro"

# Deploy the working copy of the free plugin (as it is packaged) and the test scripts.
rsync -a --delete --exclude-from="$FREE/.distignore" "$FREE/" "$SITE/wp-content/plugins/users-bulk-delete-with-preview/"
mkdir -p "$SITE/wp-content/ubdwp-tests"
cp "$FREE"/tests/compat/*.php "$SITE/wp-content/ubdwp-tests/"
[ -d "$PRO/tools/tests" ] && cp "$PRO"/tools/tests/*.php "$SITE/wp-content/ubdwp-tests/"
# Docker Desktop on macOS can serve the copied files to the container with a short delay.
sleep 3

run_wp() {
	if [ -z "$PHP_VERSION" ]; then
		docker exec "$CONTAINER" sh -c "cd /var/www/html && wp --allow-root --skip-plugins=$SKIP $* 2>/dev/null"
	else
		# The official CLI image lacks extensions that WordPress and plugins expect on a host (mbstring, intl, gd, zip).
		local image="ubdwp-wp-php$PHP_VERSION"
		docker image inspect "$image" >/dev/null 2>&1 || printf 'FROM php:%s-cli\nRUN apt-get update -qq >/dev/null && apt-get install -y -qq libonig-dev libicu-dev libzip-dev libpng-dev >/dev/null && docker-php-ext-install -j4 mysqli mbstring intl zip gd >/dev/null && curl -sSLo /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar && chmod +x /usr/local/bin/wp\n' "$PHP_VERSION" | docker build -q -t "$image" - >/dev/null
		docker run --rm --network proxy -v "$SITE:/var/www/html" -v "$CONFIG:/var/www/html/wp-config.php" -w /var/www/html "$image" \
			sh -c "php -d memory_limit=1G -d error_reporting=-1 /usr/local/bin/wp --allow-root --skip-plugins=$SKIP $* 2>/dev/null"
	fi
}

echo "== WordPress $(run_wp core version 2>/dev/null | tail -1), PHP ${PHP_VERSION:-container}"
echo "-- free plugin probe (without Pro)"
run_wp "$FREE_ONLY eval-file wp-content/ubdwp-tests/probe.php" | grep -E "^PHP |plugin errors|RESULT|FAIL|users-bulk-delete-with-preview/"
run_wp "--user=admin_user eval-file wp-content/ubdwp-tests/wrap.php wp-content/ubdwp-tests/delete-ids.php" | grep -E "^[a-z0-9-]+\.php |^    \["
run_wp "--user=admin_user eval-file wp-content/ubdwp-tests/wrap.php wp-content/ubdwp-tests/delete-budget.php" | grep -E "^[a-z0-9-]+\.php |^    \["
echo "-- Pro add-on tests (development mode of Pro for this process only: no license needed)"
PRO_DEV="--require=wp-content/ubdwp-tests/pro-dev.php"
run_wp "$PRO_DEV eval-file wp-content/ubdwp-tests/pro-status.php" | grep "^Pro features"
for t in t22 t23 t24 t25 t26 t30 t32 t33 t40 t50; do
	[ -f "$SITE/wp-content/ubdwp-tests/$t.php" ] && run_wp "$PRO_DEV --user=admin_user eval-file wp-content/ubdwp-tests/wrap.php wp-content/ubdwp-tests/$t.php" | grep -E "^[a-z0-9-]+\.php |^    \["
done
echo "-- WP-CLI (without Pro)"
for i in 1 2; do run_wp "$FREE_ONLY user create cli_compat_$i cli_compat_$i@cli-compat.example.test --role=subscriber --porcelain" >/dev/null 2>&1; done
run_wp "$FREE_ONLY --user=admin_user ubdwp delete --email=@cli-compat.example.test --email-compare=ends-with --dry-run" 2>&1 | grep -E "Success|Error|users-bulk-delete"
run_wp "$FREE_ONLY --user=admin_user ubdwp delete --email=@cli-compat.example.test --email-compare=ends-with --yes" 2>&1 | grep -E "Success|Error|users-bulk-delete"
run_wp "--user=admin_user ubdwp jobs --format=csv" 2>&1 | grep -q "^ID,status" && echo "jobs list ok"

rm -rf "$SITE/wp-content/ubdwp-tests"
