#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: CC0-1.0
#
# A separate Friendica instance (db, php, nginx, data, port) for every checkout or git worktree.
# Useful to try another branch without touching your main instance. Needs only the docker CLI.
#
#   stack.sh up <path>                      start or resume, install on first start, print the URL
#   stack.sh url <path>                     print the URL
#   stack.sh exec <path> php|db|nginx <cmd...>
#   stack.sh down <path>                    stop, keep the data
#   stack.sh purge <path>                   stop and delete the data
#   stack.sh ls                             list all stacks
#   stack.sh slug <path>                    print the name prefix of its containers
#   stack.sh gc                             remove stacks of deleted checkouts, stop idle ones (STACK_IDLE_MINUTES, 720)
#
# vendor/ and view/asset/ are shared with the main checkout, so run "bin/composer.phar install" there once.
# The path needs to be a checkout without config/local.config.php, e.g. "git worktree add ../friendica-test <branch>".
set -euo pipefail

REPO="$(cd "$(dirname "$0")/../.." && pwd)"
# The main checkout owns vendor/ and view/asset/.
MAIN="$(git -C "$REPO" worktree list --porcelain | sed -n '1s/^worktree //p')"
# .docker/ files come from this checkout, the main one may be on another branch.
ENV_FILE="$REPO/.docker/.dist.env"
# Inside the git directory: never shows up in "git status".
STATE="$(cd "$REPO" && cd "$(git rev-parse --git-common-dir)" && pwd)/friendica-stacks"
LABEL=friendica.devstack
PORT_FIRST=8100
PORT_LAST=8199
IDLE_MINUTES="${STACK_IDLE_MINUTES:-720}"
MIN_FREE_MB=400
# "admin" is rejected as an exposed password. The port is only bound to 127.0.0.1.
ADMIN_PASSWORD=friendica-dev-stack
# colima on macOS sometimes misses newly published ports; they are then forwarded through its ssh connection.
LIMA_SSH=""
[ "$(uname -s)" = Darwin ] && LIMA_SSH="$HOME/.colima/_lima/colima/ssh.config"
HELD_LOCKS=()
mkdir -p "$STATE"

release_locks() {
	local l
	for l in ${HELD_LOCKS[@]+"${HELD_LOCKS[@]}"}; do rmdir "$l" 2>/dev/null || true; done
	HELD_LOCKS=()
}
trap release_locks EXIT

unlock() {
	local dir="$STATE/$1.lock" l kept=()
	rmdir "$dir" 2>/dev/null || true
	for l in ${HELD_LOCKS[@]+"${HELD_LOCKS[@]}"}; do [ "$l" = "$dir" ] || kept+=("$l"); done
	HELD_LOCKS=(${kept[@]+"${kept[@]}"})
}

# Takes a named lock, breaking it when older than 10 min (crashed run).
lock() {
	local dir="$STATE/$1.lock" i
	for i in $(seq 1 300); do
		if mkdir "$dir" 2>/dev/null; then
			HELD_LOCKS+=("$dir")
			return 0
		fi
		[ -n "$(find "$dir" -maxdepth 0 -mmin +10 2>/dev/null)" ] && rmdir "$dir" 2>/dev/null || true
		sleep 1
	done
	echo "timeout waiting for lock $dir" >&2
	exit 3
}

wt_path() {
	[ -d "$1" ] || { echo "no such worktree: $1" >&2; exit 1; }
	(cd "$1" && pwd)
}

slug_of() {
	echo "friendica-$(basename "$1" | tr -c 'a-zA-Z0-9_.\n-' '-' | tr 'A-Z' 'a-z')"
}

vol_label() {
	docker volume inspect "$1-db" --format "{{index .Labels \"$LABEL.$2\"}}" 2>/dev/null || true
}

# The slug is only the directory name: refuses a stack that belongs to another path with the same name.
owned_slug() {
	local wt slug known
	wt="$(wt_path "$1")"
	slug="$(slug_of "$wt")"
	known="$(vol_label "$slug" wt)"
	if [ -n "$known" ] && [ "$known" != "$wt" ]; then
		echo "$slug belongs to $known; 'stack.sh purge $known' first or rename the worktree" >&2
		exit 2
	fi
	echo "$slug"
}

running() {
	[ "$(docker inspect -f '{{.State.Running}}' "$1" 2>/dev/null || echo false)" = true ]
}

touch_used() {
	touch "$STATE/$1.used"
}

# Reserves a free host port by creating the volume that records it.
create_volume() {
	local slug="$1" wt="$2" port used
	lock ports
	used=" $(docker volume ls -f "label=$LABEL.port" --format "{{.Label \"$LABEL.port\"}}" | tr '\n' ' ')"
	for port in $(seq "$PORT_FIRST" "$PORT_LAST"); do
		case "$used" in *" $port "*) continue ;; esac
		port_busy "$port" && continue
		docker volume create --label "$LABEL=$slug" --label "$LABEL.wt=$wt" --label "$LABEL.port=$port" "$slug-db" >/dev/null
		unlock ports
		return 0
	done
	echo "no free port in $PORT_FIRST-$PORT_LAST" >&2
	exit 3
}

port_busy() {
	if command -v lsof >/dev/null; then
		lsof -nP -iTCP:"$1" -sTCP:LISTEN >/dev/null 2>&1
	else
		ss -Hltn "sport = :$1" 2>/dev/null | grep -q .
	fi
}

reachable() {
	[ "$(curl -s -m 3 -o /dev/null -w '%{http_code}' "http://127.0.0.1:$1/" || true)" != 000 ]
}

# Makes the published port reachable from the host.
forward_port() {
	local port="$1" i
	for i in 1 2 3; do
		reachable "$port" && return 0
		sleep 1
	done
	if [ -n "$LIMA_SSH" ] && [ -f "$LIMA_SSH" ]; then
		ssh -F "$LIMA_SSH" -O forward -L "127.0.0.1:$port:127.0.0.1:$port" lima-colima 2>/dev/null || true
	fi
	for i in $(seq 1 15); do
		reachable "$port" && return 0
		sleep 1
	done
	echo "port $port is not reachable from the host" >&2
	return 1
}

unforward_port() {
	[ -n "$1" ] && [ -n "$LIMA_SSH" ] && [ -f "$LIMA_SSH" ] || return 0
	ssh -F "$LIMA_SSH" -O cancel -L "127.0.0.1:$1:127.0.0.1:$1" lima-colima 2>/dev/null || true
}

remove_containers() {
	docker rm -f "$1-nginx" "$1-php" "$1-db" "$1-ap" >/dev/null 2>&1 || true
	docker network rm "$1-net" >/dev/null 2>&1 || true
}

stop_stack() {
	unforward_port "$(vol_label "$1" port)"
	remove_containers "$1"
}

purge_stack() {
	stop_stack "$1"
	local wt
	wt="$(vol_label "$1" wt)"
	# Only remove the config that "up" has created.
	[ -f "$STATE/$1.config" ] && [ -n "$wt" ] && rm -f "$wt/config/local.config.php"
	docker volume rm "$1-db" >/dev/null 2>&1 || true
	rm -f "$STATE/$1.used" "$STATE/$1.config" "$STATE/$1.ready"
	rm -rf "${STATE:?}/$1-ap"
}

gc() {
	local slug wt
	for slug in $(docker volume ls -f "label=$LABEL" --format "{{.Label \"$LABEL\"}}"); do
		wt="$(vol_label "$slug" wt)"
		if [ ! -d "$wt" ]; then
			purge_stack "$slug"
			echo "gc: purged $slug (worktree gone)"
			continue
		fi
		running "$slug-php" || continue
		[ -n "$(find "$STATE/$slug.used" -mmin "-$IDLE_MINUTES" 2>/dev/null)" ] && continue
		[ -n "$(docker logs --since "${IDLE_MINUTES}m" "$slug-nginx" 2>&1 | head -1)" ] && continue
		stop_stack "$slug"
		echo "gc: stopped $slug (idle > ${IDLE_MINUTES} min, data kept)"
	done
}

check_memory() {
	local free
	free="$(docker run --rm --pull=never --memory=8m nginx:latest sh -c "awk '/MemAvailable/{print int(\$2/1024)}' /proc/meminfo" 2>/dev/null || true)"
	if [ -n "$free" ] && [ "$free" -lt "$MIN_FREE_MB" ]; then
		echo "warning: only ${free} MB free in the Docker VM; 'stack.sh ls' shows what can be stopped" >&2
	fi
}

# Same image name as .docker/compose.yaml builds; built once if missing.
# On Linux www-data gets the host uid/gid, so files the container writes into the worktree stay the runner's (bind mounts keep ownership).
# On macOS the VM mount maps ownership itself, and the host gid 20 collides with a group in the image.
php_image() {
	docker image inspect docker-php:latest >/dev/null 2>&1 && return 0
	local ids=()
	[ "$(uname -s)" = Linux ] && ids=(--build-arg USER_UID="$(id -u)" --build-arg USER_GID="$(id -g)")
	docker build -q ${ids[@]+"${ids[@]}"} -t docker-php:latest -f "$REPO/.docker/php/Dockerfile" "$REPO/.docker" >/dev/null
}

# Over TCP like the healthcheck in compose.yaml: the temporary server during init only listens on the socket.
wait_for_db() {
	local i
	for i in $(seq 1 60); do
		docker exec "$1" mariadb -h127.0.0.1 --protocol=tcp -ufriendica -pfriendica -e 'select 1' friendica >/dev/null 2>&1 && return 0
		sleep 2
	done
	echo "database did not come up: docker logs $1" >&2
	return 1
}

# First start: installs the schema of this checkout, creates the admin and prepares the "test" database.
install_instance() {
	local slug="$1" wt="$2"
	docker exec "$slug-php" php bin/console.php autoinstall -f .docker/autoinstall.config.php >/dev/null
	docker exec "$slug-php" sh -c 'php bin/console.php user add "Admin" admin admin@example.com en "" </dev/null >/dev/null 2>&1; php bin/console.php user password admin '"$ADMIN_PASSWORD"' >/dev/null'
	docker exec -i "$slug-db" mariadb -ufriendica -pfriendica test <"$wt/database.sql"
	echo "installed, login: admin / $ADMIN_PASSWORD" >&2
}

up() {
	local wt slug port known fresh=0
	wt="$(wt_path "$1")"
	slug="$(owned_slug "$wt")"
	lock "$slug"
	gc

	[ -f "$MAIN/vendor/autoload.php" ] || { echo "vendor/ is missing, run: (cd $MAIN && bin/composer.phar install)" >&2; exit 2; }
	cmp -s "$MAIN/composer.lock" "$wt/composer.lock" || echo "warning: composer.lock differs from $MAIN, the shared vendor/ may not fit" >&2

	known="$(vol_label "$slug" wt)"
	if [ ! -f "$STATE/$slug.config" ] && [ -f "$wt/config/local.config.php" ]; then
		echo "$wt already has a config/local.config.php; use a separate worktree, this one is not touched" >&2
		exit 2
	fi
	# A first start that did not finish leaves a half initialised database behind: start over.
	if [ -n "$known" ] && [ ! -f "$STATE/$slug.ready" ]; then
		purge_stack "$slug"
		known=""
	fi
	if [ -z "$known" ]; then
		create_volume "$slug" "$wt"
		fresh=1
	fi
	[ -f "$STATE/$slug.ready" ] && [ -f "$wt/config/local.config.php" ] || fresh=1
	port="$(vol_label "$slug" port)"
	touch_used "$slug"

	if running "$slug-db" && running "$slug-php" && running "$slug-nginx"; then
		forward_port "$port"
		echo "http://localhost:$port"
		return 0
	fi

	check_memory
	php_image
	remove_containers "$slug"
	# Docker would create missing mountpoints as root on Linux.
	mkdir -p "$wt/log" "$wt/vendor" "$wt/view/asset"
	docker network create --label "$LABEL=$slug" "$slug-net" >/dev/null

	# --env-file does not interpolate ${...}; pass derived values explicitly.
	docker run -d --name "$slug-db" --label "$LABEL=$slug" --network "$slug-net" --network-alias db --env-file "$ENV_FILE" \
		-e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=friendica -e MYSQL_CHARSET=utf8mb4 -e MYSQL_COLLATION=utf8mb4_unicode_ci \
		-v "$slug-db:/var/lib/mysql" \
		-v "$REPO/.docker/mariadb/01-init.sh:/docker-entrypoint-initdb.d/01-init.sh" \
		mariadb:latest --innodb-buffer-pool-size=64M --performance-schema=OFF >/dev/null

	docker run -d --name "$slug-php" --label "$LABEL=$slug" --network "$slug-net" --network-alias php --env-file "$ENV_FILE" \
		-e SERVER_PORT="$port" -e FRIENDICA_URL="http://localhost:$port" -e PHP_MEMORY_LIMIT=512M -e PHP_MAX_EXECUTION_TIME=300 \
		-w /var/www/html -v "$wt:/var/www/html" \
		-v "$MAIN/vendor:/var/www/html/vendor" -v "$MAIN/view/asset:/var/www/html/view/asset" \
		-v "$wt/.docker/php/php.ini:/usr/local/etc/php/conf.d/custom.ini:ro" \
		docker-php:latest >/dev/null

	docker run -d --name "$slug-nginx" --label "$LABEL=$slug" --network "$slug-net" --env-file "$ENV_FILE" -p "127.0.0.1:$port:80" \
		-v "$wt:/var/www/html" \
		-v "$MAIN/vendor:/var/www/html/vendor" -v "$MAIN/view/asset:/var/www/html/view/asset" \
		-v "$wt/.docker/nginx/nginx.conf:/etc/nginx/conf.d/default.conf:ro" \
		nginx:latest >/dev/null

	wait_for_db "$slug-db"
	if [ "$fresh" = 1 ]; then
		# Marked before installing, a failed install may leave the file behind.
		touch "$STATE/$slug.config"
		rm -f "$wt/config/local.config.php"
		install_instance "$slug" "$wt"
		touch "$STATE/$slug.ready"
	fi
	forward_port "$port"
	echo "http://localhost:$port"
}

url() {
	local slug port
	slug="$(owned_slug "$1")"
	port="$(vol_label "$slug" port)"
	[ -n "$port" ] || { echo "no stack for $1; run: stack.sh up $1" >&2; exit 1; }
	echo "http://localhost:$port"
}

exec_in() {
	local path="$1" slug service="${2:?service required: php, db or nginx}"
	slug="$(owned_slug "$path")"
	shift 2
	touch_used "$slug"
	running "$slug-$service" || { echo "$slug-$service is not running; run: stack.sh up $path" >&2; exit 1; }
	if [ -t 0 ] && [ -t 1 ]; then
		docker exec -it "$slug-$service" "$@"
	else
		docker exec -i "$slug-$service" "$@"
	fi
}

list() {
	local slug state
	printf '%-34s %-8s %-24s %s\n' STACK STATE URL WORKTREE
	for slug in $(docker volume ls -f "label=$LABEL" --format "{{.Label \"$LABEL\"}}"); do
		state=stopped
		running "$slug-php" && state=running
		printf '%-34s %-8s %-24s %s\n' "$slug" "$state" "http://localhost:$(vol_label "$slug" port)" "$(vol_label "$slug" wt)"
	done
}

case "${1:-}" in
	up) up "${2:?path required}" ;;
	url) url "${2:?path required}" ;;
	exec) exec_in "${2:?path required}" "${3:-}" "${@:4}" ;;
	slug) owned_slug "${2:?path required}" ;;
	# Assigned first: set -e does not stop on a failed substitution inside an argument.
	down) slug="$(owned_slug "${2:?path required}")"; stop_stack "$slug" ;;
	purge) slug="$(owned_slug "${2:?path required}")"; purge_stack "$slug" ;;
	ls) list ;;
	gc) gc ;;
	*) sed -n '/^# A separate/,/^set /{/^set /!p;}' "$0" >&2; exit 1 ;;
esac
