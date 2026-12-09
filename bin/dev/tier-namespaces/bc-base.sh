#!/bin/sh
# SPDX-FileCopyrightText: 2010-2026 the Friendica project
# SPDX-License-Identifier: AGPL-3.0-or-later

# Prints the commit the BC check has to compare against (#15981).
#
# Usage: bin/dev/tier-namespaces/bc-base.sh <commit>
#
# Prints <commit> itself if it already has the tier namespaces.
# Otherwise it moves the classes of <commit> in a temporary worktree and prints that commit,
# so both sides have the new names and the check reports real breaks only.

set -e
D=$(cd "$(dirname "$0")" && pwd)
BASE=$(git rev-parse "$1^{commit}")

if git cat-file -e "$BASE:src/Base/App" 2>/dev/null; then
	echo "$BASE"
	exit
fi

T=$(mktemp -d)
trap 'cd /; git -C "$D" worktree remove --force "$T/base" >/dev/null 2>&1; rm -rf "$T"' EXIT
export TIERNS_MAP="$T/map.json"
git worktree add -q --detach "$T/base" "$BASE" >&2
cd "$T/base"
mkdir -p addon
# rewrite.php needs php-parser, a development dependency. Nothing runs here, so extensions don't matter.
php bin/composer.phar install --ignore-platform-reqs --no-scripts --no-interaction --no-progress -q >&2
python3 "$D/map.py" . > "$T/problems.txt"
if grep -E '^(no class|PSR-4|unmapped|collision)' "$T/problems.txt" >&2; then
	exit 1
fi
php -d memory_limit=4G "$D/rewrite.php" "$PWD" "$TIERNS_MAP" src >&2
python3 "$D/move.py" . >&2
git add -A src
git -c user.name=bc-check -c user.email=bc-check@localhost commit -q --no-verify -m "Tier namespaces for the BC check"
git rev-parse HEAD
