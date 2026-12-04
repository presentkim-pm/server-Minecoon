#!/usr/bin/env bash
# Starts the plugins of the server pack on a real axolotl-pm/PocketMine-MP and runs tests/server/plugin, which opens,
# saves, closes and reopens an island. CI runs this after the phars are built.
#
#   tests/server/run.sh <dir with the built phars>
#
# Pinned inputs (the same as presentkim-pm/libdb's server test):
#   PocketMine PHP binary  pmmp/PHP-Binaries php-build-524 (PHP 8.4)
#   server                 axolotl-pm/PocketMine-MP 5.51.3
#   PhaseWorld             presentkim-pm/PhaseWorld main, built here with the plugin-template builder
set -euo pipefail

PHARS="$(cd "${1:?Usage: $0 <dir with the built phars>}" && pwd)"
HERE="$(cd "$(dirname "$0")" && pwd)"
ROOT="$(cd "$HERE/../.." && pwd)"
WORK="${MINECOON_SERVER_WORK:-$HERE/.work}"
TIMEOUT="${MINECOON_SERVER_TIMEOUT:-180}"
PHP_TAG="${MINECOON_PHP_TAG:-php-build-524}"
SERVER_VERSION="${MINECOON_SERVER_VERSION:-5.51.3}"
BUILDER="${MINECOON_BUILDER:-$ROOT/.plugin-builder/build/build-plugin.php}"

mkdir -p "$WORK/cache"
fetch(){ # url, file
    if [ ! -s "$2" ]; then
        echo "Downloading $1"
        curl -fsSL --retry 3 -o "$2.part" "$1"
        mv "$2.part" "$2"
    fi
}

# 1. PHP and the server
PHP_TAR="$WORK/cache/php-$PHP_TAG.tar.gz"
SERVER_PHAR="$WORK/cache/PocketMine-MP-$SERVER_VERSION.phar"
fetch "https://github.com/pmmp/PHP-Binaries/releases/download/$PHP_TAG/PHP-8.4-Linux-x86_64-PM5.tar.gz" "$PHP_TAR"
fetch "https://github.com/axolotl-pm/PocketMine-MP/releases/download/$SERVER_VERSION/PocketMine-MP.phar" "$SERVER_PHAR"
PHPROOT="$WORK/php-$PHP_TAG"
if [ ! -x "$PHPROOT/bin/php7/bin/php" ]; then
    rm -rf "$PHPROOT" && mkdir -p "$PHPROOT"
    tar xzf "$PHP_TAR" -C "$PHPROOT"
fi
PHPDIR="$PHPROOT/bin/php7"
EXTDIR="$(ls -d "$PHPDIR"/lib/php/extensions/no-debug-zts-*)"
sed -i -e '/^extension_dir=/d' "$PHPDIR/bin/php.ini"
echo "extension_dir=$EXTDIR" >> "$PHPDIR/bin/php.ini"
PHP="$PHPDIR/bin/php"
"$PHP" -v | head -1

# 2. the plugins: the built phars, PhaseWorld and the test plugin
rm -rf "$WORK/plugins" "$WORK/data" "$WORK/build"
mkdir -p "$WORK/plugins" "$WORK/data" "$WORK/build"
cp "$PHARS"/*.phar "$WORK/plugins/"

git clone -q --depth 1 https://github.com/presentkim-pm/PhaseWorld "$WORK/build/PhaseWorld"
composer install -q --no-dev --no-interaction --ignore-platform-req='ext-*' --working-dir="$WORK/build/PhaseWorld"
# PhaseWorld main does not load on axolotl-pm 5.51.3 as it is; the patches below go once PhaseWorld is fixed.
# axolotl-pm 5.51 rejects nested permission declarations ("children:"); PhaseWorld 2.8.0 still has one, and every
# child is declared on its own as well, so dropping the block changes nothing. Remove once PhaseWorld is fixed.
awk '/^    children:$/{skip=1; next} skip && /^      /{next} {skip=0; print}' \
  "$WORK/build/PhaseWorld/plugin.yml" > "$WORK/build/plugin.yml" && mv "$WORK/build/plugin.yml" "$WORK/build/PhaseWorld/plugin.yml"
# libcommand's BaseCommand sets `phaseworld.cmd` before PhaseWorldCommand replaces it, and PhaseWorld's override of
# recalculatePermission() does not register it: declare it so that the server accepts the command.
printf '  phaseworld.cmd:\n    default: op\n' >> "$WORK/build/PhaseWorld/plugin.yml"
"$PHP" -d phar.readonly=0 "$BUILDER" "$WORK/build/PhaseWorld" --out "$WORK/plugins" > /dev/null
# The builder bundles the classes of the libraries but not their resources: toast-utils looks for its pack at
# src/resources/pack next to its shaded classes. Add it there until the builder keeps library resources.
"$PHP" -d phar.readonly=0 -r '
    $phar = new Phar($argv[1]);
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($argv[2], FilesystemIterator::SKIP_DOTS));
    foreach($it as $file){
        $phar->addFile($file->getPathname(), "src/resources/pack/" . substr($file->getPathname(), strlen($argv[2]) + 1));
    }
' "$(ls "$WORK"/plugins/PhaseWorld_*.phar)" "$WORK/build/PhaseWorld/vendor/presentkim/toast-utils/resources/pack"

"$PHP" -d phar.readonly=0 -r '
    $phar = new Phar($argv[2]);
    $phar->buildFromDirectory($argv[1]);
    $phar->setStub("<?php __HALT_COMPILER();");
' "$HERE/plugin" "$WORK/plugins/MinecoonServerTest.phar"
ls "$WORK/plugins"

# 3. run
printf 'motd=Minecoon test\nserver-port=19132\nserver-portv6=19133\nenable-ipv6=off\n' > "$WORK/data/server.properties"
LOG="$WORK/server.log"
set +e
timeout "$TIMEOUT" "$PHP" "$SERVER_PHAR" --no-wizard --disable-ansi --data="$WORK/data" --plugins="$WORK/plugins" \
    < /dev/null 2>&1 | tee "$LOG"
set -e

# 4. results
RESULT="$WORK/data/plugin_data/MinecoonServerTest/result.json"
if [ ! -s "$RESULT" ]; then
    echo "No result: the test plugin did not finish" >&2
    exit 1
fi
cat "$RESULT"
"$PHP" -r '
    $checks = json_decode(file_get_contents($argv[1]), true);
    $failed = array_keys(array_filter($checks, fn($v) => $v !== true));
    if($checks === [] || $failed !== []){
        fwrite(STDERR, "Failed: " . implode(", ", $failed) . "\n");
        exit(1);
    }
    echo count($checks) . " checks passed\n";
' "$RESULT"
if grep -E '/(ERROR|CRITICAL|EMERGENCY)\]|PHP (Fatal|Warning)' "$LOG"; then
    echo "The server log has errors" >&2
    exit 1
fi
grep -q "Disabling Minecoon" "$LOG" || { echo "Minecoon was not disabled cleanly" >&2; exit 1; }
