#!/usr/bin/env bash
# Firebird 5 / PHP 8.2+, Debian. Run after deploying sources, not via HTTP.
set -euo pipefail
ROOT=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)
DB=/var/firebird/agri.fdb
ISQL=${AGRINOTE_ISQL:-/opt/firebird/bin/isql}
command -v php >/dev/null
[[ -x "$ISQL" ]] || { echo "Set AGRINOTE_ISQL to the Firebird isql executable." >&2; exit 1; }
[[ ! -e "$DB" ]] || { echo "$DB already exists. Use the upgrade procedure." >&2; exit 1; }
php "$ROOT/tools/setup-database.php" --check
php -r 'exit(extension_loaded("pdo_firebird") ? 0 : 1);'
export AGRINOTE_DB_USER=${AGRINOTE_DB_USER:-SYSDBA}
if [[ -z ${AGRINOTE_DB_PASSWORD:-} ]]; then read -r -s -p 'Firebird password: ' AGRINOTE_DB_PASSWORD; echo; fi
export AGRINOTE_DB_PASSWORD
export AGRINOTE_SETUP_ADMIN_USER=${AGRINOTE_SETUP_ADMIN_USER:-admin}
if [[ -z ${AGRINOTE_SETUP_ADMIN_PASSWORD:-} ]]; then
  read -r -s -p 'New administrator password (12+ characters): ' AGRINOTE_SETUP_ADMIN_PASSWORD; echo
  read -r -s -p 'Confirm administrator password: ' CONFIRM; echo
  [[ "$AGRINOTE_SETUP_ADMIN_PASSWORD" == "$CONFIRM" ]] || { echo 'Passwords differ.' >&2; exit 1; }
fi
[[ ${#AGRINOTE_SETUP_ADMIN_PASSWORD} -ge 12 ]] || { echo 'Password too short.' >&2; exit 1; }
export AGRINOTE_SETUP_ADMIN_PASSWORD
export ISC_USER="$AGRINOTE_DB_USER" ISC_PASSWORD="$AGRINOTE_DB_PASSWORD"
export AGRINOTE_DB_DSN="firebird:dbname=localhost:$DB;charset=UTF8"
[[ -d /var/firebird ]] || { echo 'Create /var/firebird owned by firebird before running.' >&2; exit 1; }
"$ISQL" -b <<'SQL'
CREATE DATABASE 'localhost:/var/firebird/agri.fdb' DEFAULT CHARACTER SET UTF8;
QUIT;
SQL
php "$ROOT/tools/setup-database.php" --new
unset ISC_PASSWORD AGRINOTE_SETUP_ADMIN_PASSWORD AGRINOTE_DB_PASSWORD CONFIRM
echo 'Database ready. Configure PHP-FPM credentials and the Apache alias before opening the application.'
