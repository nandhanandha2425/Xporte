#!/bin/sh
# Production database initialization (runs once on first boot of an empty volume).
#
# Least-privilege role separation:
#   mp_migrate  Owns the marketplace database, public schema, tables, views, sequences, functions, and RLS policies.
#               Used strictly by deployment migrations (`php artisan migrate --database=migrate --force`).
#   mp_app      Runtime application role (NOSUPERUSER, NOBYPASSRLS). Has DML privileges only (SELECT/INSERT/UPDATE/
#               DELETE on tables, USAGE/SELECT/UPDATE on sequences, EXECUTE on functions) governed by FORCE RLS.
#               Cannot alter schema, drop tables, or weaken RLS policies or triggers.
#   mp_catalog  Read-only storefront catalog projection role with statement_timeout = 10s.
set -eu

: "${MP_MIGRATE_PASSWORD:?MP_MIGRATE_PASSWORD is required}"
: "${MP_APP_PASSWORD:?MP_APP_PASSWORD is required}"
: "${MP_CATALOG_PASSWORD:?MP_CATALOG_PASSWORD is required}"

run_psql() {
    psql -v ON_ERROR_STOP=1 --no-psqlrc --username "$POSTGRES_USER" "$@"
}

run_psql --dbname postgres \
    --set migrate_password="$MP_MIGRATE_PASSWORD" \
    --set app_password="$MP_APP_PASSWORD" \
    --set catalog_password="$MP_CATALOG_PASSWORD" <<'SQL'
CREATE ROLE mp_migrate WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD :'migrate_password';
CREATE ROLE mp_app WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS PASSWORD :'app_password';
CREATE ROLE mp_catalog WITH LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS NOINHERIT PASSWORD :'catalog_password';
-- FORCE RLS applies to the owner too. Let data migrations use the app's policies
-- with the system actor while retaining mp_migrate as the schema owner.
GRANT mp_app TO mp_migrate WITH INHERIT TRUE, SET FALSE;
ALTER ROLE mp_catalog SET default_transaction_read_only = on;
ALTER ROLE mp_catalog SET statement_timeout = '10s';

CREATE DATABASE marketplace OWNER mp_migrate;
REVOKE ALL ON DATABASE marketplace FROM PUBLIC;
GRANT CONNECT ON DATABASE marketplace TO mp_app, mp_catalog;
SQL

run_psql --dbname marketplace <<'SQL'
ALTER SCHEMA public OWNER TO mp_migrate;
REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT ALL ON SCHEMA public TO mp_migrate;
GRANT USAGE ON SCHEMA public TO mp_app, mp_catalog;

ALTER DEFAULT PRIVILEGES FOR ROLE mp_migrate IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO mp_app;
ALTER DEFAULT PRIVILEGES FOR ROLE mp_migrate IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO mp_app;
ALTER DEFAULT PRIVILEGES FOR ROLE mp_migrate
    REVOKE EXECUTE ON FUNCTIONS FROM PUBLIC;
ALTER DEFAULT PRIVILEGES FOR ROLE mp_migrate IN SCHEMA public
    GRANT EXECUTE ON FUNCTIONS TO mp_app;
ALTER DEFAULT PRIVILEGES FOR ROLE mp_migrate IN SCHEMA public
    REVOKE ALL ON TABLES FROM PUBLIC, mp_catalog;
ALTER DEFAULT PRIVILEGES FOR ROLE mp_migrate IN SCHEMA public
    REVOKE ALL ON SEQUENCES FROM PUBLIC, mp_catalog;
SQL
