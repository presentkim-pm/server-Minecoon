#!/usr/bin/env bash
# Builds the server pack zip of one OS: the PHP binary, axolotl-pm/PocketMine-MP, the plugin phars, start script,
# default server.properties, README and licenses.
#
#   tools/build-pack.sh <linux|windows> <dir with the plugin phars> <out dir>
#
# Every phar of the phar dir goes to plugins/, so it must hold only what ships (Minecoon, PhaseWorld, ...).
# Pinned inputs (the same as tests/server/run.sh):
#   PocketMine PHP binary  pmmp/PHP-Binaries php-build-524 (PHP 8.4)
#   server                 axolotl-pm/PocketMine-MP 5.51.3
# MINECOON_PACK_VERSION names the zip (default: the version of plugins/Minecoon/plugin.yml).
set -euo pipefail

usage="Usage: $0 <linux|windows> <dir with the plugin phars> <out dir>"
OS="${1:?$usage}"
PHARS="$(cd "${2:?$usage}" && pwd)"
OUT="$(mkdir -p "${3:?$usage}" && cd "$3" && pwd)"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
CACHE="${MINECOON_PACK_CACHE:-$ROOT/.work/pack-cache}"
PHP_TAG="${MINECOON_PHP_TAG:-php-build-524}"
SERVER_VERSION="${MINECOON_SERVER_VERSION:-5.51.3}"
VERSION="${MINECOON_PACK_VERSION:-$(sed -n 's/^version: *"\{0,1\}\([^"]*\)"\{0,1\} *$/\1/p' "$ROOT/plugins/Minecoon/plugin.yml")}"

case "$OS" in
    linux) PHP_ASSET="PHP-8.4-Linux-x86_64-PM5.tar.gz"; ARCH="linux-x64" ;;
    windows) PHP_ASSET="PHP-8.4-Windows-x64-PM5.zip"; ARCH="windows-x64" ;;
    *) echo "$usage" >&2; exit 1 ;;
esac
ls "$PHARS"/*.phar > /dev/null

mkdir -p "$CACHE"
fetch(){ # url, file
    if [ ! -s "$2" ]; then
        echo "Downloading $1"
        curl -fsSL --retry 3 -o "$2.part" "$1"
        mv "$2.part" "$2"
    fi
}
PHP_ARCHIVE="$CACHE/$PHP_TAG-$PHP_ASSET"
SERVER_PHAR="$CACHE/PocketMine-MP-$SERVER_VERSION.phar"
SERVER_LICENSE="$CACHE/PocketMine-MP-$SERVER_VERSION-LICENSE"
fetch "https://github.com/pmmp/PHP-Binaries/releases/download/$PHP_TAG/$PHP_ASSET" "$PHP_ARCHIVE"
fetch "https://github.com/axolotl-pm/PocketMine-MP/releases/download/$SERVER_VERSION/PocketMine-MP.phar" "$SERVER_PHAR"
fetch "https://raw.githubusercontent.com/axolotl-pm/PocketMine-MP/$SERVER_VERSION/LICENSE" "$SERVER_LICENSE"

NAME="Minecoon-$VERSION-$ARCH"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
DIR="$STAGE/$NAME"
mkdir -p "$DIR/plugins" "$DIR/licenses"

cp -r "$ROOT/pack/common/." "$ROOT/pack/$OS/." "$DIR/"
cp "$ROOT/LICENSE" "$DIR/LICENSE"
cp "$SERVER_LICENSE" "$DIR/licenses/PocketMine-MP.txt"
cp "$SERVER_PHAR" "$DIR/PocketMine-MP.phar"
cp "$PHARS"/*.phar "$DIR/plugins/"
sed -i -e "s/{{VERSION}}/$VERSION/g" -e "s/{{PHP_TAG}}/$PHP_TAG/g" -e "s/{{SERVER_VERSION}}/$SERVER_VERSION/g" \
    "$DIR/README.txt"

if [ "$OS" == "linux" ]; then
    tar xzf "$PHP_ARCHIVE" -C "$DIR"
    chmod +x "$DIR/start.sh"
else
    (cd "$DIR" && unzip -q "$PHP_ARCHIVE")
    # Notepad and the console read these better with CRLF
    sed -i -e 's/\r\{0,1\}$/\r/' "$DIR/README.txt" "$DIR/server.properties"
fi

rm -f "$OUT/$NAME.zip"
(cd "$STAGE" && zip -q -r -y -X "$OUT/$NAME.zip" "$NAME")
echo "$OUT/$NAME.zip ($(du -h "$OUT/$NAME.zip" | cut -f1))"
