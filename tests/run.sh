#!/bin/sh
set -eu
ROOT=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
TMP_TEST=$(mktemp -d)
SERVER_PID=''
cleanup() {
  if [ -n "$SERVER_PID" ]; then kill "$SERVER_PID" 2>/dev/null || true; wait "$SERVER_PID" 2>/dev/null || true; fi
  rm -rf "$TMP_TEST"
}
trap cleanup EXIT HUP INT TERM
mkdir -p "$TMP_TEST/events/test/config" "$TMP_TEST/events/test/photos" "$TMP_TEST/data"
printf '%s\n' '{"title":"Evento test","user_pin":"1234","admin_pin":"9999","open":true,"children_file":"config/children.txt","photos_dir":"photos"}' > "$TMP_TEST/events/test/config/event.json"
printf 'ÀLICE\nàlice\nBob\n' > "$TMP_TEST/events/test/config/children.txt"
# Un'immagine valida creata nei dati temporanei, mai negli eventi reali.
php -r '$im = imagecreatetruecolor(2, 2); imagejpeg($im, $argv[1]);' "$TMP_TEST/events/test/photos/test.jpg"
export EVENTS_DIR="$TMP_TEST/events" DATA_DIR="$TMP_TEST/data" GLOBAL_ADMIN_PIN=7777
TEST_PORT=$(php -r '$s = stream_socket_server("tcp://127.0.0.1:0"); echo substr(strrchr(stream_socket_get_name($s, false), ":"), 1);')
export TEST_PORT
php -S "127.0.0.1:$TEST_PORT" -t "$ROOT/public" "$ROOT/public/index.php" > "$TMP_TEST/server.log" 2>&1 &
SERVER_PID=$!
php "$ROOT/tests/smoke.php" || { cat "$TMP_TEST/server.log" >&2; exit 1; }
