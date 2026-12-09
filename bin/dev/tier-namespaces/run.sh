#!/bin/sh
# SPDX-FileCopyrightText: 2010-2026 the Friendica project
# SPDX-License-Identifier: AGPL-3.0-or-later

# Moves src/ into the tier namespaces Base, Domain, Feature and Delivery (#15981).
# rules.txt is the only manual input, everything else is derived from it.
#
# Usage: bin/dev/tier-namespaces/run.sh
#
# Runs on a clean checkout of a branch that does not have the move yet.
# An open pull request gets the move with merge.sh, not with this script.

set -e
D=$(cd "$(dirname "$0")" && pwd)

if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
	echo "Working tree has changes, commit or stash them first." >&2
	exit 1
fi
if [ -d src/Base/App ]; then
	echo "src/ is already moved." >&2
	exit 1
fi

# composer.json lists addon/ in the autoloader, a fresh clone doesn't have it.
mkdir -p addon
php bin/composer.phar dump-autoload -q
python3 "$D/map.py" . | tee "${TMPDIR:-/tmp}/friendica-tier-ns-problems.txt"
# Every class needs exactly one new name, in one tier; an unused rule is only reported.
if grep -Eq '^(no class|PSR-4|unmapped|collision|folder twice)' "${TMPDIR:-/tmp}/friendica-tier-ns-problems.txt"; then
	echo "Fix rules.txt first." >&2
	exit 1
fi
php -d memory_limit=4G "$D/rewrite.php" "$PWD" "${TIERNS_MAP:-${TMPDIR:-/tmp}/friendica-tier-ns-map.json}" \
	src tests mod static bin/*.php config view/theme view/php index.php update.php .docker .devcontainer mods
python3 "$D/move.py" . | head -1
python3 "$D/post.py"
python3 "$D/aliases.py" .
php bin/composer.phar dump-autoload -q

# Imports changed length: realign and drop imports of the own namespace.
git add -A
git diff --cached --name-only --diff-filter=AMR -- '*.php' | grep -v '^bin/dev/' > "${TMPDIR:-/tmp}/friendica-tier-ns-changed.txt" || true
PHP_CS_FIXER_IGNORE_ENV=1 xargs vendor/bin/php-cs-fixer fix --config=.php-cs-fixer.dist.php --using-cache=no --path-mode=intersection --show-progress=none \
	< "${TMPDIR:-/tmp}/friendica-tier-ns-changed.txt" > /dev/null 2>&1 || true

# One deptrac layer per tier and per feature area, baseline from scratch.
python3 "$D/deptrac.py" .
printf 'deptrac:\n    skip_violations: {}\n' > deptrac-baseline.yaml
php -d memory_limit=4G vendor/bin/deptrac analyse --no-progress --formatter=baseline --output=deptrac-baseline.yaml > /dev/null 2>&1 || true

# messages.po names the source files of each string.
./bin/run_xgettext.sh > /dev/null 2>&1
git add -A
