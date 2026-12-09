#!/bin/bash
# Reloads the mutya_test database from database.sql and seeds it with test accounts.
# Safety: this script never touches mutya1 or any other database. It refuses to run
# unless the target is mutya_test. Run from anywhere: bash tests/e2e/reset-test-db.sh
set -e
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
OUT="$ROOT/tests/e2e/output"
mkdir -p "$OUT"
cd "$ROOT"

export MYSQL_PWD="$(grep -E '^DB_PASSWORD=' .env | cut -d= -f2- | tr -d '\r' | sed -E 's/^"(.*)"$/\1/')"
DBU="$(grep -E '^DB_USER(NAME)?=' .env | head -1 | cut -d= -f2- | tr -d '\r' | sed -E 's/^"(.*)"$/\1/')"
PHP="${PHP_BIN:-/c/xampp/php/php.exe}"
MYSQL="${MYSQL_BIN:-/c/xampp/mysql/bin/mysql.exe}"

sed 's/mutya1/mutya_test/g' database.sql > "$OUT/db_test.sql"
if grep -q "mutya1" "$OUT/db_test.sql"; then echo "refusing: mutya1 still referenced"; exit 1; fi
"$MYSQL" -u"$DBU" < "$OUT/db_test.sql"
DB_NAME=mutya_test MAIL_DRIVER=log "$PHP" tests/e2e/seed-test-db.php
echo "mutya_test reset and seeded."
