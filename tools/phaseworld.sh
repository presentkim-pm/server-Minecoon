#!/usr/bin/env bash
# Builds the PhaseWorld phar the server pack depends on, with the builder of presentkim-pm/plugin-template.
#
#   tools/phaseworld.sh <php binary> <out dir>
#
# MINECOON_PHASEWORLD_VERSION picks the tag (default 3.0.0), MINECOON_BUILDER the builder script.
set -euo pipefail

PHP="${1:?Usage: $0 <php binary> <out dir>}"
OUT="$(mkdir -p "${2:?Usage: $0 <php binary> <out dir>}" && cd "$2" && pwd)"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
VERSION="${MINECOON_PHASEWORLD_VERSION:-3.0.0}"
BUILDER="${MINECOON_BUILDER:-$ROOT/.plugin-builder/build/build-plugin.php}"

SRC="$(mktemp -d)"
trap 'rm -rf "$SRC"' EXIT
git clone -q --depth 1 --branch "$VERSION" https://github.com/presentkim-pm/PhaseWorld "$SRC/PhaseWorld"
composer install -q --no-dev --no-interaction --ignore-platform-req='ext-*' --working-dir="$SRC/PhaseWorld"
"$PHP" -d phar.readonly=0 "$BUILDER" "$SRC/PhaseWorld" --out "$OUT" > /dev/null
