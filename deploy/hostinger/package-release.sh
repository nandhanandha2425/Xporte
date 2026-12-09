#!/usr/bin/env bash

set -euo pipefail

archive=${1:?Usage: package-release.sh /absolute/path/to/archive.tar.gz}
[[ "$archive" = /* ]] || { printf 'The archive output path must be absolute.\n' >&2; exit 1; }
cd -- "$(git rev-parse --show-toplevel)"
source_tree=$(git rev-parse --verify --end-of-options "${2:-HEAD}^{tree}")
test -f public/build/manifest.json

stage=$(mktemp -d)
trap 'rm -r -- "$stage"' EXIT

git archive "$source_tree" artisan app bootstrap composer.json composer.lock config database deploy public resources routes \
    | tar -xf - -C "$stage"
cp -R public/build "$stage/public/build"
rm -f "$stage/public/hot" "$stage/bootstrap/cache/"*.php
tar -czf "$archive" -C "$stage" .
