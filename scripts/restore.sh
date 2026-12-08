#!/usr/bin/env bash
# Restore PostgreSQL database and application storage from an encrypted backup created by scripts/backup.sh.
#
# Usage:
#   scripts/restore.sh --backup ./backups/marketplace-backup-TIMESTAMP.tar.gz.enc --passphrase-file /path/to/backup.key --yes
set -euo pipefail
umask 077
script_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)

COMPOSE_FILE="compose.prod.yaml"
ENV_FILE=".env.prod"
BACKUP_FILE=""
PASSPHRASE_FILE="${BACKUP_PASSPHRASE_FILE:-}"
CONFIRMED=false

while [[ $# -gt 0 ]]; do
    case "$1" in
        --compose-file)    COMPOSE_FILE="$2"; shift 2 ;;
        --env-file)        ENV_FILE="$2"; shift 2 ;;
        --backup)          BACKUP_FILE="$2"; shift 2 ;;
        --passphrase-file) PASSPHRASE_FILE="$2"; shift 2 ;;
        --yes)             CONFIRMED=true; shift ;;
        -h|--help)
            sed -n '2,8p' "$0"
            exit 0
            ;;
        *)
            echo "Unknown option: $1" >&2
            exit 1
            ;;
    esac
done

if [[ "$CONFIRMED" != true ]]; then
    echo "Refusing destructive restore without --yes." >&2
    exit 1
fi

if [[ -z "$BACKUP_FILE" || ! -r "$BACKUP_FILE" ]]; then
    echo "Backup archive is required and must be readable (--backup)." >&2
    exit 1
fi

passphrase="${BACKUP_PASSPHRASE:-}"
if [[ -n "$PASSPHRASE_FILE" ]]; then
    if [[ ! -r "$PASSPHRASE_FILE" ]]; then
        echo "Passphrase file is not readable: $PASSPHRASE_FILE" >&2
        exit 1
    fi
    passphrase="$(tr -d '\r\n' < "$PASSPHRASE_FILE")"
fi

if [[ -z "$passphrase" ]]; then
    echo "Provide --passphrase-file, BACKUP_PASSPHRASE_FILE, or BACKUP_PASSPHRASE." >&2
    exit 1
fi

if [[ ! -r "${BACKUP_FILE}.sha256" ]]; then
    echo "The backup SHA-256 checksum file is required." >&2
    exit 1
fi
read -r expected_hash _ < "${BACKUP_FILE}.sha256"
actual_hash=$(sha256sum < "$BACKUP_FILE")
if [[ ! "$expected_hash" =~ ^[[:xdigit:]]{64}$ || "$expected_hash" != "${actual_hash%% *}" ]]; then
    echo "The backup SHA-256 checksum does not match." >&2
    exit 1
fi
if [[ ! -r "${BACKUP_FILE}.hmac" ]]; then
    echo "The backup authentication file is required." >&2
    exit 1
fi
python3 -I "$script_dir/backup-mac.py" "$BACKUP_FILE" "${BACKUP_FILE}.hmac" <<<"$passphrase"

workdir="$(mktemp -d)"
trap 'rm -rf -- "$workdir"' EXIT

openssl enc -d -aes-256-cbc -pbkdf2 -iter 600000 -pass fd:3 -in "$BACKUP_FILE" 3<<<"$passphrase" \
    | gzip -dc > "$workdir/bundle.tar"

expected_files=$'SHA256SUMS\ndatabase.dump\nmanifest.txt\nstorage.tar.gz'
if [[ "$(tar -tf "$workdir/bundle.tar" | LC_ALL=C sort)" != "$expected_files" ]]; then
    echo "The archive does not contain the expected backup files." >&2
    exit 1
fi
for member in database.dump storage.tar.gz manifest.txt SHA256SUMS; do
    tar -xOf "$workdir/bundle.tar" "$member" > "$workdir/$member"
done
(
    cd "$workdir"
    sha256sum -- database.dump storage.tar.gz manifest.txt | cmp -s SHA256SUMS -
    tar -tzf storage.tar.gz > /dev/null
)

dc=(docker --context rootless compose -f "$COMPOSE_FILE")
if [[ -f "$ENV_FILE" ]]; then
    dc+=(--env-file "$ENV_FILE")
fi

echo "Stopping application writers (app, queue, scheduler)..."
"${dc[@]}" stop --timeout 300 app queue scheduler

echo "Restoring PostgreSQL database..."
"${dc[@]}" exec -T pgsql pg_restore \
    --username=postgres \
    --dbname=marketplace \
    --clean \
    --if-exists \
    --single-transaction \
    --exit-on-error < "$workdir/database.dump"

echo "Restoring application storage..."
gzip -dc "$workdir/storage.tar.gz" \
    | "${dc[@]}" run --rm -T --no-deps --entrypoint sh app -c \
        'find /app/storage -mindepth 1 -maxdepth 1 -exec rm -rf -- {} + && tar -C /app/storage -xf -'

echo "Starting application services..."
"${dc[@]}" up -d app queue scheduler

echo "Restore complete. Verify health and pending migrations:"
echo "  docker compose -f $COMPOSE_FILE run --rm migrate php artisan migrate:status --database=migrate"
