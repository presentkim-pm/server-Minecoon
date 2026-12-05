#!/usr/bin/env bash
# Extracts the Linux server pack zip, starts it with its own start.sh like a server owner would, waits until the
# server is up and Minecoon is ready, then stops it from the console.
#
#   tests/pack/run.sh <Minecoon-*-linux-x64.zip>
set -euo pipefail

ZIP="$(cd "$(dirname "${1:?Usage: $0 <linux zip>}")" && pwd)/$(basename "$1")"
TIMEOUT="${MINECOON_PACK_TIMEOUT:-120}"
WORK="$(mktemp -d)"
trap 'kill "$SERVER" 2> /dev/null || true; rm -rf "$WORK"' EXIT

unzip -q "$ZIP" -d "$WORK"
DIR="$(ls -d "$WORK"/Minecoon-*)"
LOG="$WORK/server.log"
mkfifo "$WORK/console"

# English log, whatever server.properties says, for the checks below
"$DIR/start.sh" --disable-ansi --language=eng < "$WORK/console" > "$LOG" 2>&1 &
SERVER=$!
exec 3> "$WORK/console"

up=no
for _ in $(seq 1 "$TIMEOUT"); do
    if grep -q "\[Minecoon\] Ready" "$LOG"; then up=yes; break; fi
    if ! kill -0 "$SERVER" 2> /dev/null; then break; fi
    sleep 1
done
if [ "$up" == "yes" ]; then
    echo stop >&3
else
    pkill -TERM -P "$SERVER" 2> /dev/null || true
fi
code=0
timeout 60 tail --pid="$SERVER" -f /dev/null || code=$?
exec 3>&-
wait "$SERVER" || code=$?
cat "$LOG"

fail(){ echo "$1" >&2; exit 1; }
[ "$up" == "yes" ] || fail "The server did not get ready in ${TIMEOUT}s"
[ "$code" -eq 0 ] || fail "The server exited with code $code"
grep -q "Enabling PhaseWorld" "$LOG" || fail "PhaseWorld was not enabled"
grep -q "Enabling Lobby" "$LOG" || fail "Lobby was not enabled"
grep -q "Disabling Minecoon" "$LOG" || fail "Minecoon was not disabled cleanly"
if grep -E '/(ERROR|CRITICAL|EMERGENCY)\]|PHP (Fatal|Warning)' "$LOG"; then
    fail "The server log has errors"
fi
[ -s "$DIR/plugin_data/Minecoon/data.sqlite" ] || fail "Minecoon did not create its database"
echo "The server pack starts and stops cleanly"
