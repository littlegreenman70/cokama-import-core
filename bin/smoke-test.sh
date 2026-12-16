#!/usr/bin/env bash
# PHP code passed to wp eval is intentionally single-quoted.
# shellcheck disable=SC2016
# Real WordPress smoke test for cokama-import-core.
# Usage: bin/smoke-test.sh [7.4|8.4]
#
# Starts WordPress, MariaDB and a fixture web server in Docker, builds two
# throwaway plugins with Strauss, imports every fixture, exercises cron and
# last-good-data alerts, then removes everything it created.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"

if [ "${1:-}" = "--local" ]; then
	SITE="${COKAMA_SMOKE_SITE:-/opt/homebrew/var/www/www.cokama.new}"
	php -d memory_limit=512M /opt/homebrew/bin/wp --path="${SITE}" --allow-root eval-file "${ROOT}/tests/smoke/local.php"
	exit $?
fi

VERSION="${1:-8.4}"
case "$VERSION" in
	7.4|8.4) ;;
	*)
		echo "smoke-test: PHP version must be 7.4 or 8.4" >&2
		exit 2
		;;
esac
NETWORK="kic-smoke-net"
DB="kic-smoke-db"
WEB="kic-smoke-wp"
FIXTURES="kic-smoke-fixtures"
WP_IMAGE="wordpress:php${VERSION}-apache"
CLI_IMAGE="wordpress:cli"
LOG="$(mktemp)"

cleanup() {
	docker rm -f "$DB" "$WEB" "$FIXTURES" >/dev/null 2>&1 || true
	docker network rm "$NETWORK" >/dev/null 2>&1 || true
	rm -f "$LOG"
}
[ -n "${KIC_KEEP:-}" ] || trap cleanup EXIT

if ! command -v docker >/dev/null 2>&1; then
	if [ -d /Applications/Docker.app ]; then
		echo "Starting Docker Desktop…"
		open -a Docker
	else
		echo "smoke-test: Docker is not installed. Install Docker Desktop, then rerun bin/smoke-test.sh ${VERSION}." >&2
		exit 3
	fi
fi

for _ in $(seq 1 60); do
	if docker info >/dev/null 2>&1; then
		break
	fi
	sleep 2
done
if ! docker info >/dev/null 2>&1; then
	echo "smoke-test: Docker daemon did not start." >&2
	exit 3
fi

build_plugin() {
	local dir="$1"
	echo "Building $(basename "$dir") with Strauss…"
	(
		cd "$dir"
		composer install --no-interaction --no-progress --prefer-dist
		vendor/bin/strauss
	)
	test -f "$dir/vendor-prefixed/autoload.php"
}

build_plugin "$ROOT/tests/smoke-plugin"
build_plugin "$ROOT/tests/smoke-plugin-two"

docker network create "$NETWORK" >/dev/null

docker run -d --name "$DB" --network "$NETWORK" \
	-e MYSQL_ROOT_PASSWORD=smoke \
	-e MYSQL_DATABASE=wordpress \
	-e MYSQL_USER=wordpress \
	-e MYSQL_PASSWORD=wordpress \
	mariadb:10.11 >/dev/null

docker run -d --name "$FIXTURES" --network "$NETWORK" --network-alias fixtures \
	-v "$ROOT/tests/fixtures:/usr/share/nginx/html:ro" \
	nginx:alpine >/dev/null

docker run -d --name "$WEB" --network "$NETWORK" \
	-e WORDPRESS_DB_HOST="${DB}:3306" \
	-e WORDPRESS_DB_USER=wordpress \
	-e WORDPRESS_DB_PASSWORD=wordpress \
	-e WORDPRESS_DB_NAME=wordpress \
	-e WORDPRESS_DEBUG=1 \
	-e "WORDPRESS_CONFIG_EXTRA=define( 'WP_DEBUG', true ); define( 'WP_DEBUG_LOG', true ); define( 'WP_DEBUG_DISPLAY', false );" \
	-v "$ROOT/tests/smoke-plugin:/var/www/html/wp-content/plugins/smoke-one" \
	-v "$ROOT/tests/smoke-plugin-two:/var/www/html/wp-content/plugins/smoke-two" \
	-p 8088:80 \
	"$WP_IMAGE" >/dev/null

echo "Waiting for MariaDB…"
MYSQL_WAIT=0
until docker exec "$DB" mariadb -h127.0.0.1 -uroot -psmoke -e 'SELECT 1' >/dev/null 2>&1; do
	MYSQL_WAIT=$((MYSQL_WAIT + 2))
	if [ "${MYSQL_WAIT}" -ge 120 ]; then
		echo "FAIL: MariaDB did not accept queries within 120 seconds" >&2
		exit 1
	fi
	sleep 2
done

wp_cli() {
	docker run --rm --network "$NETWORK" --volumes-from "$WEB" \
		-e WORDPRESS_DB_HOST="${DB}:3306" -e WORDPRESS_DB_USER=wordpress -e WORDPRESS_DB_PASSWORD=wordpress -e WORDPRESS_DB_NAME=wordpress \
		-e COKAMA_SMOKE_FIXTURES=/fixtures \
		-e COKAMA_SMOKE_FIXTURE_URL=http://fixtures/prices.csv \
		-e KIC_SMOKE_NS -e KIC_EXPECT_STATUS -e KIC_EXPECT_STALE -e KIC_EXPECT_NOTICES -e KIC_EXPECT_MODE \
		-v "$ROOT/tests:/smoke-tests:ro" \
		-v "$ROOT/tests/fixtures:/fixtures:ro" \
		"$CLI_IMAGE" --allow-root --path=/var/www/html "$@"
}

echo "Waiting for WordPress…"
for _ in $(seq 1 60); do
	if wp_cli core is-installed >/dev/null 2>&1; then
		break
	fi
	if wp_cli db check >/dev/null 2>&1; then
		wp_cli core install \
			--url=http://localhost:8088 \
			--title="Cokama smoke" \
			--admin_user=admin \
			--admin_password=smoke \
			--admin_email=smoke@example.com \
			--skip-email >/dev/null 2>&1 || true
	fi
	sleep 2
done
wp_cli core is-installed

wp_cli plugin activate smoke-one smoke-two
wp_cli eval-file /smoke-tests/smoke/fixtures.php | tee -a "$LOG"

# Running a recurring event twice in the same second makes WordPress
# reschedule it to the timestamp it then unschedules, so wait between runs.
run_cron() {
	sleep 2
	wp_cli cron event run "$1" >/dev/null
}

run_plugin() {
	local ns="$1"
	local prefix="$2"
	local hook="$3"
	local label="$4"

	echo "Smoke: $label schedule"
	wp_cli eval "CokamaSmoke\\${ns}\\Smoke::schedule();"
	wp_cli option update "${prefix}url_mode" good >/dev/null

	echo "Smoke: $label two cron fetches"
	run_cron "$hook"
	run_cron "$hook"
	KIC_SMOKE_NS="$ns" KIC_EXPECT_STATUS=ok KIC_EXPECT_STALE=0 KIC_EXPECT_NOTICES=0 KIC_EXPECT_MODE=ok \
		wp_cli eval-file /smoke-tests/smoke/state.php | tee -a "$LOG"

	echo "Smoke: $label broken feed keeps last good data and alerts once"
	wp_cli option update "${prefix}url_mode" missing >/dev/null
	run_cron "$hook"
	KIC_SMOKE_NS="$ns" KIC_EXPECT_STATUS=failed KIC_EXPECT_STALE=1 KIC_EXPECT_NOTICES=1 KIC_EXPECT_MODE=failing \
		wp_cli eval-file /smoke-tests/smoke/state.php | tee -a "$LOG"
	run_cron "$hook"
	KIC_SMOKE_NS="$ns" KIC_EXPECT_STATUS=failed KIC_EXPECT_STALE=1 KIC_EXPECT_NOTICES=1 KIC_EXPECT_MODE=failing \
		wp_cli eval-file /smoke-tests/smoke/state.php | tee -a "$LOG"

	echo "Smoke: $label recovers once"
	wp_cli option update "${prefix}url_mode" good >/dev/null
	run_cron "$hook"
	KIC_SMOKE_NS="$ns" KIC_EXPECT_STATUS=ok KIC_EXPECT_STALE=0 KIC_EXPECT_NOTICES=2 KIC_EXPECT_MODE=ok \
		wp_cli eval-file /smoke-tests/smoke/state.php | tee -a "$LOG"
}

run_plugin One cokama_smoke_one_ cokama_smoke_one_fetch "one"
run_plugin Two cokama_smoke_two_ cokama_smoke_two_fetch "two"

echo "Smoke: deactivation removes cron events"
wp_cli plugin deactivate smoke-one smoke-two >/dev/null
left="$(wp_cli eval '$cron = _get_cron_array(); $left = 0; foreach ( (array) $cron as $events ) { foreach ( (array) $events as $hook => $args ) { if ( false !== strpos( (string) $hook, "cokama_smoke_" ) ) { $left++; } } } echo (int) $left;')"
if [ "$left" != "0" ]; then
	echo "smoke-test: $left cron events left after cleanup" >&2
	exit 1
fi

echo "Smoke: debug.log has no library lines"
docker exec "$WEB" sh -c 'if [ -f /var/www/html/wp-content/debug.log ]; then grep -i cokama /var/www/html/wp-content/debug.log; fi' > "$LOG.debug" || true
if [ -s "$LOG.debug" ]; then
	echo "smoke-test: library lines found in debug.log:" >&2
	cat "$LOG.debug" >&2
	rm -f "$LOG.debug"
	exit 1
fi
rm -f "$LOG.debug"

echo "smoke-test: PHP ${VERSION} PASS"
