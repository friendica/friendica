#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: CC0-1.0
#
# A fake remote ActivityPub server next to a stack.sh instance, to test federation without a second node.
# Friendica reaches it as http://ap.test and http://ap2.test, two hosts with one actor each (http://<host>/actor).
# It serves any object you give it and logs every request.
#
#   fake-ap.sh up <path>                    start, adds both hosts to system.allowed_internal_hosts
#   fake-ap.sh put <path> <url> <file>      serve the JSON file at <url>
#   fake-ap.sh ctl <path> <url> status <code> | slow <seconds> | clear
#   fake-ap.sh send <path> <url-path> <file> [--as <actor> | --unsigned]
#                                           send the file to Friendica, e.g. to /inbox or /inbox/<nick>,
#                                           signed by http://ap.test/actor, by <actor> or not at all
#   fake-ap.sh log <path> [--clear]         requests made by Friendica, inbox bodies (first 400 characters)
#   fake-ap.sh down <path>                  remove the fake server, the objects are kept until stack.sh purge
#
# <url> is a path on ap.test (/note/1) or a full URL (http://ap2.test/note/1).
# Examples of objects and activities are in fake-ap/examples/.
# Fetch a remote object: search for its URL while logged in.
# Run queued jobs: stack.sh exec <path> php php bin/console.php worker -n
set -euo pipefail
DIR="$(cd "$(dirname "$0")" && pwd)"
STACK="$DIR/stack.sh"

slug_of() {
	echo "friendica-$(basename "$1" | tr -c 'a-zA-Z0-9_.\n-' '-' | tr 'A-Z' 'a-z')"
}

usage() { sed -n '/^# A fake/,/^set /{/^set /!p;}' "$0" >&2; }

cmd="${1:-}"; wt="${2:-}"
[ -n "$cmd" ] && [ -n "$wt" ] || { usage; exit 1; }
[ -d "$wt" ] || { echo "no such worktree: $wt" >&2; exit 1; }
slug="$(slug_of "$(cd "$wt" && pwd)")"
ap="$slug-ap"
HOSTS="ap.test ap2.test"
STATE="$(cd "$DIR" && cd "$(git rev-parse --git-common-dir)" && pwd)/friendica-stacks"
OBJECTS="$STATE/$slug-ap/objects"

# Objects and controls are stored per host and path, a path alone means ap.test.
urlkey() {
	local url="$1" host=ap.test
	case "$url" in
	http://*) url="${url#http://}"; host="${url%%/*}"; url="/${url#*/}" ;;
	esac
	docker exec "$ap" php -r 'echo md5($argv[1]);' "$host$url"
}

case "$cmd" in
up)
	docker inspect "$slug-nginx" >/dev/null 2>&1 || { echo "stack not running; run: stack.sh up $wt" >&2; exit 1; }
	if ! docker inspect "$ap" >/dev/null 2>&1; then
		docker run -d --name "$ap" --label "friendica.devstack=$slug" --user root --network "$slug-net" --network-alias ap.test --network-alias ap2.test \
			-w /srv -e XDEBUG_MODE=off --entrypoint php docker-php:latest -S 0.0.0.0:80 /srv/router.php >/dev/null
	fi
	docker exec "$ap" mkdir -p /srv/objects /srv/ctl
	# A new container would lose the objects otherwise.
	mkdir -p "$OBJECTS"
	docker cp "$OBJECTS/." "$ap:/srv/objects/" >/dev/null
	# One key for all runs: Friendica caches the public key of the actor.
	keys="$STATE/fake-ap"
	mkdir -p "$keys"
	if [ ! -f "$keys/key.pem" ]; then
		openssl genrsa -out "$keys/key.pem" 2048 2>/dev/null
		openssl rsa -in "$keys/key.pem" -pubout -out "$keys/pub.pem" 2>/dev/null
	fi
	docker cp "$keys/key.pem" "$ap:/srv/key.pem" >/dev/null
	docker cp "$keys/pub.pem" "$ap:/srv/pub.pem" >/dev/null
	docker cp "$DIR/fake-ap/router.php" "$ap:/srv/router.php" >/dev/null
	docker cp "$DIR/fake-ap/sign.php" "$ap:/srv/sign.php" >/dev/null
	cur="$("$STACK" exec "$wt" php php bin/console.php config system allowed_internal_hosts | sed -n 's/^system.allowed_internal_hosts => //p')"
	new="$cur"
	for h in $HOSTS; do
		case ",$new," in *,"$h",*) ;; *) new="${new:+$new,}$h" ;; esac
	done
	[ "$new" = "$cur" ] || "$STACK" exec "$wt" php php bin/console.php config system allowed_internal_hosts "$new" >/dev/null
	docker exec "$slug-php" curl -sf -o /dev/null http://ap.test/actor && echo "fake AP server: http://ap.test/actor and http://ap2.test/actor (container $ap)"
	;;
put)
	k="$(urlkey "${3:?url}")"
	mkdir -p "$OBJECTS"
	cp "${4:?json file}" "$OBJECTS/$k.json"
	docker cp "$OBJECTS/$k.json" "$ap:/srv/objects/$k.json" >/dev/null
	;;
ctl)
	k="$(urlkey "${3:?url}")"
	case "${4:-}" in
	status) docker exec "$ap" sh -c "echo ${5:?code} > /srv/ctl/$k.status" ;;
	slow)   docker exec "$ap" sh -c "echo ${5:?seconds} > /srv/ctl/$k.slow" ;;
	clear)  docker exec "$ap" sh -c "rm -f /srv/ctl/$k.*" ;;
	*) echo "ctl: status <code> | slow <seconds> | clear" >&2; exit 1 ;;
	esac
	;;
send)
	host="$("$STACK" url "$wt" | sed 's#^http://##')"
	case "${5:-}" in
	'') key_id=http://ap.test/actor#main-key ;;
	--as) key_id="${6:?actor}#main-key" ;;
	--unsigned) key_id='' ;;
	*) echo "send: --as <actor> | --unsigned" >&2; exit 1 ;;
	esac
	docker cp "${4:?json file}" "$ap:/srv/send.json" >/dev/null
	docker exec "$ap" php /srv/sign.php "http://$slug-nginx${3:?path}" "$host" /srv/send.json "$key_id"
	;;
log)
	if [ "${3:-}" = --clear ]; then
		docker exec "$ap" sh -c ': > /srv/access.log; : > /srv/inbox.log'
	else
		echo "== requests"; docker exec "$ap" sh -c 'cat /srv/access.log 2>/dev/null'
		echo "== inbox"; docker exec "$ap" sh -c 'cut -c1-400 /srv/inbox.log 2>/dev/null'
	fi
	;;
down)
	docker rm -f "$ap" >/dev/null 2>&1 || true
	;;
*)
	usage; exit 1 ;;
esac
