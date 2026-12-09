#!/bin/sh
# Runs once, on the first start of an empty data volume (docker-entrypoint-initdb.d).
#
# Roles (least privilege, docs/plan.md §2.3):
#   mp_app      owns the application databases; used by the app at runtime and for migrations in development.
#               Not a superuser and NOBYPASSRLS, so row-level security (Phase 1) applies to it.
#   mp_catalog  may only connect and use the public schema. Table-level SELECT on the public catalog projection is
#               granted by migrations (Phase 1). Sessions are read-only by default and have a statement timeout.
#
# Databases: marketplace (development), marketplace_test and marketplace_test_test_1..8 (parallel test workers,
# pre-created because mp_app deliberately lacks CREATEDB).
set -eu

: "${MP_APP_PASSWORD:?MP_APP_PASSWORD is required}"
: "${MP_CATALOG_PASSWORD:?MP_CATALOG_PASSWORD is required}"

run_psql() {
    psql -v ON_ERROR_STOP=1 --no-psqlrc --username "$POSTGRES_USER" "$@"
}

run_psql --dbname postgres --set app_password="$MP_APP_PASSWORD" --set catalog_password="$MP_CATALOG_PASSWORD" <<'SQL'
CREATE ROLE mp_app WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD :'app_password';
CREATE ROLE mp_catalog WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT
    PASSWORD :'catalog_password';
ALTER ROLE mp_catalog SET default_transaction_read_only = on;
ALTER ROLE mp_catalog SET statement_timeout = '10s';
SQL

for db in marketplace marketplace_test \
          marketplace_test_test_1 marketplace_test_test_2 marketplace_test_test_3 marketplace_test_test_4 \
          marketplace_test_test_5 marketplace_test_test_6 marketplace_test_test_7 marketplace_test_test_8; do
    run_psql --dbname postgres --set db="$db" <<'SQL'
CREATE DATABASE :"db" OWNER mp_app;
REVOKE ALL ON DATABASE :"db" FROM PUBLIC;
GRANT CONNECT ON DATABASE :"db" TO mp_catalog;
SQL
    run_psql --dbname "$db" <<'SQL'
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA public TO mp_catalog;
SQL
done
