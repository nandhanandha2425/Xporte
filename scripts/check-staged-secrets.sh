#!/usr/bin/env bash
# Refuses a commit when the staged changes contain a credential file, a secret value from the local .env, or a
# well-known secret pattern. Prints key names only, never values. Run with ./dev check-secrets (or as a pre-commit
# hook: ln -s ../../scripts/check-staged-secrets.sh .git/hooks/pre-commit).
set -euo pipefail
cd "$(git rev-parse --show-toplevel)"

files="$(git diff --cached --name-only --diff-filter=ACMR)"
if [[ -z "$files" ]]; then
    echo "No staged changes."
    exit 0
fi
diff_text="$(git diff --cached -U0 --diff-filter=ACMR)"
added_lines="$(grep -E '^\+' <<<"$diff_text" | grep -vE '^\+\+\+ ' || true)"
fail=0

while IFS= read -r file; do
    case "$file" in
        .env.example | .env.prod.example | deploy/hostinger/.env.hostinger.example) ;;
        .env | .env.* | */.env | */.env.*) echo "FAIL  $file must never be committed"; fail=1 ;;
        *.pem | *.key | *.p12 | *.pfx | id_rsa* | id_ed25519* | auth.json) echo "FAIL  $file looks like a credential file"; fail=1 ;;
    esac
done <<<"$files"

if [[ -f .env ]]; then
    while IFS='=' read -r key value; do
        [[ "$key" =~ (KEY|PASSWORD|SECRET|TOKEN) ]] || continue
        value="${value%\"}"
        value="${value#\"}"
        [[ ${#value} -ge 8 ]] || continue
        if grep -qF -- "$value" <<<"$diff_text"; then
            echo "FAIL  staged changes contain the value of $key from .env"
            fail=1
        fi
    done < <(grep -E '^[A-Z0-9_]+=' .env)
fi

if grep -qE -- '-----BEGIN [A-Z ]*PRIVATE KEY-----|base64:[A-Za-z0-9+/]{40,}={0,2}|AKIA[0-9A-Z]{16}|gh[pousr]_[A-Za-z0-9]{36}|xox[abpr]-[A-Za-z0-9-]+|sk_live_[A-Za-z0-9]+' <<<"$added_lines"; then
    echo "FAIL  staged changes match a well-known secret pattern"
    fail=1
fi

if [[ "$fail" -eq 0 ]]; then
    echo "No secrets found in $(wc -l <<<"$files") staged file(s)."
fi
exit "$fail"
