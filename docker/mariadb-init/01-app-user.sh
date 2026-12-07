#!/bin/sh
set -eu
: "${APP_DB_PASSWORD:?APP_DB_PASSWORD nie je nastavené}"

case "$APP_DB_PASSWORD" in
  *"'"* | *\\*)
    echo "[init] APP_DB_PASSWORD nesmie obsahovať ' ani \\" >&2
    exit 1
    ;;
esac

run_sql() {
  if command -v docker_process_sql >/dev/null 2>&1; then
    docker_process_sql --database=mysql
  else
    mariadb --protocol=socket -uroot -p"$MARIADB_ROOT_PASSWORD" mysql
  fi
}

run_sql <<SQL
CREATE USER IF NOT EXISTS 'gamejam_app'@'%' IDENTIFIED BY '${APP_DB_PASSWORD}';
ALTER USER 'gamejam_app'@'%' IDENTIFIED BY '${APP_DB_PASSWORD}' WITH MAX_USER_CONNECTIONS 30;
GRANT SELECT, INSERT, UPDATE, DELETE ON \`${MARIADB_DATABASE}\`.* TO 'gamejam_app'@'%';
SQL
echo "[init] používateľ gamejam_app pripravený"
