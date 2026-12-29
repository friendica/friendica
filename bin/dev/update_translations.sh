#!/usr/bin/env bash

# SPDX-FileCopyrightText: 2010-2026 the Friendica project
#
# SPDX-License-Identifier: CC0-1.0

# Download the translations from Transifex, rebuild the strings.php files and
# commit the result to the current branch. Nothing is pushed.
#
# Usage: bin/dev/update_translations.sh [directory]
#   directory  checkout with a .tx/config, default is this repository.
#              Use "addon" for friendica-addons cloned into addon/.
#
# The API token is read from TX_TOKEN or ~/.transifexrc.

set -euo pipefail

ROOT=$(cd "$(dirname "$0")/../.." && pwd)
TARGET=$(cd "${1:-$ROOT}" && pwd)
TX_VERSION=v1.6.17
TX_SHA256=002dec5b9e71248a7e6a0808118e9da940205828d5a33ce88e04bb57a967164d
# Transifex language codes which differ from the directory names
LANG_MAP='lang_map = da_DK: da-dk, en_GB: en-gb, en_US: en-us, fi_FI: fi-fi, nb_NO: nb-no, pt_BR: pt-br, ro_RO: ro, zh_CN: zh-cn, zh_TW: zh-tw'
FILES=('*lang/*/messages.po' '*lang/*/strings.php' .tx/config)

die() {
	echo "$*" >&2
	exit 1
}

case $TARGET/ in
"$ROOT"/*) ;;
*) die "The directory has to be inside $ROOT." ;;
esac
SUBDIR=${TARGET#"$ROOT"}
SUBDIR=${SUBDIR#/}

cd "$TARGET"
[ -f .tx/config ] || die "No .tx/config in $TARGET."
[ "$(git rev-parse --show-toplevel)" = "$TARGET" ] || die "$TARGET is not the root of a git checkout."
[ -z "$(git status --porcelain -- "${FILES[@]}")" ] || die "Please commit or discard your changes to the translation files first."

tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT

# Transifex client
if command -v tx >/dev/null; then
	tx=(tx)
else
	[ "$(uname -sm)" = "Linux x86_64" ] || die "Please install the Transifex client: https://github.com/transifex/cli"
	cache=${XDG_CACHE_HOME:-$HOME/.cache}/friendica-tx/$TX_VERSION
	if [ ! -x "$cache/tx" ]; then
		curl -sSfL -o "$tmp/tx.tar.gz" "https://github.com/transifex/cli/releases/download/$TX_VERSION/tx-linux-amd64.tar.gz"
		echo "$TX_SHA256  $tmp/tx.tar.gz" | sha256sum -c --quiet - || die "Checksum of the Transifex client does not match."
		mkdir -p "$cache"
		tar -xzf "$tmp/tx.tar.gz" -C "$cache" tx
	fi
	tx=("$cache/tx")
fi
# Keep the client away from ~/.transifexrc if the token comes from the environment
[ -z "${TX_TOKEN:-}" ] || tx+=(--root-config "$tmp/transifexrc")

[ -n "${TX_TOKEN:-}" ] || [ -f "$HOME/.transifexrc" ] ||
	die "No API token. Set TX_TOKEN or create ~/.transifexrc, see doc/en/developer/translations.md."

# PHP for the po2php console command, local or in Docker
if (cd "$ROOT" && php bin/console po2php --help >/dev/null 2>&1); then
	php=(env -C "$ROOT")
else
	docker compose version >/dev/null 2>&1 || die "Neither a working local PHP (run composer install) nor Docker found."
	php=(docker compose -f "$ROOT/.docker/compose.yaml" run --rm --no-deps -T --user "$(id -u):$(id -g)" php)
fi
"${php[@]}" php bin/console po2php --help >/dev/null || die "bin/console does not run, is composer install done?"

grep -q '^lang_map' .tx/config || sed -i "s|^host *=.*|&\n$LANG_MAP|" .tx/config

# Downloads fail now and then, so retry. Never leave half downloaded files behind.
for try in 1 2 3; do
	echo "Downloading translations, this can take some minutes ..."
	"${tx[@]}" pull -f --workers 3 </dev/null >"$tmp/tx.log" 2>&1 && break
	if [ "$try" = 3 ]; then
		tail -15 "$tmp/tx.log" >&2
		git checkout -q -- "${FILES[@]}"
		die "Download from Transifex failed three times."
	fi
	sleep 30
done

python3 "$ROOT/bin/dev/restore_translations.py" HEAD

mapfile -t changed < <(git diff --name-only -- '*lang/*/messages.po')
if [ ${#changed[@]} -gt 0 ]; then
	"${php[@]}" sh -ec '
		prefix=$1
		shift
		for po; do
			bin/console po2php "$prefix$po" >/dev/null
			php -l "$prefix${po%messages.po}strings.php" >/dev/null
		done' _ "${SUBDIR:+$SUBDIR/}" "${changed[@]}"
fi

git add -A -- "${FILES[@]}"
if git diff --cached --quiet; then
	echo "No new translations."
else
	git commit -q -m "Translation updates"
	git show --shortstat --format='Committed %h: %s' HEAD
fi
