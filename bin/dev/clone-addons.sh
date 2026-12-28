#!/bin/sh
# SPDX-FileCopyrightText: 2010-2026 the Friendica project
# SPDX-License-Identifier: AGPL-3.0-or-later

# Clones the develop branch of the addon repository into "addon", used by the CI.
# It retries twice, because git.friendi.ca can be unavailable for a moment.
#
# Usage: bin/dev/clone-addons.sh

set -eu

clone() {
	git clone -b develop --single-branch https://git.friendi.ca/friendica/friendica-addons.git addon
}

for delay in 20 40; do
	clone && exit 0
	echo "Cloning the addons failed, next try in $delay seconds." >&2
	sleep "$delay"
done

clone
