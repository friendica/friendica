<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Theme;

/**
 * For themes that tell the browser and the manifest about their colors.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface ProvidesThemeColors
{
	public function getThemeColor(?int $uid = null): ?string;

	public function getBackgroundColor(?int $uid = null): ?string;
}
