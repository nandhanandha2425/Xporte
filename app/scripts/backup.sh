#!/usr/bin/env bash
# Create an encrypted off-host backup bundle containing:
#   1. PostgreSQL custom-format dump (`pg_dump -Fc`, preserving mp_migrate ownership & RLS policies)
#   2. Application storage archive (`/app/storage`: private uploads, offer PDFs, public media)
#
# Usage:
#   scripts/backup.sh --passphrase-file /path/to/backup.key [--out-dir ./backups]
set -euo pipefail
umask 077
script_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)

COMPOSE_FILE="compose.prod.yaml"
ENV_FILE=".env.prod"
OUT_DIR="./backups"
PASSPHRASE_FILE="${BACKUP_PASSPHRASE_FILE:-}"

while [[ $# -gt 0 ]]; do
    case "$1" in
        --compose-file) COMPOSE_FILE="$2"; shift 2 ;;
        --env-file)     ENV_FILE="$2"; shift 2 ;;
        --out-dir)      OUT_DIR="$2"; shift 2 ;;
        --passphrase-file) PASSPHRASE_FILE="$2"; shift 2 ;;
        -h|--help)
            sed -n '2,10p' "$0"
            exit 0
            ;;
        *)
            echo "Unknown option: $1" >&2
            exit 1
            ;;
    esac
done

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

mkdir -p "$OUT_DIR"
stamp="$(date -u +%Y%m%dT%H%M%SZ)"
workdir="$(mktemp -d)"
dc=(docker --context rootless compose -f "$COMPOSE_FILE")
if [[ -f "$ENV_FILE" ]]; then
    dc+=(--env-file "$ENV_FILE")
fi

writers=()
temporary_bundle=
cleanup() {
    local status=$?
    rm -rf -- "$workdir"
    if [[ -n "$temporary_bundle" ]]; then rm -f -- "$temporary_bundle"; fi
    if (( ${#writers[@]} )); then
        "${dc[@]}" start "${writers[@]}" || status=1
    fi
    exit "$status"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

running=$("${dc[@]}" ps --services --status running)
for service in app queue scheduler; do
    if grep -Fxq -- "$service" <<< "$running"; then writers+=("$service"); fi
done
if (( ${#writers[@]} )); then
    echo "Pausing application writers for a consistent backup..."
    "${dc[@]}" stop --timeout 300 "${writers[@]}"
fi

echo "Dumping PostgreSQL database (marketplace)..."
"${dc[@]}" exec -T pgsql pg_dump --username=postgres --format=custom --no-password marketplace > "$workdir/database.dump"

echo "Archiving application storage volume..."
"${dc[@]}" run --rm -T --no-deps --entrypoint tar app -C /app/storage -cf - . | gzip -c > "$workdir/storage.tar.gz"

if (( ${#writers[@]} )); then
    "${dc[@]}" start "${writers[@]}"
    writers=()
fi

cat > "$workdir/manifest.txt" <<EOF
created_at=$stamp
compose_file=$COMPOSE_FILE
git_head=$(git rev-parse --short HEAD 2>/dev/null || echo unknown)
EOF

(
    cd "$workdir"
    sha256sum database.dump storage.tar.gz manifest.txt > SHA256SUMS
)

bundle_name="marketplace-backup-${stamp}.tar.gz.enc"
temporary_bundle="$(mktemp "$OUT_DIR/.marketplace-backup.XXXXXXXX")"
tar -C "$workdir" -cf - database.dump storage.tar.gz manifest.txt SHA256SUMS \
    | gzip -c \
    | openssl enc -aes-256-cbc -pbkdf2 -iter 600000 -salt -pass fd:3 3<<<"$passphrase" > "$temporary_bundle"

mv -- "$temporary_bundle" "$OUT_DIR/$bundle_name"
temporary_bundle=
(python3 -I "$script_dir/backup-mac.py" "$OUT_DIR/$bundle_name" <<<"$passphrase") > "$OUT_DIR/$bundle_name.hmac"
(cd -- "$OUT_DIR" && sha256sum -- "$bundle_name" > "$bundle_name.sha256")
echo "Encrypted backup written to $OUT_DIR/$bundle_name"
