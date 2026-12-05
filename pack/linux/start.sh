#!/usr/bin/env bash
# Minecoon 서버 시작 / Starts the Minecoon server
#   ./start.sh       한 번 실행 / run once
#   ./start.sh -l    꺼지면 5초 뒤 다시 시작 / restart 5 seconds after the server stops
DIR="$(cd -P "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$DIR" || { echo "Couldn't change directory to $DIR"; exit 1; }

LOOP=no
if [ "${1:-}" == "-l" ]; then
	LOOP=yes
	shift
fi

PHP_BINARY="./bin/php7/bin/php"
if [ ! -x "$PHP_BINARY" ]; then
	echo "PHP not found at $DIR/bin/php7/bin/php: extract the whole zip again"
	exit 1
fi
# The binary keeps its extensions next to it; php.ini needs their absolute path, which depends on where the zip
# was extracted
EXT_DIR="$(ls -d "$DIR"/bin/php7/lib/php/extensions/no-debug-zts-* 2> /dev/null | head -1)"
if [ -n "$EXT_DIR" ]; then
	sed -i -e '/^extension_dir=/d' ./bin/php7/bin/php.ini
	echo "extension_dir=$EXT_DIR" >> ./bin/php7/bin/php.ini
fi
export PHPRC=""

run(){
	"$PHP_BINARY" ./PocketMine-MP.phar "$@"
	local code=$?
	if [ "$code" -eq 134 ] || [ "$code" -eq 139 ]; then
		echo "ERROR: the server crashed (code $code)"
	elif [ "$code" -ne 0 ] && [ "$code" -ne 137 ] && [ "$code" -ne 143 ]; then
		echo "WARNING: the server did not shut down correctly (code $code)"
	fi
	return $code
}

if [ "$LOOP" == "yes" ]; then
	while true; do
		run "$@"
		echo "Restarting in 5 seconds, press CTRL+C to stop"
		sleep 5
	done
else
	run "$@"
fi
