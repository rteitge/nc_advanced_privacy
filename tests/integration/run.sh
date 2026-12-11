#!/usr/bin/env bash
#
# Runs the Behat integration tests against a real Nextcloud.
#
# Expects the app to live in <nextcloud>/apps-extra/nc_advanced_privacy or
# <nextcloud>/apps/nc_advanced_privacy and an admin account admin/admin.
#
#   tests/integration/run.sh                          # all scenarios
#   tests/integration/run.sh features/sharees.feature # one feature
#
# Set TEST_SERVER_URL to use an already running webserver, otherwise a PHP
# built-in server is started on localhost:8080.
#
APP_NAME=nc_advanced_privacy
SCENARIO=${SCENARIO:-${1:-}}

APP_INTEGRATION_DIR=$(cd "$(dirname "$0")" && pwd)
ROOT_DIR=$(realpath "${APP_INTEGRATION_DIR}/../../../..")
if [ ! -f "${ROOT_DIR}/occ" ]; then
	echo "Nextcloud not found in ${ROOT_DIR}" >&2
	exit 1
fi
OCC="php ${ROOT_DIR}/occ"

cd "${APP_INTEGRATION_DIR}" || exit 1

echo '# Installing composer dependencies from tests/integration/'
composer install --no-interaction --quiet || exit 1

PHPPID=
if [ -z "${TEST_SERVER_URL:-}" ]; then
	echo '# Starting PHP webserver on localhost:8080'
	PHP_CLI_SERVER_WORKERS=3 php -S localhost:8080 -t "${ROOT_DIR}" > /dev/null 2>&1 &
	PHPPID=$!
	export TEST_SERVER_URL="http://localhost:8080/"
	sleep 1
fi

echo '# Saving current app configuration'
SAVED_HIDE=$(${OCC} config:app:get ${APP_NAME} hide_emails 2> /dev/null) || SAVED_HIDE=
SAVED_GROUPS=$(${OCC} config:app:get ${APP_NAME} exempt_groups 2> /dev/null) || SAVED_GROUPS=

restore() {
	echo '# Restoring app configuration'
	if [ -n "${SAVED_HIDE}" ]; then
		${OCC} config:app:set ${APP_NAME} hide_emails --value="${SAVED_HIDE}" --type=boolean > /dev/null
	else
		${OCC} config:app:delete ${APP_NAME} hide_emails > /dev/null
	fi
	if [ -n "${SAVED_GROUPS}" ]; then
		${OCC} config:app:set ${APP_NAME} exempt_groups --value="${SAVED_GROUPS}" --type=array > /dev/null
	else
		${OCC} config:app:delete ${APP_NAME} exempt_groups > /dev/null
	fi

	if [ -n "${PHPPID}" ]; then
		echo '# Stopping PHP webserver'
		# PHP_CLI_SERVER_WORKERS forks worker processes, stop them too
		pkill -P "${PHPPID}" 2> /dev/null
		kill "${PHPPID}" 2> /dev/null
		wait "${PHPPID}" 2> /dev/null
	fi
}
trap restore EXIT

echo '# Enabling app'
${OCC} app:enable ${APP_NAME} --force > /dev/null || exit 1

echo "# Running tests against ${TEST_SERVER_URL}"
# shellcheck disable=SC2086
vendor/bin/behat --strict --colors --no-interaction -c config/behat.yml $SCENARIO
