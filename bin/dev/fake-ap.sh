#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: CC0-1.0
#
# A fake remote ActivityPub server next to a stack.sh instance, to test federation without a second node.
# Friendica reaches it as http://ap.test. It has one actor (tester@ap.test), serves any object you give it
# and logs every request.
#
#   fake-ap.sh up <path>                       start, adds ap.test to system.allowed_internal_hosts
#   fake-ap.sh put <path> <url-path> <file>    serve the JSON file at http://ap.test<url-path>
#   fake-ap.sh ctl <path> <url-path> status <code> | slow <seconds> | clear
#   fake-ap.sh send <path> <url-path> <file>   send the file as signed activity, e.g. to /inbox or /inbox/<nick>
#   fake-ap.sh log <path> [--clear]            requests made by Friendica, inbox bodies (first 400 characters)
#   fake-ap.sh down <path>                     remove the fake server
#
# Fetch a remote object: search for http://ap.test/<url-path> while logged in.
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
pathkey() { docker exec "$ap" php -r 'echo md5($argv[1]);' "$1"; }

case "$cmd" in
up)
	docker inspect "$slug-nginx" >/dev/null 2>&1 || { echo "stack not running; run: stack.sh up $wt" >&2; exit 1; }
	if ! docker inspect "$ap" >/dev/null 2>&1; then
		docker run -d --name "$ap" --label "friendica.devstack=$slug" --user root --network "$slug-net" --network-alias ap.test \
			-w /srv -e XDEBUG_MODE=off --entrypoint php docker-php:latest -S 0.0.0.0:80 /srv/router.php >/dev/null
	fi
	docker exec "$ap" mkdir -p /srv/objects /srv/ctl
	# One key for all runs: Friendica caches the public key of the actor.
	keys="$(cd "$DIR" && cd "$(git rev-parse --git-common-dir)" && pwd)/friendica-stacks/fake-ap"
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
	case ",$cur," in *,ap.test,*) ;; *) "$STACK" exec "$wt" php php bin/console.php config system allowed_internal_hosts "${cur:+$cur,}ap.test" >/dev/null ;; esac
	docker exec "$slug-php" curl -sf -o /dev/null http://ap.test/actor && echo "fake AP server: http://ap.test/actor (container $ap)"
	;;
put)
	docker cp "${4:?json file}" "$ap:/srv/objects/$(pathkey "${3:?path}").json" >/dev/null
	;;
ctl)
	k="$(pathkey "${3:?path}")"
	case "${4:-}" in
	status) docker exec "$ap" sh -c "echo ${5:?code} > /srv/ctl/$k.status" ;;
	slow)   docker exec "$ap" sh -c "echo ${5:?seconds} > /srv/ctl/$k.slow" ;;
	clear)  docker exec "$ap" sh -c "rm -f /srv/ctl/$k.*" ;;
	*) echo "ctl: status <code> | slow <seconds> | clear" >&2; exit 1 ;;
	esac
	;;
send)
	host="$("$STACK" url "$wt" | sed 's#^http://##')"
	docker cp "${4:?json file}" "$ap:/srv/send.json" >/dev/null
	docker exec "$ap" php /srv/sign.php "http://$slug-nginx${3:?path}" "$host" /srv/send.json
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
