#!/bin/sh
# Runs once from /docker-entrypoint-initdb.d on an empty MariaDB/MySQL volume.
# Passwords come from the container environment (see deployment/.env.example).
set -eu
: "${WHMCS_DB_PASSWORD:?}" "${WP_DB_PASSWORD:?}" "${KRIKKIT_DB_PASSWORD:?}"

client=$(command -v mariadb || command -v mysql)
"$client" -uroot -p"$MYSQL_ROOT_PASSWORD" <<SQL
CREATE DATABASE IF NOT EXISTS \`wordpress_db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS \`whmcs_db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE DATABASE IF NOT EXISTS \`krikkit_db\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'whmcs_user'@'%' IDENTIFIED BY '${WHMCS_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON whmcs_db.* TO 'whmcs_user'@'%';

CREATE USER IF NOT EXISTS 'wp_user'@'%' IDENTIFIED BY '${WP_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON wordpress_db.* TO 'wp_user'@'%';

CREATE USER IF NOT EXISTS 'krikkit_user'@'%' IDENTIFIED BY '${KRIKKIT_DB_PASSWORD}';
GRANT ALL PRIVILEGES ON krikkit_db.* TO 'krikkit_user'@'%';

FLUSH PRIVILEGES;
SQL
