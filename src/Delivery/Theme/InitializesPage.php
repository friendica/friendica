<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Theme;

/**
 * For themes that have to prepare the page, like the old `<theme>_init()` function did.
 *
 * It runs once per request, after the module has created the content and before the head and the footer are built,
 * and only if the theme is in use. ThemeBootstrap::initTheme() has been called before.
 *
 * @internal Proof of concept, no BC promise yet
 */
interface InitializesPage
{
	public function initPage(): void;
}
