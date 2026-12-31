<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Service\Addon;

use Friendica\Contracts\Service\Templates;
use Friendica\Core\Renderer;

/**
 * Keeps the static Renderer away from the addons
 *
 * @internal
 */
final readonly class AddonTemplates implements Templates
{
	public function render(string $template, string $path, array $vars = []): string
	{
		return Renderer::replaceMacros(Renderer::getMarkupTemplate($template, $path), $vars);
	}
}
