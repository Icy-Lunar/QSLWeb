#!/bin/sh
set -eu

: "${MYSQL_DATABASE:?MYSQL_DATABASE is required}"
: "${MYSQL_USER:?MYSQL_USER is required}"

case "$MYSQL_DATABASE" in
  *[!A-Za-z0-9_]*|'') echo "MYSQL_DATABASE contains unsafe characters" >&2; exit 1 ;;
esac
case "$MYSQL_USER" in
  *[!A-Za-z0-9_]*|'') echo "MYSQL_USER contains unsafe characters" >&2; exit 1 ;;
esac
if [ "$MYSQL_USER" = "root" ]; then
  echo "The application database account must not be root" >&2
  exit 1
fi

if [ -n "${MYSQL_ROOT_PASSWORD_FILE:-}" ]; then
  MYSQL_PWD="$(cat "$MYSQL_ROOT_PASSWORD_FILE")"
else
  : "${MYSQL_ROOT_PASSWORD:?MYSQL_ROOT_PASSWORD is required}"
  MYSQL_PWD="$MYSQL_ROOT_PASSWORD"
fi
export MYSQL_PWD

mysql --protocol=socket -u root <<SQL
REVOKE ALL PRIVILEGES, GRANT OPTION FROM \`${MYSQL_USER}\`@'%';
GRANT SELECT, INSERT, UPDATE ON \`${MYSQL_DATABASE}\`.* TO \`${MYSQL_USER}\`@'%';
FLUSH PRIVILEGES;
SQL

unset MYSQL_PWD
