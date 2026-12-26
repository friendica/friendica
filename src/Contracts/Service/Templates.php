<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Contracts\Service;

/**
 * Renders the templates of an addon
 *
 * @internal Proof of concept, no BC promise yet
 */
interface Templates
{
	/**
	 * @param string               $template File name in the "templates" folder of the addon
	 * @param string               $path     Folder of the addon, e.g. "addon/startpage/"
	 * @param array<string, mixed> $vars
	 */
	public function render(string $template, string $path, array $vars = []): string;
}
