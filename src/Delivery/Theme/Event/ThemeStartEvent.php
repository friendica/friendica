<?php

// Copyright (C) 2010-2026, the Friendica project
// SPDX-FileCopyrightText: 2010-2026 the Friendica project
//
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace Friendica\Delivery\Theme\Event;

use Psr\Container\ContainerInterface;

/**
 * Hands the requested services to a theme.
 *
 * @internal Proof of concept, no BC promise yet
 */
final readonly class ThemeStartEvent
{
	public function __construct(private ContainerInterface $container) {}

	public function getContainer(): ContainerInterface
	{
		return $this->container;
	}
}
