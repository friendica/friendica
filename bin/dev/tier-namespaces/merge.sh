#!/bin/sh
# SPDX-FileCopyrightText: 2010-2026 the Friendica project
# SPDX-License-Identifier: AGPL-3.0-or-later

# Brings an open pull request branch onto the tier namespaces (#15981).
#
# Usage: bin/dev/tier-namespaces/merge.sh <move commit>
#
# 1. merges the last develop commit before the move,
# 2. moves the branch's own code with run.sh,
# 3. merges the move commit and keeps its generated files, so the deptrac baseline still reports
#    new violations of the branch and classes the branch added get no deprecated alias.
# On a conflict: resolve it, commit, run the script again; it continues where it stopped.
# Afterwards merge develop as usual.

set -e
MOVE=$(git rev-parse "$1^{commit}")
SCRIPTS=$(git rev-parse "$MOVE^")
BASE=$(git rev-parse "$SCRIPTS^")
GENERATED="deptrac-baseline.yaml static/legacy-class-aliases.php static/legacy-class-map.php"

if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
	echo "Working tree has changes, commit or stash them first." >&2
	exit 1
fi
if [ -n "$(git diff --name-only "$BASE" "$SCRIPTS" | grep -v '^bin/dev/tier-namespaces/')" ]; then
	echo "$MOVE^ is not the commit that adds bin/dev/tier-namespaces/." >&2
	exit 1
fi

git merge-base --is-ancestor "$BASE" HEAD || git merge --no-edit "$BASE"
if [ ! -f bin/dev/tier-namespaces/run.sh ]; then
	git checkout "$SCRIPTS" -- bin/dev/tier-namespaces
	git commit -q -m "Add the tier namespace scripts"
fi
if [ ! -d src/Base/App ]; then
	bin/dev/tier-namespaces/run.sh
	git commit -q -m "Move to the tier namespaces"
fi

# -X ours: both sides moved the same files, the branch's content wins.
git merge -X ours --no-commit "$MOVE" || true
for f in $(git diff --name-only --diff-filter=U); do
	git checkout --ours -- "$f"
	git add -- "$f"
done
git checkout "$MOVE" -- $GENERATED
php bin/composer.phar dump-autoload -q
./bin/run_xgettext.sh > /dev/null 2>&1
git add -A
git commit -q --no-edit

php -d memory_limit=4G vendor/bin/deptrac analyse --no-progress | grep -E 'Violations|Errors'
